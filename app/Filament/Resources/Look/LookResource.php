<?php

namespace App\Filament\Resources\Look;

use App\Enums\ColorScheme;
use App\Enums\Font;
use App\Enums\Preset;
use App\Filament\Resources\Look\Pages\EditLook;
use App\Filament\Support\EditorResource;
use App\Filament\Support\ModelField;
use App\Filament\Support\Preview;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitNetwork;
use App\Rules\Picture;
use App\StartPage\Theme;
use App\Support\Labels;
use App\Support\Languages;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Livewire\Component;

/**
 * Title, logo, colours, typeface, layout and language of the start page, and what an unknown network gets. There is a
 * single record, so there is no list.
 */
class LookResource extends EditorResource
{
    /** A logo chosen just now; the one in use is in "logo". */
    public const FILE = 'logo_file';

    /** The ready-made colours chosen on the form; not a field of the record. */
    public const PRESET = 'preset';

    protected static ?string $model = Setting::class;

    protected static ?string $slug = 'look';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 7;

    public static function getModelLabel(): string
    {
        return __('Look');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Look');
    }

    public static function mark(Model $record): string
    {
        return '';
    }

    public static function previewsBothModes(): bool
    {
        return true;
    }

    public static function previewsUnknownNetwork(?Model $record): bool
    {
        return true;
    }

    protected static function searchTexts(Model $record): array
    {
        return [];
    }

    /**
     * Of the logo only its description goes to the browser, with a mark that changes with the picture.
     *
     * @param  Setting  $record
     */
    public static function state(Model $record): array
    {
        return [
            'logo' => $record->logo === null ? null : Picture::describe($record->logo),
            self::PRESET => Preset::of($record->getAttributes())?->value,
        ] + parent::state($record);
    }

    /**
     * @param  Setting  $record
     */
    public static function save(Model $record, array $data): Model
    {
        $file = Arr::first(Arr::wrap($data[self::FILE] ?? null));

        return parent::save($record, ['logo' => match (true) {
            $file instanceof UploadedFile => Picture::address((string) $file->get()),
            blank($data['logo'] ?? null) => null,
            default => $record->logo,
        }] + $data);
    }

    protected static function fields(): array
    {
        // Changed by hand, it may not be the ready-made one any more.
        $tellPreset = fn (Get $get, Set $set) => $set(self::PRESET, self::preset($get)?->value);
        $colour = fn (string $name, string $placeholder): ColorPicker => ModelField::of(ColorPicker::make($name), Setting::class)->hex()->placeholder($placeholder)->afterStateUpdated($tellPreset);

        return [
            Section::make(__('Name and logo'))->compact()->schema([
                ModelField::text(Setting::class, 'title'),
                ViewField::make('logo')->label(Labels::field('logo'))->view('filament.logo')->viewData(['picture' => fn (): ?string => Setting::current()->logo])->visible(fn (Get $get): bool => filled($get('logo'))),
                FileUpload::make(self::FILE)->label(fn (Get $get): string => filled($get('logo')) ? __('Another logo') : Labels::field('logo'))
                    // Another key after each saving, otherwise the browser would go on showing the file already saved.
                    ->key(fn (Component $livewire): string => self::FILE.($livewire instanceof EditLook ? $livewire->saved : ''))
                    ->storeFiles(false)->previewable(false)
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(Picture::MAX_KILOBYTES)
                    ->validationMessages([
                        'mimetypes' => __('The logo has to be a whole PNG, JPG or WebP picture, at most :pixels pixels wide and high.', ['pixels' => Picture::MAX_PIXELS]),
                        'max' => __('The logo can be at most :size KB.', ['size' => Picture::MAX_KILOBYTES]),
                    ])
                    ->helperText(__('PNG, JPG or WebP, at most :size KB. About 90 pixels of height are enough. Without a logo the word mark of the program is shown.', ['size' => Picture::MAX_KILOBYTES])),
                ModelField::text(Setting::class, 'logo_text')->helperText(__('For example the name of the company. On a phone there is no room for it.')),
                ModelField::text(Setting::class, 'logo_subtext'),
            ]),
            Section::make(__('Colours'))->compact()->columns(['default' => 1, 'sm' => 2])->schema([
                Select::make(self::PRESET)->label(__('Ready-made colours'))->options(Preset::class)->columnSpanFull()
                    ->placeholder(__('Own colours'))
                    ->helperText(__('It fills in the fields below, and each can be changed afterwards. Nothing is on the page until it is saved.'))
                    ->dehydrated(false)
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        $preset = $state instanceof Preset ? $state : Preset::tryFrom(is_string($state) ? $state : '');

                        foreach ($preset?->colours() ?? [] as $field => $value) {
                            $set($field, $value);
                        }
                    }),
                $colour('primary_color', Theme::MAIN)->helperText(__('Headings of the cards and links. Empty: petrol.')),
                $colour('header_color', Theme::HEADER)->helperText(__('Empty: dark grey.')),
                $colour('accent_color', '')->helperText(__('Under the mouse, and on highlighted links. Empty: follows the main colour.')),
                $colour('page_color', Theme::PAGE)->helperText(__('Behind the cards. Empty: light grey.')),
                ModelField::of(Toggle::make('header_gradient'), Setting::class)->columnSpanFull()->afterStateUpdated($tellPreset),
                Callout::make(__('Worth a look'))->warning()->columnSpanFull()
                    ->description(fn (Get $get): string => implode(' ', self::theme($get)->notes()))
                    ->visible(fn (Get $get): bool => self::theme($get)->notes() !== []),
                ModelField::of(ToggleButtons::make('color_scheme'), Setting::class)->options(ColorScheme::class)->grouped()->columnSpanFull()
                    ->helperText(__('When it follows the computer, visitors can switch it at the bottom of the page. The dark colours and the colour of the letters are reckoned by the program.')),
            ]),
            Section::make(__('Letters and layout'))->compact()->columns(['default' => 1, 'sm' => 2])->schema([
                ModelField::of(Select::make('font'), Setting::class)->selectablePlaceholder(false)
                    ->options(fn (): array => Arr::mapWithKeys(Font::cases(), fn (Font $font): array => [$font->value => "{$font->getLabel()} – {$font->hint()}"])),
                ModelField::of(Select::make('columns'), Setting::class)->options(['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5'])->selectablePlaceholder(false)
                    ->helperText(__('In a narrow window there are fewer.')),
                ModelField::of(Select::make('locale'), Setting::class)->options(fn (): array => Languages::names())->columnSpanFull()
                    ->placeholder(fn (): string => __('As the installation: :language', ['language' => Languages::names()[Languages::ofInstallation()] ?? Languages::ofInstallation()]))
                    ->helperText(__('Of the few words that belong to the page itself. Links and messages appear as they were written.')),
            ]),
            self::choosing(),
        ];
    }

    /**
     * What visitors of an unknown network get. Only what is in use is on the form, but what was typed before switching it
     * is saved too. While something is being changed here, the preview shows the page it is about.
     */
    private static function choosing(): Section
    {
        $isSingle = Unit::query()->count() < 2;
        $isOff = fn (Get $get): bool => ! $get('chooser_enabled');
        $isLimited = fn (Get $get): bool => (bool) $get('own_network_only');
        $showIt = fn (Set $set) => $set(Preview::UNIT, Preview::UNKNOWN);
        $words = fn (TextInput|Textarea $field, bool $ofChooser): TextInput|Textarea => $field
            ->placeholder(fn (Get $get): string => Setting::usualWords(Languages::ofPage(is_string($get('locale')) ? $get('locale') : null))[$field->getName()])
            ->visible(fn (Get $get): bool => $isOff($get) !== $ofChooser)->dehydratedWhenHidden()
            ->afterStateUpdated($showIt);
        $empty = __('An empty field means the text shown in grey, in the language of the page.');
        $withoutNetwork = Unit::query()->whereDoesntHave('networks')->orderBy('sort_order')->orderBy('id')->pluck('name');
        $hasNetwork = UnitNetwork::query()->whereHas('unit')->exists();

        return Section::make(__('Choosing a unit'))->compact()
            ->description($isSingle ? __('There is a single unit, so this has no effect.') : null)
            ->schema([
                ModelField::of(Radio::make('chooser_enabled'), Setting::class)->hiddenLabel()
                    ->boolean(__('Automatic'), __('Switched off'))
                    ->descriptions([
                        1 => __('Where the network does not tell the unit, the visitor chooses one, and the browser remembers it.'),
                        0 => __('From an unknown network a message appears. Nobody can choose, and what was chosen earlier does not count.'),
                    ])
                    ->helperText(__('This is a convenience, not a protection. If a page really has to be closed, do it on the server.'))
                    ->afterStateUpdated($showIt),
                Callout::make($hasNetwork ? __('There are units without a network') : __('No unit has a network'))->warning()
                    ->description(fn (Get $get): string => match (true) {
                        $hasNetwork && $isLimited($get) => __('Nobody can open the page of these: :units.', ['units' => $withoutNetwork->implode(', ')]),
                        $hasNetwork => __('Their computers get the message instead of the page of their unit: :units.', ['units' => $withoutNetwork->implode(', ')]),
                        $isLimited($get) => __('Every visitor gets the message. No page opens from anywhere, not even at its own address. Add the networks at the units first.'),
                        default => __('Every visitor gets the message instead of a start page. Add the networks at the units first.'),
                    })
                    ->visible(fn (Get $get): bool => ! $isSingle && $isOff($get) && $withoutNetwork->isNotEmpty()),
                $words(ModelField::text(Setting::class, 'chooser_title'), true),
                $words(ModelField::area(Setting::class, 'chooser_text'), true)->helperText($empty),
                $words(ModelField::text(Setting::class, 'no_unit_title'), false),
                $words(ModelField::area(Setting::class, 'no_unit_text'), false)->helperText(__('For example whom to call.').' '.$empty),
                ModelField::of(Toggle::make('own_network_only'), Setting::class)
                    ->helperText(__('The page of a unit and its download open only on its own computers. The computers of another unit are led to their own page, unknown ones get the message. From such a place the "View" link of the editor does not open either, not even for an admin; the preview does. A file that has already been downloaded stays.'))
                    ->visible($isOff)->dehydratedWhenHidden()
                    ->afterStateUpdated($showIt),
            ]);
    }

    private static function preset(Get $get): ?Preset
    {
        $fields = array_keys(Preset::Petrol->colours());

        return Preset::of(array_combine($fields, array_map(fn (string $field): mixed => $get($field), $fields)));
    }

    /**
     * The colours on the form. What is not a colour yet counts as empty.
     */
    private static function theme(Get $get): Theme
    {
        $rule = (new Setting)->rules()['primary_color'];

        return new Theme(...array_map(
            fn (string $name): ?string => validator([$name => $get($name)], [$name => $rule])->passes() ? $get($name) : null,
            ['primary_color', 'header_color', 'accent_color', 'page_color'],
        ));
    }

    public static function getPages(): array
    {
        return ['index' => EditLook::route('/')];
    }
}
