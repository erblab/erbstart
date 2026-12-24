<?php

namespace App\Filament\Support;

use App\Enums\ColorScheme;
use App\Exceptions\RuleViolation;
use App\Models\Unit;
use App\Models\UnitContent;
use App\StartPage\Publisher;
use Closure;
use Dom\HTMLDocument;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Mechanisms\ExtendBlade\ExtendBlade;
use Throwable;

/**
 * The start page next to the form, as it would become. There is no second template and no second logic: the form is
 * really saved, the real page is made, and then all of it is rolled back.
 */
class Preview
{
    public const UNIT = 'preview_unit';

    /** On the form of a unit: the page of that very unit, which may not even exist yet. */
    private const OWN = 'own';

    /** Chosen in the place of a unit: the page for choosing, or the message if choosing is switched off. */
    public const UNKNOWN = 'unknown';

    private const MODE = 'preview_mode';

    /**
     * @param  class-string<EditorResource>  $resource
     * @param  Closure  $save  works like save()
     */
    public static function make(string $resource, Closure $save): Component
    {
        $isOfUnit = $resource::getModel() === Unit::class;

        return Section::make(__('Preview'))
            ->compact()
            ->extraAttributes(['class' => 'start-preview'])
            ->schema([
                Select::make(self::UNIT)->hiddenLabel()->label(__('Unit'))
                    ->options(fn (?Model $record): array => ($isOfUnit ? [self::OWN => __('The page of the unit')] : self::units()->pluck('name', 'id')->all())
                        + ($resource::previewsUnknownNetwork($record) ? [self::UNKNOWN => __('From an unknown network')] : []))
                    ->selectablePlaceholder(false)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Set $set, mixed $state, ?Model $record) => $state ?: $set(self::UNIT, $isOfUnit ? self::OWN : self::firstUnit($record)?->getKey()))
                    ->visible(fn (?Model $record): bool => $isOfUnit ? $resource::previewsUnknownNetwork($record) : self::units()->count() > 1),
                ToggleButtons::make(self::MODE)->hiddenLabel()->label(__('Light or dark'))
                    ->options(['light' => __('Light'), 'dark' => __('Dark')])
                    ->grouped()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Set $set, mixed $state) => $state ?: $set(self::MODE, 'light'))
                    ->visible(fn (Get $get): bool => $resource::previewsBothModes() && in_array($get('color_scheme'), [ColorScheme::System, ColorScheme::System->value], true)),
                View::make('filament.preview')
                    ->viewData(fn (View $component, ?Model $record): array => self::of($resource, $save, $record, self::typed($component))),
            ]);
    }

    /**
     * What is on the form at the moment, before any check.
     *
     * @return array<string, mixed>
     */
    private static function typed(View $component): array
    {
        $state = $component->getContainer()->getRawState();
        $state = is_array($state) ? $state : $state->toArray();
        array_walk_recursive($state, function (mixed &$value): void {
            $value = is_string($value) ? trim($value) : $value;
        });

        return $state;
    }

    /**
     * @param  class-string<EditorResource>  $resource
     * @param  Closure  $save  works like save()
     * @param  array<string, mixed>  $state
     * @return array{html: string, mark: string, hint: ?string, mode: string}
     */
    public static function of(string $resource, Closure $save, ?Model $record, array $state): array
    {
        $html = $mark = '';
        $hint = null;

        DB::beginTransaction();

        try {
            // A copy: the page goes on with the record it has.
            $item = $save($record?->fresh() ?? new ($resource::getModel()), $state);
            $html = self::page($item, $state);
            $mark = $resource::mark($item);
            $hint = $html === '' || $mark === '' || HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector($mark) ? null : $resource::missingHint();
        } catch (RuleViolation $exception) {
            $hint = $exception->getMessage();
        } catch (AuthorizationException) {
            $hint = __('You have no right to do this.');
        } catch (Throwable $exception) {
            report($exception);
            $hint = __('There is no preview of this.');
        } finally {
            DB::rollBack();
        }

        return ['html' => $html ?: self::withoutChange($record, $state), 'mark' => $mark, 'hint' => $hint, 'mode' => ($state[self::MODE] ?? null) === 'dark' ? 'dark' : ($resource::previewsBothModes() ? 'light' : '')];
    }

    /**
     * As long as the form cannot be saved, the page as it is now.
     *
     * @param  array<string, mixed>  $state
     */
    private static function withoutChange(?Model $record, array $state): string
    {
        try {
            return self::page($record, $state);
        } catch (Throwable $exception) {
            report($exception);

            return '';
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function page(?Model $item, array $state): string
    {
        $chosen = $state[self::UNIT] ?? null;
        $units = self::units();
        // A single unit gets every visitor.
        $isUnknown = $chosen === self::UNKNOWN && $units->count() > 1;
        $unit = match (true) {
            $isUnknown => null,
            $item instanceof Unit => $item,
            default => $units->find(is_scalar($chosen) ? $chosen : null) ?? $units->first(),
        };

        return $unit === null && ! $isUnknown ? '' : self::outsideLivewire(fn (): string => app(Publisher::class)->preview($unit));
    }

    /**
     * Livewire puts marks of its own into every view that is made while it renders a component, but this page has to be
     * the same as the published one.
     *
     * @param  callable(): string  $make
     */
    private static function outsideLivewire(callable $make): string
    {
        $blade = app(ExtendBlade::class);
        $components = [];

        while ($component = ExtendBlade::currentRendering()) {
            $components[] = $component;
            $blade->endLivewireRendering();
        }

        try {
            return $make();
        } finally {
            array_map($blade->startLivewireRendering(...), array_reverse($components));
        }
    }

    /**
     * The first unit where the item can be seen.
     */
    public static function firstUnit(?Model $record): ?Unit
    {
        if ($record instanceof Unit) {
            return $record;
        }

        $units = self::units();
        $own = $record instanceof UnitContent && ! $record->is_shared ? $units->whereIn('id', $record->assignments()->pluck('unit_id')) : $units;

        return $own->first() ?? $units->first();
    }

    /**
     * @return Collection<int, Unit>
     */
    private static function units(): Collection
    {
        return ContentResource::units();
    }
}
