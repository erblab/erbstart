<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Handbook;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Make;
use Tests\TestCase;

/**
 * The handbooks of the docs folder on the screens of the editor.
 */
class HelpTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/admin/handbooks';

    public function test_everybody_reads_the_books_meant_for_them(): void
    {
        $this->get(self::PAGE)->assertRedirect('/admin/login');

        [$editor, $admin] = [Make::editor(Make::unit('red')), Make::admin()];
        $this->actingAs($editor);
        $this->assertSame(['Handbook for editors', ['Handbook for editors']], $this->titles($this->read()));
        // Nothing secret is in the others, but they would only confuse.
        $this->assertSame('Handbook for editors', $this->titles($this->read('?book=admin'))[0]);

        $this->actingAs($admin);
        $books = ['Handbook for editors', 'Handbook for admins', 'Installing erbstart'];
        $this->assertSame(['Handbook for editors', $books], $this->titles($this->read()));
        $this->assertSame(['Handbook for admins', $books], $this->titles($this->read('?book=admin')));
        $this->assertSame(['Installing erbstart', $books], $this->titles($this->read('?book=installation')));

        foreach (['?book=nothing', '?book[]=admin', '?book=', '?book=../../README'] as $odd) {
            $this->assertSame('Handbook for editors', $this->titles($this->read($odd))[0], $odd);
        }
    }

    public function test_it_is_in_the_language_of_the_user_and_in_english_if_there_is_no_translation(): void
    {
        $this->actingAs(Make::admin(['locale' => 'hu']));
        $this->assertSame('Szerkesztői kézikönyv', $this->titles($this->read())[0]);
        $this->get('/admin/links')->assertSee('Súgó');

        app()->setLocale('de');
        $this->assertStringContainsString('Handbook for editors', new Handbook('editor')->html());
    }

    public function test_every_picture_and_reference_works(): void
    {
        $this->actingAs(Make::admin());
        $pictures = 0;

        foreach (['en', 'hu'] as $language) {
            User::query()->sole()->update(['locale' => $language]);
            $pages = array_combine(Handbook::BOOKS, array_map(fn (string $book): HTMLDocument => $this->read("?book={$book}"), Handbook::BOOKS));

            foreach ($pages as $book => $page) {
                foreach ($page->querySelectorAll('.handbook img') as $picture) {
                    $this->get($picture->getAttribute('src'))->assertOk()->assertHeader('Content-Type', 'image/png');
                    $this->assertNotSame('', $picture->getAttribute('alt'));
                    $pictures++;
                }

                foreach ($page->querySelectorAll('.handbook a, .handbook-contents a') as $link) {
                    $address = $link->getAttribute('href');

                    if (preg_match('/^https?:/', $address) && ! str_starts_with($address, url('/'))) {
                        $this->assertSame(['_blank', 'noopener'], [$link->getAttribute('target'), $link->getAttribute('rel')], $address);

                        continue;
                    }

                    // Another book, or a part of this one or of that one.
                    $this->assertSame(1, preg_match('/^(?:\?book=(\w+))?(?:#(.+))?$/D', $address, $match), "{$language}/{$book}: {$address}");
                    $target = $pages[($match[1] ?? '') ?: $book];
                    isset($match[2]) && $this->assertNotNull($target->getElementById(rawurldecode($match[2])), "{$language}/{$book}: {$address}");
                }
            }
        }

        $this->assertGreaterThan(10, $pictures);
    }

    public function test_only_the_pictures_of_the_handbooks_are_given_and_only_after_login(): void
    {
        $this->get('/admin/handbooks/en/links.png')->assertRedirect('/admin/login');
        $this->actingAs(Make::editor(Make::unit('red')));
        $this->get('/admin/handbooks/en/links.png')->assertOk();

        foreach (['en/nothing.png', 'de/links.png', 'en/..%2Fadmin.md', 'en/admin.md', '..%2Fen/links.png', 'en/links.PNG', 'en/links.png%00'] as $path) {
            $this->get("/admin/handbooks/{$path}")->assertNotFound();
        }
    }

    private function read(string $query = ''): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->get(self::PAGE.$query)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return array{string, list<string>} the book on the page, and all that can be chosen
     */
    private function titles(HTMLDocument $page): array
    {
        return [$page->querySelector('.handbook h1')->textContent, array_map(fn ($link): string => trim($link->textContent), [...$page->querySelectorAll('.handbook-choice > *')]) ?: [$page->querySelector('.handbook h1')->textContent]];
    }
}
