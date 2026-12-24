<?php

namespace App\Models;

use App\Enums\ColorScheme;
use App\Enums\Font;
use App\Models\Concerns\Tracked;
use App\Policies\AdminOnlyPolicy;
use App\Rules\Picture;
use App\Support\Labels;
use App\Support\Languages;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Look, layout and language of the start page. There is always exactly one row, created with the table.
 *
 * @property string $title
 * @property ?string $logo the picture as a data address; empty: the word mark of the program
 * @property ?string $logo_text next to the logo, in two lines
 * @property ?string $logo_subtext
 * @property ?string $primary_color an empty colour is explained at App\StartPage\Theme
 * @property ?string $header_color
 * @property ?string $accent_color
 * @property ?string $page_color
 * @property bool $header_gradient
 * @property Font $font
 * @property int $columns
 * @property ?string $locale empty: the language set for the installation
 * @property ColorScheme $color_scheme
 * @property bool $chooser_enabled whether a visitor of an unknown network can choose a unit
 * @property ?string $chooser_title the words of the page for choosing; empty: those of the program
 * @property ?string $chooser_text
 * @property ?string $no_unit_title the message that takes its place when it is switched off
 * @property ?string $no_unit_text
 * @property bool $own_network_only whether the page of a unit opens only from its own network; only if nobody can choose
 */
#[Unguarded]
#[UsePolicy(AdminOnlyPolicy::class)]
class Setting extends Model
{
    use Tracked;

    private const COLOUR = ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/iD'];

    public static function current(): self
    {
        return self::query()->firstOrFail();
    }

    public function recordLabel(): string
    {
        return Labels::table('settings');
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'logo' => ['nullable', 'string', new Picture],
            'logo_text' => ['nullable', 'string', 'max:60'],
            'logo_subtext' => ['nullable', 'string', 'max:60'],
            'primary_color' => self::COLOUR,
            'header_color' => self::COLOUR,
            'accent_color' => self::COLOUR,
            'page_color' => self::COLOUR,
            'header_gradient' => ['boolean'],
            'font' => ['required', Rule::enum(Font::class)],
            'columns' => ['required', 'integer', 'between:1,5'],
            'locale' => Languages::rule($this->getRawOriginal('locale')),
            'color_scheme' => ['required', Rule::enum(ColorScheme::class)],
            'chooser_enabled' => ['boolean'],
            'chooser_title' => ['nullable', 'string', 'max:255'],
            'chooser_text' => ['nullable', 'string', 'max:500'],
            'no_unit_title' => ['nullable', 'string', 'max:255'],
            'no_unit_text' => ['nullable', 'string', 'max:500'],
            'own_network_only' => ['boolean'],
        ];
    }

    /**
     * Whether an unknown network gets the message instead of the choice. With a single unit there is nothing to choose, so
     * none of the settings of choosing has any effect.
     */
    public function isChoosingOff(): bool
    {
        return ! $this->chooser_enabled && Unit::query()->count() > 1;
    }

    /**
     * Whoever can choose has to get what was chosen, so the limit needs choosing to be switched off.
     */
    public function isLimitedToOwnNetwork(): bool
    {
        return $this->own_network_only && $this->isChoosingOff();
    }

    /**
     * What stands on the pages of an unknown network as long as nothing else is given, by field.
     *
     * @param  ?string  $language  empty: the present one
     * @return array{chooser_title: string, chooser_text: string, no_unit_title: string, no_unit_text: string}
     */
    public static function usualWords(?string $language = null): array
    {
        return [
            'chooser_title' => __('Choose a unit', locale: $language),
            'chooser_text' => __('The links of the chosen unit appear. This browser remembers the choice, and uses it wherever the network does not tell the unit.', locale: $language),
            'no_unit_title' => __('There is no start page for this network.', locale: $language),
            'no_unit_text' => __('Ask whoever runs this page for help.', locale: $language),
        ];
    }

    protected function casts(): array
    {
        return ['columns' => 'integer', 'header_gradient' => 'boolean', 'font' => Font::class, 'color_scheme' => ColorScheme::class, 'chooser_enabled' => 'boolean', 'own_network_only' => 'boolean'];
    }

    /**
     * A whole picture would make the log unreadable, so it only gets the kind and the size of it.
     */
    protected function loggedValue(string $field, mixed $value): mixed
    {
        return $field === 'logo' && $value !== null ? Picture::describe($value) : $value;
    }
}
