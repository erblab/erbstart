<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The guides and handbooks in docs/en and docs/hu: they name what is on the screen, and say the same in both languages.
 * That the commands work is shown by tests/packages/probe.py.
 */
class HandbookTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        return ['English' => ['en'], 'Hungarian' => ['hu']];
    }

    #[DataProvider('languages')]
    public function test_bold_words_are_on_the_screen_exactly_like_that(string $language): void
    {
        app()->setLocale($language);
        $names = ['link', 'unit', 'category', 'message', 'user'];
        $screen = array_merge(
            array_values(json_decode((string) file_get_contents(lang_path("{$language}.json")), true)),
            array_map(fn (string $name): string => __('filament-actions::create.single.label', ['label' => __($name)]), $names),
            array_map(fn (string $key): string => __("filament-actions::{$key}"), ['create.single.modal.actions.create.label', 'edit.single.modal.actions.save.label', 'delete.single.label']),
        );

        foreach (['editor', 'admin'] as $book) {
            preg_match_all('/\*\*(.+?)\*\*/', $this->read("docs/{$language}/{$book}.md"), $bold);
            $this->assertGreaterThan(20, count($bold[1]));
            $this->assertSame([], array_values(array_diff($bold[1], $screen)), "{$language}/{$book}");
        }
    }

    public function test_both_languages_have_the_same_parts_commands_and_pictures(): void
    {
        foreach (['installation', 'editor', 'admin'] as $book) {
            [$english, $hungarian] = [$this->read("docs/en/{$book}.md"), $this->read("docs/hu/{$book}.md")];

            foreach (['/^```\w+\n.*?^```$/ms', '/!\[.*?\]\((.*?)\)/', '/^#+ /m', '/^\d+\. /m', '/^\| /m', '/^- /m'] as $what) {
                preg_match_all($what, $english, $one);
                preg_match_all($what, $hungarian, $other);
                $this->assertSame(end($one), end($other), "{$book}: {$what}");
            }
        }
    }

    #[DataProvider('languages')]
    public function test_every_reference_leads_somewhere(string $language): void
    {
        foreach (['README.md', 'docs/developer-guide.md', "docs/{$language}/installation.md", "docs/{$language}/editor.md", "docs/{$language}/admin.md"] as $file) {
            preg_match_all('/\]\((?!https?:)([^)#\s]*)(?:#([^)\s]+))?\)/', (string) preg_replace('/`[^`\n]*`/', '', $this->read($file)), $references, PREG_SET_ORDER);

            foreach ($references as $reference) {
                $target = $reference[1] === '' ? base_path($file) : dirname(base_path($file)).'/'.$reference[1];
                $this->assertFileExists($target, "{$file}: {$reference[1]}");

                if (isset($reference[2])) {
                    // The way GitHub makes them of the headings.
                    preg_match_all('/^#+ (.+)$/m', (string) file_get_contents($target), $headings);
                    $this->assertContains($reference[2], array_map(fn (string $heading): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower($heading))), $headings[1]), $file);
                }
            }
        }
    }

    public function test_the_guide_has_the_samples_as_they_are(): void
    {
        foreach (['compose.yml', 'compose.proxy.yml'] as $sample) {
            $this->assertStringContainsString("```yaml\n".$this->read("install/{$sample}").'```', $this->read('docs/en/installation.md'));
        }
    }

    public function test_every_command_of_the_program_that_is_named_exists(): void
    {
        $commands = array_keys(app(Kernel::class)->all());

        foreach ([...glob(base_path('docs/*/*.md')) ?: [], base_path('docs/developer-guide.md'), base_path('README.md'), base_path('CHANGELOG.md')] as $file) {
            preg_match_all('/\berbstart:(?=[a-z])[a-z-]+/', (string) file_get_contents($file), $named);
            $this->assertSame([], array_values(array_diff($named[0], $commands)), $file);
        }
    }

    private function read(string $file): string
    {
        return (string) file_get_contents(base_path($file));
    }
}
