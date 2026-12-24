<?php

namespace App\Import;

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
use App\Models\UnitNetwork;
use App\Rules\WebAddress;
use App\Support\Network;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the JSON file of the predecessor program into an empty collection.
 *
 * A dry run does exactly the same, with every rule of the program, and then rolls it all back.
 */
class LegacyImport
{
    private LegacyReport $report;

    /** @var array<string, Unit> by the key used in the file */
    private array $units = [];

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function __construct(private readonly array $data)
    {
        $this->report = new LegacyReport;
    }

    /**
     * Whether there is already something in the collection; the trash counts too.
     */
    public static function collectionIsEmpty(): bool
    {
        foreach ([Unit::class, Category::class, Link::class, Badge::class, QuickLink::class, FooterLink::class, Message::class] as $class) {
            if ($class::withTrashed()->exists()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  bool  $skipFaulty  import the good rows even if some have to be left out
     * @return array{LegacyReport, bool} the report and whether anything was saved
     */
    public function run(bool $save, bool $skipFaulty = false): array
    {
        DB::beginTransaction();

        try {
            $this->settings();
            $this->units();
            $this->messages();
            $this->pinned();
            $this->categories();
            $this->footer();

            $save = $save && ($skipFaulty || $this->report->problems === []);
            $save ? DB::commit() : DB::rollBack();
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return [$this->report, $save];
    }

    private function settings(): void
    {
        $settings = $this->list($this->data, 'settings');
        [$branding, $theme, $layout, $features] = array_map(fn (string $key): array => $this->list($settings, $key), ['branding', 'theme', 'layout', 'features']);

        foreach (['title' => $branding['title'] ?? null, 'primary_color' => $theme['primaryColor'] ?? null, 'columns' => $layout['columns'] ?? null, 'locale' => $settings['default_lang'] ?? null] as $field => $value) {
            if (blank($value)) {
                continue;
            }

            try {
                Setting::current()->update([$field => is_string($value) && $field === 'primary_color' ? Str::lower($value) : $value]);
            } catch (RuleViolation) {
                $this->report->remark("settings.{$field}", 'setting-refused');
            }
        }

        $this->report->leftOut('settings', $settings, ['branding', 'theme', 'layout', 'features', 'default_lang']);
        $this->report->leftOut('settings.branding', $branding, ['title']);
        $this->report->leftOut('settings.theme', $theme, ['primaryColor']);
        $this->report->leftOut('settings.layout', $layout, ['columns']);
        $this->report->leftOut('settings.features', $features, ['disable_export']);
        $this->report->leftOut('file', $this->data, ['settings', 'units', 'messages', 'pinned', 'categories', 'footer']);
    }

    private function units(): void
    {
        $rows = $this->list($this->data, 'units');
        $download = ! ($this->data['settings']['features']['disable_export'] ?? false);

        $index = 0;

        foreach ($rows as $key => $row) {
            $place = 'units['.++$index.']';

            $unit = $this->row('units', $place, $row, function (array $row) use ($key, $download): Unit {
                $slug = Str::lower($this->text($row, 'urlCode') ?? (string) $key);
                Unit::withTrashed()->where('slug', $slug)->exists() && throw new SkipRow('unit-code-taken');

                return Unit::create(['name' => $this->name($row, 'name'), 'short_name' => $this->text($row, 'shortName'), 'slug' => $slug, 'download_enabled' => $download]);
            });

            foreach (is_array($row) ? array_values($this->list($row, 'ipPrefixes')) : [] as $number => $prefix) {
                $this->row('unit_networks', "{$place}.ipPrefixes[".($number + 1).']', [$prefix], function () use ($unit, $prefix): Model {
                    $unit ?? throw new SkipRow('parent-skipped');
                    $network = self::networkFromPrefix($prefix) ?? throw new SkipRow('bad-network');
                    UnitNetwork::query()->where('cidr', (string) $network)->exists() && throw new SkipRow('network-taken');

                    return $unit->networks()->create(['cidr' => (string) $network]);
                });
            }

            if ($unit) {
                $this->units[$key] = $unit;
                $this->report->leftOut('units', $row, ['name', 'shortName', 'urlCode', 'ipPrefixes']);
            }
        }
    }

    private function messages(): void
    {
        foreach (array_values($this->list($this->data, 'messages')) as $index => $row) {
            $this->content('messages', 'messages['.($index + 1).']', $row, fn (array $row): Message => new Message([
                'title' => $this->name($row, 'title'),
                'body' => $this->text($row, 'content'),
                'severity' => match ($row['severity'] ?? null) {
                    'danger' => Severity::Critical, 'warning' => Severity::Warning, default => Severity::Info
                },
                'starts_on' => $this->text($row, 'valid_from'),
                'ends_on' => $this->text($row, 'valid_to'),
                'is_active' => (bool) ($row['is_active'] ?? false),
            ]), ['id', 'title', 'content', 'severity', 'valid_from', 'valid_to', 'is_active']);
        }
    }

    private function pinned(): void
    {
        foreach (array_values($this->list($this->data, 'pinned')) as $index => $row) {
            $this->content('quick_links', 'pinned['.($index + 1).']', $row, fn (array $row): QuickLink => new QuickLink([
                'label' => $this->name($row, 'label'),
                'url' => $this->address($row['url'] ?? null) ?? throw new SkipRow('bad-address'),
                'icon' => $this->icon($row),
            ]), ['id', 'label', 'url', 'icon']);
        }
    }

    private function footer(): void
    {
        $footer = $this->list($this->data, 'footer');
        $this->report->leftOut('footer', $footer, ['links']);

        foreach (array_values($this->list($footer, 'links')) as $index => $row) {
            $this->content('footer_links', 'footer.links['.($index + 1).']', $row, fn (array $row): FooterLink => new FooterLink([
                'label' => $this->name($row, 'label'),
                'url' => $this->address($row['url'] ?? null) ?? throw new SkipRow('bad-address'),
                'icon' => $this->icon($row),
            ]), ['id', 'label', 'url', 'icon']);
        }
    }

    private function categories(): void
    {
        foreach (array_values($this->list($this->data, 'categories')) as $index => $row) {
            $place = 'categories['.($index + 1).']';

            $category = $this->row('categories', $place, $row, fn (array $row): Category => Category::create([
                'title' => $this->name($row, 'title'),
                'icon' => $this->icon($row),
                'column' => $row['column'] ?? 1,
            ]));

            if (! is_array($row)) {
                continue;
            }

            foreach (array_values($this->list($row, 'links')) as $number => $link) {
                $this->link($category, "{$place}.links[".($number + 1).']', $link);
            }

            $category && $this->report->leftOut('categories', $row, ['id', 'title', 'icon', 'column', 'links']);
        }
    }

    private function link(?Category $category, string $place, mixed $row): void
    {
        $link = $this->content('links', $place, $row, function (array $row) use ($category): Link {
            $category ?? throw new SkipRow('parent-skipped');

            return new Link([
                'category_id' => $category->id,
                'name' => $this->name($row, 'title'),
                'label' => $this->text($row, 'urlLabel'),
                'url' => $this->address($this->commonAddress($row['url'] ?? null)),
                'help_url' => $this->address($row['helpUrl'] ?? null),
                'note' => $this->text($row, 'notes'),
                'is_highlighted' => (bool) ($row['important'] ?? false),
            ]);
        }, ['id', 'title', 'urlLabel', 'url', 'helpUrl', 'notes', 'important', 'notesPerUnit', 'relatedLinks', 'extraLinks'], function (array $row): array {
            $own = [];

            foreach (['url' => $row['url'] ?? null, 'note' => $row['notesPerUnit'] ?? null] as $field => $values) {
                foreach (is_array($values) ? $values : [] as $key => $value) {
                    $unit = $this->units[$key] ?? throw new SkipRow('unknown-unit');
                    $value = $field === 'url' ? $this->address($value) : $this->plain($value);

                    if ($value !== null) {
                        $own[$unit->id][$field] = $value;
                    }
                }
            }

            return $own;
        });

        if (! is_array($row)) {
            return;
        }

        foreach (array_values($this->list($row, isset($row['relatedLinks']) ? 'relatedLinks' : 'extraLinks')) as $index => $badge) {
            $this->content('badges', "{$place}.badges[".($index + 1).']', $badge, fn (array $badge): Badge => new Badge([
                'link_id' => ($link ?? throw new SkipRow('parent-skipped'))->id,
                'label' => $this->name($badge, 'label'),
                'url' => $this->address($badge['url'] ?? null),
                'hint' => $this->text($badge, 'hint'),
            ]), ['id', 'label', 'url', 'hint']);
        }
    }

    /**
     * Content with its units. In the old file no list, or "all" in it, means everyone.
     *
     * @template T of UnitContent
     *
     * @param  callable(array<string, mixed>): T  $make
     * @param  list<string>  $known
     * @param  ?callable(array<string, mixed>): array<int, array<string, string>>  $ownValues  different values by unit id
     * @return ?T
     */
    private function content(string $table, string $place, mixed $row, callable $make, array $known, ?callable $ownValues = null): ?UnitContent
    {
        $item = $this->row($table, $place, $row, function (array $row) use ($make, $ownValues, $place): UnitContent {
            $item = $make($row);
            $keys = is_array($row['units'] ?? ['all']) ? $row['units'] ?? ['all'] : throw new SkipRow('bad-structure');
            $shared = in_array('all', $keys, true);
            $assigned = [];

            foreach ($shared ? [] : $keys as $key) {
                $assigned[($this->units[is_scalar($key) ? (string) $key : ''] ?? throw new SkipRow('unknown-unit'))->id] = [];
            }

            foreach ($ownValues ? $ownValues($row) : [] as $id => $values) {
                // For a unit that does not see the link anyway the different value would make it visible.
                if ($shared || isset($assigned[$id])) {
                    $assigned[$id] = $values;
                }
            }

            $item->is_shared = $shared;
            $item->save();
            $item->units()->attach($assigned);
            $keys === [] && $this->report->remark($place, 'no-unit');

            return $item;
        });

        $item && $this->report->leftOut($table, $row, [...$known, 'units']);

        return $item;
    }

    /**
     * One row of the file: counted, and left out as a whole if anything is wrong with it.
     *
     * @template T
     *
     * @param  callable(array<array-key, mixed>): T  $import
     * @return ?T
     */
    private function row(string $table, string $place, mixed $row, callable $import): mixed
    {
        $this->report->found($table);

        try {
            $result = DB::transaction(fn (): mixed => $import(is_array($row) ? $row : throw new SkipRow('bad-structure')));
            $this->report->imported($table);

            return $result;
        } catch (SkipRow $reason) {
            $this->report->skipped($table, $place, $reason->getMessage());
        } catch (RuleViolation) {
            $this->report->skipped($table, $place, 'refused');
        }

        return null;
    }

    /**
     * The old program knew networks as the beginning of an address: 192.0.2 means 192.0.2.0/24.
     */
    public static function networkFromPrefix(mixed $prefix): ?Network
    {
        if (! is_string($prefix)) {
            return null;
        }

        $parts = explode('.', rtrim(trim($prefix), '.'));

        if (count($parts) < 4 && collect($parts)->every(fn (string $part): bool => preg_match('/^\d{1,3}$/D', $part) === 1)) {
            return Network::parse(implode('.', array_pad($parts, 4, '0')).'/'.count($parts) * 8);
        }

        return Network::parse(trim($prefix));
    }

    /**
     * Where units have different addresses, the old program showed the first one to everyone who was not listed.
     */
    private function commonAddress(mixed $url): mixed
    {
        return is_array($url) ? (in_array('', $url, true) ? null : (reset($url) ?: null)) : $url;
    }

    private function address(mixed $value): ?string
    {
        $value = $this->plain($value);

        return $value === null || WebAddress::isValid($value) ? $value : throw new SkipRow('bad-address');
    }

    private function icon(array $row): ?string
    {
        $icon = $this->text($row, 'icon');

        return $icon === null ? null : (string) preg_replace('/^(bi\s+)?bi-/', '', $icon);
    }

    private function name(array $row, string $field): string
    {
        return $this->text($row, $field) ?? throw new SkipRow('missing-name');
    }

    private function text(array $row, string $field): ?string
    {
        return $this->plain($row[$field] ?? null);
    }

    private function plain(mixed $value): ?string
    {
        if ($value !== null && ! is_scalar($value)) {
            throw new SkipRow('bad-structure');
        }

        return trim((string) $value) === '' ? null : trim((string) $value);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function list(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }
}
