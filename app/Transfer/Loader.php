<?php

namespace App\Transfer;

use App\Enums\ColorScheme;
use App\Enums\Font;
use App\Enums\Severity;
use App\Exceptions\RuleViolation;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitContent;
use App\StartPage\Publisher;
use App\Support\Labels;
use App\Support\Languages;
use App\Support\Network;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Loads a file that SavedFile has made. Anybody may have written into it since, so nothing in it is believed: the kind of
 * each value is checked here, and the rest by the models, with the same rules as on the screens.
 *
 * The content takes the place of everything there is, the trash included; units are recognised by their address part, so
 * their editors stay. It is all or nothing: with a single fault nothing changes. A trial run does exactly the same, and
 * then rolls it back.
 */
class Loader
{
    /** Far more than a page can use. It only keeps a wrong file from holding up the program. */
    private const MAX_ROWS = 5000;

    private const CONTENT = [Message::class, QuickLink::class, FooterLink::class, Link::class, Category::class];

    private LoadReport $report;

    /** @var array<string, int> ids of the units by address part */
    private array $units = [];

    private int $rows = 0;

    public function __construct(private readonly Publisher $publisher) {}

    /**
     * @param  list<string>  $parts  which parts to load, if they are in the file
     * @return array{LoadReport, bool} the report and whether anything was saved
     */
    public function run(string $json, array $parts, bool $save): array
    {
        $this->report = new LoadReport;
        $data = json_decode($json, true, 32);

        if (! is_array($data) || ($data['program'] ?? null) !== SavedFile::PROGRAM || ! is_int($data['format'] ?? null)) {
            $this->report->problem('', __('This is not a file saved by this program.'));
        } elseif ($data['format'] > SavedFile::FORMAT) {
            $this->report->problem('', __('A newer version of the program has made this file. Update this one first.'));
        } elseif (Arr::only($data, $parts) === []) {
            $this->report->problem('', __('What you want to load is not in this file.'));
        }

        return [$this->report, $this->report->problems === [] && $this->load(Arr::only($data, $parts), $save)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function load(array $data, bool $save): bool
    {
        DB::beginTransaction();

        try {
            if (array_key_exists(SavedFile::LOOK, $data)) {
                $this->report->hasLook = true;
                $this->row(SavedFile::LOOK, fn () => $this->look(self::fields($data[SavedFile::LOOK])));
            }

            if (array_key_exists(SavedFile::CONTENT, $data)) {
                $this->row(SavedFile::CONTENT, fn () => $this->content(self::fields($data[SavedFile::CONTENT])));
            }

            // What cannot be put on the page must not be loaded either.
            $this->report->problems === [] && $this->tryPages();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $save = $save && $this->report->problems === [];
        $save ? DB::commit() : DB::rollBack();

        return $save;
    }

    private function tryPages(): void
    {
        try {
            $this->publisher->check();
        } catch (Throwable $exception) {
            $exception instanceof RuleViolation || report($exception);
            $this->report->problem('', __('No start page can be made of it.').' '.Publisher::reason($exception));
        }
    }

    /**
     * What the file does not name stays as it is, so a file can hold only a few colours too.
     *
     * @param  array<string, mixed>  $row
     */
    private function look(array $row): void
    {
        $setting = Setting::current();
        $values = [];

        foreach (Arr::only($row, array_keys($setting->rules())) as $field => $value) {
            $values[$field] = match ($field) {
                'header_gradient', 'chooser_enabled', 'own_network_only' => self::yesOrNo($row, $field),
                'columns' => self::number($row, $field),
                'font' => self::oneOf($row, $field, Font::class),
                'color_scheme' => self::oneOf($row, $field, ColorScheme::class),
                default => self::text($row, $field),
            };
        }

        if (isset($values['locale']) && ! in_array($values['locale'], Languages::available(), true)) {
            $this->report->remark('look.locale', __('This language is not here, so the page gets the one of the installation.'));
            $values['locale'] = null;
        }

        $setting->update($values);
        $this->tellUnknown('look', $row, array_keys($setting->rules()));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function content(array $data): void
    {
        foreach (['units' => Unit::class, 'messages' => Message::class, 'quick_links' => QuickLink::class, 'categories' => Category::class, 'footer_links' => FooterLink::class] as $table => $class) {
            $this->report->count($table, $class::query()->count(), count(self::rows($data, $table)));
        }

        $inCategories = Arr::flatten(array_map(fn (mixed $row): array => is_array($row) && is_array($row['links'] ?? null) ? $row['links'] : [], self::rows($data, 'categories')), 1);
        $this->report->count('links', Link::query()->count(), count($inCategories));
        $this->report->count('badges', Badge::query()->count(), array_sum(array_map(fn (mixed $row): int => is_array($row) && is_array($row['badges'] ?? null) ? count($row['badges']) : 0, $inCategories)));
        $this->tellUnknown('content', $data, ['units', 'messages', 'quick_links', 'categories', 'footer_links']);

        foreach (self::CONTENT as $class) {
            $class::withTrashed()->get()->each(fn (UnitContent|Category $record) => $record->forceDelete());
        }

        $this->units(self::rows($data, 'units'));

        foreach (self::rows($data, 'messages') as $index => $row) {
            $this->item("messages[{$index}]", $row, fn (array $row): Message => new Message([
                'title' => self::text($row, 'title'), 'body' => self::text($row, 'body'), 'severity' => self::oneOf($row, 'severity', Severity::class),
                'starts_on' => self::text($row, 'starts_on'), 'ends_on' => self::text($row, 'ends_on'), 'is_active' => self::yesOrNo($row, 'is_active'),
            ]));
        }

        foreach (['quick_links' => QuickLink::class, 'footer_links' => FooterLink::class] as $table => $class) {
            foreach (self::rows($data, $table) as $index => $row) {
                $this->item("{$table}[{$index}]", $row, fn (array $row): UnitContent => new $class(['label' => self::text($row, 'label'), 'url' => self::text($row, 'url'), 'icon' => self::text($row, 'icon')]));
            }
        }

        foreach (self::rows($data, 'categories') as $index => $row) {
            $this->category("categories[{$index}]", $row);
        }
    }

    /**
     * Networks are first taken from every unit and only then given, because one may have moved to another unit.
     *
     * @param  list<mixed>  $rows
     */
    private function units(array $rows): void
    {
        $slugs = array_map(fn (mixed $row): mixed => is_array($row) ? $row['slug'] ?? null : null, $rows);
        $networks = [];

        foreach (Unit::withTrashed()->get() as $unit) {
            if (in_array($unit->slug, $slugs, true)) {
                continue;
            }

            if ($editors = $unit->editors()->count()) {
                $this->report->remark('content.units', __(':count users lose ":unit", because it is not in the file.', ['count' => $editors, 'unit' => $unit->name]));
            }

            $unit->forceDelete();
        }

        foreach ($rows as $index => $row) {
            $this->row(self::named("units[{$index}]", $row), function () use ($index, $row, &$networks): void {
                $row = self::fields($row);
                $slug = self::text($row, 'slug') ?? '';
                isset($this->units[$slug]) && throw new BadRow(__('This address part is in the file twice.'));

                $unit = Unit::withTrashed()->where('slug', $slug)->first() ?? new Unit(['slug' => $slug]);
                $unit->trashed() && $unit->restore();
                $unit->fill(['name' => self::text($row, 'name'), 'short_name' => self::text($row, 'short_name'), 'download_enabled' => self::yesOrNo($row, 'download_enabled'), 'icon' => self::text($row, 'icon'), 'description' => self::text($row, 'description'), 'sort_order' => $index + 1])->save();
                $this->units[$unit->slug] = $unit->id;

                $networks[$index] = array_map(fn (mixed $network): string => (string) (is_string($network) ? Network::parse($network) ?? $network : throw self::badKind('networks')), self::rows($row, 'networks'));
                $unit->networks()->whereNotIn('cidr', $networks[$index])->get()->each(fn (Model $network) => $network->delete());
                $this->tellUnknown("units[{$index}]", $row, ['name', 'short_name', 'slug', 'download_enabled', 'icon', 'description', 'networks']);
            });
        }

        foreach ($networks as $index => $list) {
            $this->row("units[{$index}].networks", function () use ($rows, $index, $list): void {
                $unit = Unit::query()->findOrFail($this->units[$rows[$index]['slug']] ?? throw new BadRow(__('What it belongs to is faulty.')));
                $present = $unit->networks()->pluck('cidr')->all();

                foreach ($list as $cidr) {
                    $this->guardSize();
                    in_array($cidr, $present, true) || $unit->networks()->create(['cidr' => $cidr]);
                }
            });
        }
    }

    private function category(string $place, mixed $row): void
    {
        $category = $this->row(self::named($place, $row), function () use ($place, $row): Category {
            $row = self::fields($row);
            // They come after it, one by one.
            self::rows($row, 'links');
            $this->tellUnknown($place, $row, ['title', 'icon', 'column', 'links']);

            return Category::create(['title' => self::text($row, 'title'), 'icon' => self::text($row, 'icon'), 'column' => self::number($row, 'column')]);
        });

        foreach (is_array($row) && is_array($row['links'] ?? null) ? array_values($row['links']) : [] as $index => $link) {
            $this->link("{$place}.links[{$index}]", $category, $link);
        }
    }

    private function link(string $place, ?Category $category, mixed $row): void
    {
        $link = $this->item($place, $row, fn (array $row): Link => new Link([
            // If the category is faulty, the link gets no message of its own; that would only be noise.
            'category_id' => $category->id ?? throw new BadRow(''),
            'name' => self::text($row, 'name'), 'label' => self::text($row, 'label'), 'url' => self::text($row, 'url'), 'help_url' => self::text($row, 'help_url'),
            'help_text' => self::text($row, 'help_text'), 'note' => self::text($row, 'note'), 'is_highlighted' => self::yesOrNo($row, 'is_highlighted'),
        ]), ['badges']);

        foreach (is_array($row) && is_array($row['badges'] ?? null) ? array_values($row['badges']) : [] as $index => $badge) {
            $this->item("{$place}.badges[{$index}]", $badge, fn (array $badge): Badge => new Badge([
                'link_id' => $link->id ?? throw new BadRow(''),
                'label' => self::text($badge, 'label'), 'url' => self::text($badge, 'url'), 'hint' => self::text($badge, 'hint'),
            ]));
        }
    }

    /**
     * Content with the units it belongs to.
     *
     * @template T of UnitContent
     *
     * @param  Closure(array<string, mixed>): T  $make
     * @param  list<string>  $parts  other lists in the row, which come after it
     * @return ?T
     */
    private function item(string $place, mixed $row, Closure $make, array $parts = []): ?UnitContent
    {
        $place = self::named($place, $row);

        return $this->row($place, function () use ($place, $row, $make, $parts): UnitContent {
            $row = self::fields($row);
            array_map(fn (string $part): array => self::rows($row, $part), $parts);
            $item = $make($row);
            $item->fill(['is_shared' => self::yesOrNo($row, 'is_shared')])->save();
            $units = [];

            foreach (self::rows($row, 'units') as $unit) {
                $own = $item instanceof Link ? self::fields($unit) : ['unit' => $unit];
                $id = $this->units[self::text($own, 'unit') ?? ''] ?? throw new BadRow(__('It belongs to a unit that is not in the file, or is faulty.'));
                $units[$id] = $item instanceof Link ? ['url' => self::text($own, 'url'), 'note' => self::text($own, 'note')] : [];
            }

            $item->units()->attach($units);
            $units === [] && ! $item->is_shared && $this->report->remark($place, __('It belongs to no unit, so no visitor will see it.'));
            $this->tellUnknown($place, $row, [...array_keys($item->rules()), 'units', ...$parts]);

            return $item;
        });
    }

    /**
     * One row, with whatever is wrong in it. The others go on, so that all the faults can be seen at once.
     *
     * @template T
     *
     * @param  Closure(): T  $load
     * @return ?T
     */
    private function row(string $place, Closure $load): mixed
    {
        try {
            $this->guardSize();

            return DB::transaction($load);
        } catch (BadRow|RuleViolation $exception) {
            $exception->getMessage() === '' || $this->report->problem($place, $exception->getMessage());
        }

        return null;
    }

    /**
     * The place of a row with its name, so that it can be found on the screens too.
     */
    private static function named(string $place, mixed $row): string
    {
        $name = is_array($row) ? $row['name'] ?? $row['title'] ?? $row['label'] ?? null : null;

        return is_string($name) && $name !== '' ? "{$place} ".Str::limit($name, 40) : $place;
    }

    private function guardSize(): void
    {
        if (++$this->rows > self::MAX_ROWS) {
            throw new BadRow($this->rows === self::MAX_ROWS + 1 ? __('There are more than :count items in the file.', ['count' => self::MAX_ROWS]) : '');
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $known
     */
    private function tellUnknown(string $place, array $row, array $known): void
    {
        $unknown = array_diff(array_keys($row), $known);
        $unknown === [] || $this->report->remark($place, __('Not known here, so it is left out: :fields.', ['fields' => implode(', ', array_slice($unknown, 0, 5))]));
    }

    /**
     * @return array<string, mixed>
     */
    private static function fields(mixed $row): array
    {
        return is_array($row) && ($row === [] || ! array_is_list($row)) ? $row : throw new BadRow(__('This part of the file is not built as it should be.'));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<mixed>
     */
    private static function rows(array $row, string $field): array
    {
        return is_array($list = $row[$field] ?? null) && array_is_list($list) ? $list : throw self::badKind($field);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function text(array $row, string $field): ?string
    {
        $value = $row[$field] ?? null;

        return $value === null || is_string($value) ? $value : throw self::badKind($field);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function yesOrNo(array $row, string $field): bool
    {
        return is_bool($value = $row[$field] ?? null) ? $value : throw self::badKind($field);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function number(array $row, string $field): int
    {
        return is_int($value = $row[$field] ?? null) ? $value : throw self::badKind($field);
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  array<string, mixed>  $row
     * @param  class-string<T>  $class
     * @return T
     */
    private static function oneOf(array $row, string $field, string $class): \BackedEnum
    {
        return $class::tryFrom(self::text($row, $field) ?? '') ?? throw self::badKind($field);
    }

    private static function badKind(string $field): BadRow
    {
        return new BadRow(__('":field" is missing, or its value cannot be used.', ['field' => Labels::field($field)]));
    }
}
