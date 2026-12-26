<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\Tests\Fixtures\Post;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class AlternatesTest extends TestCase
{
    /** Every page shows its alternates as JSON. */
    private function pages(bool $cached = false): void
    {
        $page = static fn () => Localization::alternates();

        // Hello exists in all locales, the draft doesn't exist in French.
        Route::bind('article', static fn (string $slug) => new Post(['id' => 5, 'slugs' => match (true) {
            str_contains($slug, 'draft') => ['en' => 'draft', 'nl' => 'draft-nl'],
            default => ['en' => 'hello', 'nl' => 'hallo', 'fr' => 'salut & ça va'],
        }]));
        Route::bind('upper', static fn (string $value) => strtoupper($value));

        Route::middleware('web')->group(function () use ($page) {
            Route::get('plain', $page)->name('plain');

            Route::localized(function () use ($page) {
                Route::get('/', $page)->name('home');
                Route::get('about', $page)->name('about');
                Route::post('about', $page)->name('about.store');
                Route::get('articles/{article}', $page)->name('articles.show');
                Route::get('{upper}/list/{page?}', $page)->name('list')->defaults('source', 'web')->defaults('page', '1');
                Route::get('signed/{article}', $page)->name('signed')->middleware('signed');
                Route::get('signed-relative/{article}', $page)->name('signed-relative')->middleware('signed:relative');
            });

            Route::localized(fn () => Route::get('promo', $page)->name('promo'), ['en', 'nl']);
        });

        $this->routesAreReady($cached);
    }

    #[DataProvider('cached')]
    public function test_the_current_page_in_every_locale(bool $cached): void
    {
        $this->pages($cached);
        $h = 'http://localhost';

        foreach ([
            '/' => ['en' => $h, 'nl' => "$h/nl", 'fr' => "$h/fr"],
            '/nl/over-ons' => ['en' => "$h/about", 'nl' => "$h/nl/over-ons", 'fr' => "$h/fr/about"],
            '/nl/promo' => ['en' => "$h/promo", 'nl' => "$h/nl/promo"],
            '/articles/hello' => ['en' => "$h/articles/hello", 'nl' => "$h/nl/articles/hallo", 'fr' => "$h/fr/articles/salut%20&%20%C3%A7a%20va"],
            '/nl/articles/draft-nl' => ['en' => "$h/articles/draft", 'nl' => "$h/nl/articles/draft-nl"],
            // The value from the URL, not what Route::bind() made of it, and without the route's defaults.
            '/abc/list' => ['en' => "$h/abc/list", 'nl' => "$h/nl/abc/list", 'fr' => "$h/fr/abc/list"],
            '/fr/abc/list/2' => ['en' => "$h/abc/list/2", 'nl' => "$h/nl/abc/list/2", 'fr' => "$h/fr/abc/list/2"],
        ] as $url => $expected) {
            $this->assertSame($expected, $this->get($url)->assertOk()->json(), $url);
        }
    }

    #[DataProvider('cached')]
    public function test_the_query_string_stays(bool $cached): void
    {
        $this->pages($cached);

        $this->assertSame('http://localhost/nl/over-ons?empty=&filter%5B0%5D=a%20b&page=2', $this->get('/about?page=2&filter[0]=a+b&empty=')->json('nl'));

        // A number as name must not end up in the path.
        $this->assertSame('http://localhost/nl/abc/list?0=x', $this->get('/abc/list?0=x')->json('nl'));
    }

    #[DataProvider('cached')]
    public function test_pages_without_alternates(bool $cached): void
    {
        $this->pages($cached);

        $this->assertSame([], $this->get('/plain')->assertOk()->json());
        $this->assertSame([], Localization::alternates());
        $this->assertNull(Localization::url('nl'));

        // There is no page to link to after a POST request.
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->assertSame([], $this->post('/about')->assertOk()->json());
    }

    public function test_locales_that_are_not_active_are_left_out(): void
    {
        $this->pages();
        config(['localization.locales' => ['nl' => ['prefix' => 'nl'], 'fr' => ['prefix' => 'fr']]]);

        $this->assertSame(['nl', 'fr'], array_keys($this->get('/nl/over-ons')->json()));
        $this->assertNull(Localization::url('en'));
        $this->assertNull(Localization::url('xx'));

        // The page exists, but only in a locale that this tenant doesn't use.
        config(['localization.locales' => ['fr' => ['prefix' => 'fr']]]);
        $this->assertNull(Localization::route('promo', locale: 'fr'));
    }

    #[DataProvider('mistakes')]
    public function test_route_throws_if_the_route_or_locale_is_unknown(string $name, ?string $locale, string $message): void
    {
        foreach ([false, true] as $cached) {
            $this->refreshApplication();
            $this->pages($cached);
            $this->app->setLocale('nl_BE');

            try {
                $this->fail('No error, but '.var_export(Localization::route($name, locale: $locale), true));
            } catch (RouteNotFoundException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    public static function mistakes(): array
    {
        return [
            'unknown locale' => ['about', 'de', 'Cannot link to route [about]: the locale [de] is not active, only [en, nl, fr].'],
            'unknown current locale' => ['about', null, 'Cannot link to route [about]: the locale [nl_BE] is not active, only [en, nl, fr].'],
            'typing mistake' => ['abuot', 'nl', 'Route [abuot] not defined in Route::localized().'],
            'outside the group' => ['outside', 'nl', 'Route [outside] not defined in Route::localized().'],
        ];
    }

    #[DataProvider('cached')]
    public function test_route_returns_null_if_the_page_does_not_exist(bool $cached): void
    {
        $this->pages($cached);
        $draft = new Post(['id' => 5, 'slugs' => ['en' => 'draft', 'nl' => 'draft-nl']]);

        $this->assertSame('http://localhost/promo', Localization::route('promo'));
        $this->assertSame('http://localhost/nl/articles/draft-nl', Localization::route('articles.show', $draft, 'nl'));
        $this->assertSame('/nl/articles/draft-nl', Localization::route('articles.show', ['article' => $draft], 'nl', absolute: false));
        $this->assertNull(Localization::route('articles.show', $draft, 'fr'));
        $this->assertNull(Localization::route('promo', locale: 'fr'));

        $this->app->setLocale('nl');
        $this->assertSame('http://localhost/nl/over-ons', Localization::route('about'));

        // A forgotten parameter is a mistake in the code, so it must not look like a missing page.
        $this->expectException(UrlGenerationException::class);
        Localization::route('articles.show');
    }

    public static function signedPages(): array
    {
        return [
            'signed' => ['signed', true, false],
            'temporary' => ['signed', true, true],
            'relative' => ['signed-relative', false, false],
            'relative temporary' => ['signed-relative', false, true],
        ];
    }

    #[DataProvider('signedPages')]
    public function test_signed_pages_get_a_new_signature(string $name, bool $absolute, bool $temporary): void
    {
        $this->pages(cached: true);
        $post = new Post(['id' => 5, 'slugs' => ['en' => 'hello', 'nl' => 'hallo', 'fr' => 'salut']]);
        $expires = now()->addHour();

        $url = URL::signedRoute("{$name}.en", ['article' => $post, 'user' => 3], $temporary ? $expires : null, $absolute);
        $dutch = $this->get($url)->assertOk()->json('nl');

        $this->assertStringStartsWith("http://localhost/nl/{$name}/hallo?", $dutch);
        $this->assertSame('3', Request::create($dutch)->query('user'));
        $this->assertSame($temporary ? (string) $expires->timestamp : null, Request::create($dutch)->query('expires'));
        $this->assertSame($url, str_replace($absolute ? '' : 'http://localhost', '', $this->get($dutch)->assertOk()->json('en')));

        if ($temporary) {
            $this->travel(2)->hours();
            $this->get($dutch)->assertForbidden();
        }
    }

    public function test_a_signature_that_is_a_list_is_ignored(): void
    {
        Route::localized(fn () => Route::get('about', fn () => Localization::alternates())->name('about'));
        $this->routesAreReady();

        foreach (['signature[]=1', 'signature[a]=1&expires[]=2', 'signature=1&expires[]=2'] as $query) {
            $this->assertSame('http://localhost/nl/over-ons?page=2', $this->get("/about?{$query}&page=2")->assertOk()->json('nl'), $query);
        }
    }

    public function test_a_page_without_a_valid_signature_is_never_signed(): void
    {
        $this->pages();
        $url = URL::signedRoute('signed.en', 'hello');

        foreach (['/about?signature=wrong&page=2', '/about?'.parse_url($url, PHP_URL_QUERY).'&page=2'] as $page) {
            $this->assertSame('http://localhost/nl/over-ons?page=2', $this->get($page)->json('nl'));
        }
    }

    public function test_domains(): void
    {
        config(['localization.locales' => [
            'en' => ['prefix' => null, 'domain' => 'site.com'],
            'nl_BE' => ['prefix' => 'nl', 'domain' => 'site.be'],
        ]]);
        $this->pagesWithoutPromo();

        $this->assertSame(
            ['en' => 'https://site.com/about?page=2', 'nl_BE' => 'https://site.be/nl/over-ons?page=2'],
            $this->get('https://site.be/nl/over-ons?page=2')->json()
        );

        $url = URL::signedRoute('relative.en', absolute: false);
        $this->assertStringStartsWith('https://site.be/nl/relative?signature=', $dutch = $this->get("https://site.com{$url}")->assertOk()->json('nl_BE'));
        $this->get($dutch)->assertOk();
    }

    private function pagesWithoutPromo(): void
    {
        Route::localized(function () {
            Route::get('about', fn () => Localization::alternates())->name('about');
            Route::get('relative', fn () => Localization::alternates())->name('relative')->middleware('signed:relative');
        });
        $this->routesAreReady();
    }

    #[DataProvider('cached')]
    public function test_hreflang_tags(bool $cached): void
    {
        config(['localization.locales' => [
            'en' => ['prefix' => null], 'nl_BE' => ['prefix' => 'nl'], 'fr' => ['prefix' => 'fr'],
        ]]);
        $page = static fn () => Blade::render('<x-localization::hreflang />');

        Route::localized(fn () => Route::get('about', $page)->name('about'));
        Route::localized(fn () => Route::get('promo', $page)->name('promo'), ['nl_BE', 'fr']);
        Route::localized(fn () => Route::get('french', $page)->name('french'), ['fr']);
        $this->routesAreReady($cached);

        $this->assertSame(implode("\n", [
            '<link rel="alternate" hreflang="en" href="http://localhost/about?a=1&amp;b=%22%3E">',
            '<link rel="alternate" hreflang="nl-BE" href="http://localhost/nl/over-ons?a=1&amp;b=%22%3E">',
            '<link rel="alternate" hreflang="fr" href="http://localhost/fr/about?a=1&amp;b=%22%3E">',
            '<link rel="alternate" hreflang="x-default" href="http://localhost/about?a=1&amp;b=%22%3E">',
        ]), $this->content('/nl/over-ons?a=1&b=">'));

        $this->assertStringNotContainsString('x-default', $promo = $this->content('/fr/promo'));
        $this->assertSame(2, substr_count($promo, '<link'));
        $this->assertSame('', $this->content('/fr/french'));
    }

    private function content(string $url): string
    {
        return trim($this->get($url)->assertOk()->getContent());
    }
}
