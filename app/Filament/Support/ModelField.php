<?php

namespace App\Filament\Support;

use App\Support\Labels;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

/**
 * Form fields with the label and the rules of the model, so that a mistake is shown next to the field it is in.
 */
class ModelField
{
    /**
     * @param  class-string<Model>  $model
     * @param  ?string  $path  where it is on the form, if not under its own name
     */
    public static function text(string $model, string $name, ?string $path = null): TextInput
    {
        return self::of(TextInput::make($path ?? $name), $model, $name);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function area(string $model, string $name, ?string $path = null): Textarea
    {
        return self::of(Textarea::make($path ?? $name)->rows(2)->autosize(), $model, $name);
    }

    /**
     * A text with buttons for bold, italic and links; see FormattedText.
     *
     * @param  class-string<Model>  $model
     */
    public static function formatted(string $model, string $name, ?string $path = null): MarkdownEditor
    {
        return self::of(MarkdownEditor::make($path ?? $name)->toolbarButtons([['bold', 'italic', 'link']])->minHeight('4rem'), $model, $name);
    }

    /**
     * @template T of Field
     *
     * @param  T  $field
     * @param  class-string<Model>  $model
     * @return T
     */
    public static function of(Field $field, string $model, ?string $name = null): Field
    {
        $name ??= $field->getName();
        $field->label(Labels::field($name));

        // @phpstan-ignore method.notFound (every model of the program has rules)
        foreach ((new $model)->rules()[$name] as $rule) {
            match (true) {
                $rule === 'required' => $field->required(),
                is_string($rule) && str_starts_with($rule, 'max:') && ($field instanceof TextInput || $field instanceof Textarea || $field instanceof MarkdownEditor) => $field->maxLength((int) substr($rule, 4)),
                default => $field->rule($rule),
            };
        }

        return $field;
    }
}
