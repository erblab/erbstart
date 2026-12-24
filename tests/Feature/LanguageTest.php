<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Resources\Links\LinkResource;
use App\Support\Languages;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\Support\TextFinder;
use Tests\TestCase;

/**
 * Every text of the program comes from lang/<language>.json. The English file is the pattern: a new language is a
 * translated copy of it.
 */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    /** Texts of the framework's error pages. */
    private const ERROR_PAGES = ['Unauthorized', 'Payment Required', 'Forbidden', 'Not Found', 'Page Expired', 'Too Many Requests', 'Server Error', 'Service Unavailable'];

    public function test_no_text_is_left_in_the_code(): void
    {
        $finder = TextFinder::inProgram();

        $this->assertGreaterThan(50, count($finder->translated));
        $this->assertSame([], $finder->hardcoded);
        $this->assertSame([], $finder->dynamic, 'The text has to stand in the code as it is, otherwise a missing one cannot be found.');
    }

    public function test_the_finder_itself_notices_a_text_left_in_the_code(): void
    {
        foreach (["label('Name')", "title('Saved')", "title('Az új jelszó érvényes.')", 'title("Hello {$x}")', "body('it has been moved to the trash')", 'throw new RuleViolation("„{$x}” törölve")'] as $code) {
            $this->assertNotSame([], TextFinder::inCode("<?php {$code};")->hardcoded, $code);
        }

        // Words that a question of the command line brings along by itself, and a word that only introduces something.
        foreach (["confirm(__('Really?'))", "\Laravel\Prompts\confirm(__('Really?'), yes: __('Yes'))", "text(__('Name'), required: true)", "password(__('Password'), required: true)", "'command: '.\$x", '"command: {$x}"'] as $code) {
            $this->assertNotSame([], TextFinder::inCode("<?php {$code};")->hardcoded, $code);
        }

        foreach (["confirm(__('Really?'), yes: __('Yes'), no: __('No'))", "text(__('Name'), required: __('It has to be filled in.'))", '$action->confirm()', "label(__('Name'))", "make('created_at')", "header('Content-Security-Policy', 'nosniff')", "env('APP_NAME')", "discover('App\\\\Filament\\\\Pages')"] as $code) {
            $this->assertSame([], TextFinder::inCode("<?php {$code};")->hardcoded, $code);
        }
    }

    public function test_views_have_no_text_of_their_own(): void
    {
        foreach (glob(resource_path('views/**/*.blade.php')) ?: [] as $file) {
            $text = trim(strip_tags((string) preg_replace(['/\{\{.*?\}\}|\{!!.*?!!\}|\{\{--.*?--\}\}/s', '/<(style|script)\b.*?<\/\1>/s', '/@\w+(\s*\((?:[^()]|\([^()]*\))*\))?/s'], '', (string) file_get_contents($file))));
            $this->assertDoesNotMatchRegularExpression('/\p{L}{2,}/u', $text, $file);
        }

        $this->addToAssertionCount(1);
    }

    public function test_english_file_lists_exactly_the_texts_in_use(): void
    {
        $listed = array_filter(array_keys(self::texts('en')), fn (string $key): bool => ! str_starts_with($key, 'validation.'));
        $used = [...array_map(strval(...), array_keys(TextFinder::inProgram()->translated)), ...self::ERROR_PAGES];

        $this->assertSame([], array_values(array_diff($used, $listed)), 'Missing from lang/en.json');
        $this->assertSame([], array_values(array_diff($listed, $used)), 'Not used any more, but listed in lang/en.json');
    }

    public function test_every_language_is_complete(): void
    {
        $this->assertContains('en', Languages::available());
        $this->assertContains('hu', Languages::available());

        // Every language at once, so that a translator sees the whole list.
        $faults = [];

        foreach (Languages::available() as $language) {
            [$missing, $extra, $broken] = self::compare(self::texts($language));
            $faults[$language] = array_filter(['missing' => $missing, 'not needed' => $extra, 'empty, or a :value is lost' => $broken]);
        }

        $this->assertSame([], array_filter($faults));
    }

    public function test_half_finished_translation_is_listed_and_falls_back_to_english(): void
    {
        $half = array_slice(self::texts('en'), 0, 3) + ['Something old' => 'x'];
        [$missing, $extra] = self::compare($half);
        $this->assertCount(count(self::texts('en')) - 3, $missing);
        $this->assertSame(['Something old'], $extra);

        // A language without a file of its own is the extreme case: every text is English, none is a bare key.
        app()->setLocale('xx');
        $this->assertSame('Trash', __('Trash'));
        $this->get('/admin/login')->assertOk()->assertSee('User name');
        Livewire::test(Login::class)->call('authenticate')->assertHasErrors()->assertDontSee('validation.required');
        $this->assertStringContainsString('required', $this->assertRefused(fn () => Make::category(''))->getMessage());
    }

    /**
     * The visitor of the start page is a stranger; the editor's own screens are on first-name terms.
     */
    public function test_hungarian_speaks_formally_to_the_visitor(): void
    {
        $this->assertSame([
            'Choose a unit' => 'Válasszon részleget',
            'There is no start page for this network.' => 'Ehhez a hálózathoz nem tartozik kezdőlap.',
            'Ask whoever runs this page for help.' => 'Kérjen segítséget az oldal üzemeltetőjétől.',
            'Nothing found. Try another word.' => 'Nincs találat. Próbáljon másik szót.',
            'Forbidden' => 'Ehhez nincs joga',
            'Page Expired' => 'Az oldal lejárt, töltse be újra',
            'Too Many Requests' => 'Túl sok kérés, várjon egy kicsit',
        ], array_map(fn (string $text): string => __($text, locale: 'hu'), array_combine($texts = ['Choose a unit', 'There is no start page for this network.', 'Ask whoever runs this page for help.', 'Nothing found. Try another word.', 'Forbidden', 'Page Expired', 'Too Many Requests'], $texts)));
    }

    public function test_screens_are_hungarian_when_that_is_the_language(): void
    {
        app()->setLocale('hu');
        $this->get('/admin/login')->assertOk()->assertSee('lang="hu"', escape: false)->assertSee('Felhasználónév')->assertDontSee('User name');

        $this->actingAs(Make::admin());
        $this->get('/admin/users')->assertOk()->assertSee('Felhasználók')->assertDontSeeText('Users');
        $this->get('/admin/log')->assertOk()->assertSee('Napló')->assertSee('Felvéve');
        $this->get('/admin/trash')->assertOk()->assertSee('A lomtár üres');
        foreach (['links' => 'Új link', 'categories' => 'Új kategória', 'quick-links' => 'Új gyors elérés', 'messages' => 'Új üzenet', 'footer-links' => 'Lábléc', 'units' => 'Új részleg', 'network-check' => 'Hálózati segítő'] as $path => $text) {
            $this->get("/admin/{$path}")->assertOk()->assertSee($text);
        }
        Make::link([], ['is_highlighted' => true]);
        $this->get('/admin/links')->assertDontSee('Yes')->assertDontSee('True')->assertSee('igen');
        Screens::open(LinkResource::class)->mountAction(CreateAction::class)->assertMountedActionModalSee(['Címke zárójelben', 'Jelvények', 'Előnézet', 'Az előnézet akkor jelenik meg'])
            ->assertMountedActionModalDontSee(['Add a badge', 'It is shown after the name']);
        $this->get('/nothing')->assertNotFound()->assertSee('Ez a cím nem található');
        $this->get('/admin/users')->assertSee('Új felhasználó');
        $this->get('/admin/password')->assertOk()->assertSee('Jelenlegi jelszó');
        $this->assertSame('A(z) „Cím” megadása kötelező.', $this->assertRefused(fn () => Make::category(''))->getMessage());
        $this->artisan('erbstart:admin', ['--no-interaction' => true])->expectsOutputToContain('interaktív');
    }

    /**
     * Compares a translation with the English pattern.
     *
     * @param  array<string, string>  $texts
     * @return array{list<string>, list<string>, list<string>} missing, unneeded and broken keys
     */
    private static function compare(array $texts): array
    {
        $english = self::texts('en');
        $values = function (string $text): array {
            preg_match_all('/:[a-z]+/', $text, $found);

            return collect($found[0])->unique()->sort()->values()->all();
        };

        return [
            array_keys(array_diff_key($english, $texts)),
            array_keys(array_diff_key($texts, $english)),
            array_keys(array_filter(array_intersect_key($texts, $english), fn (string $text, string $key): bool => trim($text) === '' || $values($text) !== $values($english[$key]), ARRAY_FILTER_USE_BOTH)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function texts(string $language): array
    {
        return json_decode((string) file_get_contents(lang_path("{$language}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
