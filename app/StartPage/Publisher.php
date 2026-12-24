<?php

namespace App\StartPage;

use App\Enums\ColorScheme;
use App\Exceptions\RuleViolation;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitNetwork;
use App\Rules\WebAddress;
use App\Support\DatabaseState;
use App\Support\FormattedText;
use App\Support\Languages;
use App\Support\Network;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;
use RuntimeException;
use Throwable;

/**
 * Makes the ready-made pages from the database: for each unit one with and one without the choice, one as a file to
 * download, and the page for choosing, or the message if choosing is switched off.
 */
class Publisher
{
    private int $requested = 0;

    private int $published = 0;

    public function __construct(private readonly PageStore $store, private readonly DatabaseState $state) {}

    /**
     * After every change of what the visitors see, once it is really in the database. Many changes in one transaction
     * are published once. The data is saved by then, so a failure here is only a warning.
     */
    public function afterSave(): void
    {
        $request = ++$this->requested;

        DB::afterCommit(function () use ($request): void {
            if ($request <= $this->published) {
                return;
            }

            $this->published = $this->requested;

            try {
                $this->publish();
            } catch (Throwable $exception) {
                self::log($exception);
                self::warn(self::reason($exception));
            }
        });
    }

    /**
     * On the request of a visitor. It must not wait and must not fail: the previous page is always good enough.
     */
    public function refresh(): void
    {
        try {
            $this->publish(wait: false);
        } catch (Throwable $exception) {
            self::log($exception);
        }
    }

    /**
     * @param  bool  $wait  whether to wait for another publishing, or leave it to that one
     */
    public function publish(bool $wait = true): void
    {
        // Between a new version and its database something could be missing from the pages. The previous ones are whole.
        if (! $this->state->fits()) {
            throw new RuleViolation(__('The database does not belong to this version of the program. Run this command: :command', ['command' => 'php artisan erbstart:update']));
        }

        $lock = $this->store->lock($wait);

        if ($lock === null) {
            return;
        }

        try {
            $this->store->markPending();
            [$pages, $map] = $this->build(CarbonImmutable::now());
            $this->store->publish($pages, $map);
            $this->store->clearPending();
        } finally {
            fclose($lock);
        }
    }

    /**
     * What to tell the user about a failure. The inner details are only in the log.
     */
    public static function reason(Throwable $exception): string
    {
        return $exception instanceof RuleViolation ? $exception->getMessage() : __('The details are in the log file of the program.');
    }

    /**
     * @return array{array<string, string>, array<string, mixed>} pages by name, and the map
     */
    private function build(CarbonImmutable $now): array
    {
        $setting = Setting::current();
        $problems = Validator::make($setting->getAttributes(), $setting->rules());

        if ($problems->fails()) {
            throw new RuleViolation($problems->errors()->first());
        }

        $units = self::units();
        $isChoosingOff = $setting->isChoosingOff();
        $pages = self::inPageLanguage($setting, function () use ($units, $setting, $now, $isChoosingOff): array {
            $file = new Standalone($setting->font);
            $pages = [$isChoosingOff ? Front::NO_UNIT : Front::CHOOSER => $this->unknownPage($units, $setting)];

            foreach ($units as $unit) {
                $pages[$unit->slug] = $this->unitPage($unit, $setting, $now, canChoose: false);

                if ($units->count() > 1 && ! $isChoosingOff) {
                    $pages[$unit->slug.Front::WITH_CHOICE] = $this->unitPage($unit, $setting, $now, canChoose: true);
                }

                // Where it is switched off there is no file at all, so no address can lead to it.
                if ($unit->download_enabled) {
                    $pages[$unit->slug.Front::DOWNLOAD] = $file->finish($this->unitPage($unit, $setting, $now, canChoose: false, file: $file->parts()));
                }
            }

            return $pages;
        });

        return [$pages, [
            'units' => $units->pluck('slug')->all(),
            'networks' => $this->networks(),
            'chooser' => ! $isChoosingOff,
            'own_network_only' => $setting->isLimitedToOwnNetwork(),
            'refresh_at' => $this->nextChange($now),
            'settings' => Front::settings(base_path()),
            'proxies' => config('trustedproxy.proxies'),
            'time_zone' => config('app.display_timezone'),
            'style' => 'sha256-'.base64_encode(hash('sha256', self::common($setting)['style'], true)),
        ]];
    }

    /**
     * Makes every page and throws them away. Whatever would stop the publishing stops this too.
     */
    public function check(): void
    {
        $this->build(CarbonImmutable::now());
    }

    /**
     * The page of the unit as the database is at the moment, for the preview in the editor. Nothing is published.
     *
     * @param  ?Unit  $unit  null: what an unknown network gets
     */
    public function preview(?Unit $unit): string
    {
        $setting = Setting::current();

        return self::inPageLanguage($setting, fn (): string => $unit === null
            ? $this->unknownPage(self::units(), $setting)
            : $this->unitPage($unit, $setting, CarbonImmutable::now(), canChoose: false));
    }

    /**
     * @return Collection<int, Unit>
     */
    private static function units(): Collection
    {
        return Unit::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @param  ?array<string, string>  $file  the parts of a page that is a file of its own
     */
    private function unitPage(Unit $unit, Setting $setting, CarbonImmutable $now, bool $canChoose, ?array $file = null): string
    {
        $content = $this->unitContent($unit, $setting, $now);
        $links = $content['columns']->flatten(1)->sum(fn (Category $category): int => $category->links->count());

        return $this->render('unit', ['canChoose' => $canChoose, 'file' => $file] + $content + self::common($setting), $links);
    }

    /**
     * What an unknown network gets: the page for choosing or the message.
     *
     * @param  Collection<int, Unit>  $units
     */
    private function unknownPage(Collection $units, Setting $setting): string
    {
        $usual = Setting::usualWords();
        [$view, $data] = $setting->isChoosingOff()
            ? ['no-unit', ['heading' => $setting->no_unit_title ?? $usual['no_unit_title'], 'explanation' => $setting->no_unit_text ?? $usual['no_unit_text']]]
            : ['chooser', [
                'units' => $units,
                'columns' => self::columnsForChoosing($units->count()),
                'hasIcons' => $units->contains(fn (Unit $unit): bool => $unit->icon !== null),
                'hasDescriptions' => $units->contains(fn (Unit $unit): bool => $unit->description !== null),
                'heading' => $setting->chooser_title ?? $usual['chooser_title'],
                'explanation' => $setting->chooser_text ?? $usual['chooser_text'],
            ]];

        return $this->render($view, $data + self::common($setting), 0);
    }

    /**
     * Not a setting: a few units are easier to look through below each other, many would need scrolling. On a phone
     * there is always one.
     */
    private static function columnsForChoosing(int $units): int
    {
        return match (true) {
            $units <= 5 => 1,
            $units <= 8 => 2,
            default => 3,
        };
    }

    /**
     * @return array{title: string, style: string, font: string, logo: ?string, logoText: ?string, logoSubtext: ?string, canSwitchMode: bool, file: null}
     */
    private static function common(Setting $setting): array
    {
        return [
            'title' => $setting->title,
            'style' => Theme::of($setting)->css($setting->color_scheme).":root{--columns:{$setting->columns}}",
            'font' => $setting->font->value,
            'logo' => $setting->logo,
            'logoText' => $setting->logo_text,
            'logoSubtext' => $setting->logo_subtext,
            'canSwitchMode' => $setting->color_scheme === ColorScheme::System,
            'file' => null,
        ];
    }

    /**
     * The language of the start page can differ from that of the screens.
     *
     * @template T
     *
     * @param  callable(): T  $make
     * @return T
     */
    private static function inPageLanguage(Setting $setting, callable $make): mixed
    {
        $language = app()->getLocale();
        app()->setLocale(Languages::ofPage($setting->locale));

        try {
            return $make();
        } finally {
            app()->setLocale($language);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function unitContent(Unit $unit, Setting $setting, CarbonImmutable $now): array
    {
        $inOrder = fn ($query) => $query->visibleIn($unit)->orderBy('sort_order')->orderBy('id');

        $categories = Category::query()->orderBy('sort_order')->orderBy('id')
            ->with(['links' => $inOrder, 'links.assignments', 'links.badges' => $inOrder])->get()
            ->filter(fn (Category $category): bool => $category->links->isNotEmpty());
        /** @var Collection<int, Link> $links */
        $links = $categories->flatMap(fn (Category $category): Collection => $category->links);
        $quickLinks = $inOrder(QuickLink::query())->get();
        $footerLinks = $inOrder(FooterLink::query())->get();

        foreach ($links as $link) {
            $this->checkAddress($link->name, $link->urlFor($unit), $link->help_url, ...$link->badges->pluck('url'));
        }

        foreach ([...$quickLinks, ...$footerLinks] as $link) {
            $this->checkAddress($link->label, $link->url);
        }

        return [
            'unit' => $unit,
            'messages' => Message::query()->current($now)->visibleIn($unit)->orderBy('id')->get()->sortByDesc(fn (Message $message): int => $message->severity->weight()),
            'quickLinks' => $quickLinks,
            // A category set for a column that the page does not have goes into the last one.
            'columns' => $categories->groupBy(fn (Category $category): int => min($category->column, $setting->columns))->sortKeys(),
            'footerLinks' => $footerLinks,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  int  $links  how many links have to be on the page
     */
    private function render(string $view, array $data, int $links): string
    {
        // The browser may keep a style sheet for as long as its address, with the mark of its content, stays the same.
        $asset = fn (string $path): string => $path.'?v='.substr((string) md5_file(public_path($path)), 0, 8);
        // Pages open in a new tab, as the start page itself has to stay. A call or an e-mail would only leave an empty one.
        $target = fn (string $url): HtmlString => new HtmlString(preg_match('/^(https?|ftps?):/i', $url) ? 'target="_blank" rel="noopener"' : '');
        $formatted = fn (string $text): HtmlString => FormattedText::html($text, $target);
        $html = view("start.{$view}", ['asset' => $asset, 'target' => $target, 'formatted' => $formatted] + $data)->render();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        if (! str_ends_with(trim($html), '</html>') || $document->querySelectorAll('[data-link]')->length !== $links || $document->querySelectorAll('script')->length !== 1) {
            throw new RuntimeException("pages/incomplete: {$view}");
        }

        return $html;
    }

    /**
     * The models let no bad address in, but a link on the page of every visitor is worth a second look.
     */
    private function checkAddress(string $name, ?string ...$addresses): void
    {
        foreach ($addresses as $address) {
            if ($address !== null && ! WebAddress::isValid($address)) {
                throw new RuleViolation(__('":name" has an address that cannot be put on the page.', ['name' => $name]));
            }
        }
    }

    /**
     * @return list<array{string, string}> network and address part, the narrower networks first
     */
    private function networks(): array
    {
        return UnitNetwork::query()->whereHas('unit')->with('unit')->get()
            ->sortByDesc(fn (UnitNetwork $network): int => (Network::parse($network->cidr) ?? throw new RuleViolation(__('":network" is not a valid network. Example: 192.0.2.0/24', ['network' => $network->cidr])))->prefix)
            ->map(fn (UnitNetwork $network): array => [$network->cidr, $network->unit->slug])->values()->all();
    }

    /**
     * The next moment when a message starts or ends: the start of its first day, or of the day after its last one.
     */
    private function nextChange(CarbonImmutable $now): ?int
    {
        $midnight = fn (string $day, int $later): CarbonImmutable => CarbonImmutable::parse($day, config('app.display_timezone'))->addDays($later)->startOfDay();

        return Message::query()->where('is_active', true)->get()
            ->flatMap(fn (Message $message): array => [$message->starts_on ? $midnight($message->starts_on, 0) : null, $message->ends_on ? $midnight($message->ends_on, 1) : null])
            ->filter(fn (?CarbonImmutable $moment): bool => $moment !== null && $moment > $now)
            ->min()?->getTimestamp();
    }

    private static function log(Throwable $exception): void
    {
        try {
            report($exception);
        } catch (Throwable) {
            // On a full disk not even the log can be written.
        }
    }

    private static function warn(string $reason): void
    {
        $title = __('Saved, but the start page could not be updated');
        $body = __('Visitors still see the previous page. The program will try again when someone opens it.').' '.$reason;

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            fwrite(STDERR, "{$title}. {$body}\n");
        } else {
            Notification::make()->danger()->persistent()->title($title)->body(e($body))->send();
        }
    }
}
