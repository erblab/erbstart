<?php

namespace Tests\Feature;

use App\Enums\Preset;
use App\Models\Assignments\LinkUnit;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Rules\Picture;
use App\Rules\StrongPassword;
use App\Rules\WebAddress;
use App\Transfer\Loader;
use App\Transfer\SavedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClassConstant;
use Tests\Support\Make;
use Tests\TestCase;

/**
 * The part "Reference" of docs/developer-guide.md says the same as the program.
 */
class ReferenceTest extends TestCase
{
    use RefreshDatabase;

    private string $guide;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guide = explode("\n## ", explode("\n## Reference\n", (string) file_get_contents(base_path('docs/developer-guide.md')))[1])[0];
    }

    public function test_limits_of_the_fields(): void
    {
        $limits = [];

        foreach ([Unit::class, Category::class, Link::class, LinkUnit::class, Badge::class, QuickLink::class, FooterLink::class, Message::class, Setting::class, User::class] as $class) {
            foreach ((new $class)->rules() as $field => $rules) {
                foreach ($rules as $rule) {
                    if (is_string($rule) && str_starts_with($rule, 'max:')) {
                        $limits[class_basename($class).".{$field}"] = (int) substr($rule, 4);
                    }
                }
            }
        }

        $listed = [
            'name, title, label of anything; tooltip of a badge; label of a link' => [255, ['Unit.name', 'Category.title', 'Link.name', 'Link.label', 'Badge.label', 'Badge.hint', 'QuickLink.label', 'FooterLink.label', 'Message.title', 'Setting.title', 'Setting.chooser_title', 'Setting.no_unit_title', 'User.name']],
            'address, help link' => [2048, ['Link.url', 'Link.help_url', 'LinkUnit.url', 'Badge.url', 'QuickLink.url', 'FooterLink.url']],
            'note, help text' => [2000, ['Link.note', 'Link.help_text', 'LinkUnit.note']],
            'text of a message' => [5000, ['Message.body']],
            'address part of a unit' => [32, ['Unit.slug']],
            'short name of a unit' => [32, ['Unit.short_name']],
            'text next to the logo, each line' => [60, ['Setting.logo_text', 'Setting.logo_subtext']],
            'sentence for choosing a unit, text of the message without a unit' => [500, ['Setting.chooser_text', 'Setting.no_unit_text']],
            'short description of a unit' => [120, ['Unit.description']],
            'icon' => [64, ['Unit.icon', 'Category.icon', 'QuickLink.icon', 'FooterLink.icon']],
            'user name' => [64, ['User.username']],
        ];
        $expected = [];

        foreach ($listed as $what => [$limit, $fields]) {
            $this->assertStringContainsString("| {$what} | {$limit} characters |", $this->guide);
            $expected += array_fill_keys($fields, $limit);
        }

        ksort($limits);
        ksort($expected);
        $this->assertSame($expected, $limits, 'Every field with a limit is in the table.');
        $this->assertStringContainsString('| '.Picture::MAX_KILOBYTES.' KB, '.Picture::MAX_PIXELS.' pixels |', $this->guide);
        $this->assertStringContainsString('| 5 MB, '.$this->constant(Loader::class, 'MAX_ROWS').' items |', $this->guide);
        $this->assertStringContainsString('starts with '.implode(', ', array_map(fn (string $scheme): string => "`{$scheme}:`", array_slice(WebAddress::SCHEMES, 0, -1))).' or `ftps:`', $this->guide);
        $this->assertStringContainsString('**Reserved address parts:** '.implode(', ', array_map(fn (string $part): string => "`{$part}`", $this->constant(Unit::class, 'RESERVED_SLUGS'))).'.', $this->guide);
    }

    public function test_rules_of_the_password(): void
    {
        $this->assertStringContainsString('At least '.StrongPassword::MIN_LENGTH.' characters, at most '.$this->constant(StrongPassword::class, 'MAX_BYTES').' bytes', $this->guide);
        $this->assertStringContainsString('Fewer than '.$this->constant(StrongPassword::class, 'MIN_REMAINING').' letters or digits remain', $this->guide);
    }

    public function test_ready_made_colours(): void
    {
        foreach (Preset::cases() as $preset) {
            $cells = array_map(fn (mixed $value): string => match (true) {
                is_bool($value) => $value ? 'yes' : 'no', $value === null => '', default => "`{$value}`"
            }, array_values($preset->colours()));
            $this->assertStringContainsString(str_replace('  ', ' ', "| {$preset->value} | ".implode(' | ', $cells).' |'), str_replace('  ', ' ', $this->guide), $preset->value);
        }
    }

    public function test_sizes_of_the_start_page(): void
    {
        $css = (string) file_get_contents(public_path('css/start.css'));

        foreach (['max-width: 1280px', '--corner: 5px', '--gap: 14px', 'min-height: 60px', '(max-width: 760px)', '(max-width: 440px)', 'max-width: 430px', 'max-width: 680px', 'max-width: 960px', 'max(210px,', 'font: 15px/', '.name { font-size: 16px; font-weight: 500; }', '.name { font-size: 14.5px; }'] as $part) {
            $this->assertStringContainsString($part, $css);
            preg_match('/[\d.]+(?=px)/', $part, $size);
            $this->assertMatchesRegularExpression('/\b'.preg_quote($size[0], '/').'(,| and| px)/', $this->guide, $part);
        }

        $this->assertSame(2, preg_match_all('/@media \(max-width/', $css), 'Every point where the page changes is listed.');
    }

    public function test_the_saved_file(): void
    {
        $link = Make::link([Make::unit('one', '192.0.2.0/24')]);
        Make::badge($link);
        Make::contents();
        $file = json_decode(SavedFile::make([SavedFile::LOOK, SavedFile::CONTENT]), true);
        $content = $file['content'];
        $parts = [
            '`look`' => $file['look'], '`units[]`' => $content['units'][0], '`messages[]`' => $content['messages'][0], '`quick_links[]`, `footer_links[]`' => $content['quick_links'][0],
            '`categories[]`' => $content['categories'][0], '`links[]`' => $content['categories'][0]['links'][0], '`badges[]`' => $content['categories'][0]['links'][0]['badges'][0],
        ];
        $table = explode('### The file of the predecessor', explode("### The saved file\n", $this->guide)[1])[0];

        foreach ($parts as $part => $row) {
            preg_match('/^\| '.preg_quote($part, '/').' \| (.*) \|$/m', $table, $line);
            preg_match_all('/`([a-z_]+)(?:\[\])?`/', (string) preg_replace('/\([^)]*\)/', '', $line[1] ?? ''), $named);
            $this->assertEqualsCanonicalizing(array_keys($row), $named[1], $part);
        }

        $this->assertSame(['unit', 'url', 'note'], array_keys($content['categories'][0]['links'][0]['units'][0]));
        $this->assertSame(['program', 'format', 'saved_at', 'look', 'content'], array_keys($file));
    }

    public function test_the_file_of_the_predecessor(): void
    {
        $table = explode("### The file of the predecessor program\n", $this->guide)[1];
        preg_match_all("/\[?'([a-zA-Z_]+)'(?=\]| =>|, '|\))/", (string) file_get_contents(app_path('Import/LegacyImport.php')), $used);

        foreach (['branding', 'primaryColor', 'columns', 'default_lang', 'disable_export', 'shortName', 'urlCode', 'ipPrefixes', 'content', 'severity', 'valid_from', 'valid_to', 'is_active', 'pinned', 'urlLabel', 'helpUrl', 'notes', 'notesPerUnit', 'important', 'relatedLinks', 'extraLinks', 'hint', 'footer'] as $field) {
            $this->assertContains($field, $used[1], 'The program does not read it any more.');
            $this->assertMatchesRegularExpression('/[`.]'.$field.'[`.[]/', $table, $field);
        }
    }

    private function constant(string $class, string $name): mixed
    {
        return (new ReflectionClassConstant($class, $name))->getValue();
    }
}
