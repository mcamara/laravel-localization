<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Contracts\DetectsLocale;
use Mcamara\Localization\Detection\BrowserPreference;
use Mcamara\Localization\Routing\FallbackController;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\Fixtures\Post;
use Mcamara\Localization\Tests\Fixtures\SetTenant;
use Mcamara\Localization\Tests\Fixtures\User;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RedirectsTest extends TestCase
{
    private const PREFIXED = [
        'en' => ['prefix' => 'en'],
        'nl' => ['prefix' => 'nl'],
        'fr' => ['prefix' => 'fr'],
    ];

    private function pages(bool $cached = false, array $locales = self::PREFIXED): void
    {
        config(['localization.locales' => $locales]);

        Route::middleware('web')->group(function () {
            Route::get('plain', [PageController::class, 'plain'])->name('plain');

            Route::localized(function () {
                Route::get('/', [PageController::class, 'index'])->name('home');
                Route::get('about', [PageController::class, 'index'])->name('about');
                Route::get('number/{id}', [PageController::class, 'show'])->name('number');
                Route::post('contact', [PageController::class, 'index'])->name('contact.store');
            });

            Route::localized(fn () => Route::get('promo', [PageController::class, 'promo'])->name('promo'), array_slice(array_keys(config('localization.locales')), 0, 2));

            // After everything else, as in an app with pages from a CMS.
            Route::localized(fn () => Route::get('{slug}', fn (string $slug) => "cms {$slug}")->name('cms')->where('slug', '[a-z]+-cms'));

            Route::fallback(FallbackController::class);
        });

        $this->routesAreReady($cached);
    }

    private function assertRedirects(array $pages, array $headers = []): void
    {
        foreach ($pages as $url => $expected) {
            $response = $this->get($url, $headers);

            $expected === 404
                ? $this->assertSame(404, $response->getStatusCode(), $url)
                : $this->assertSame([302, str_starts_with($expected, 'http') ? $expected : "http://localhost{$expected}"], [$response->getStatusCode(), $response->headers->get('Location')], $url);
        }
    }

    #[DataProvider('cached')]
    public function test_a_url_without_a_locale_goes_to_the_language_of_the_visitor(bool $cached): void
    {
        $this->pages($cached);

        $this->assertPages(['/plain' => 'plain en']);
        $this->assertRedirects([
            '/' => '/nl',
            '/about' => '/nl/over-ons',
            '/about?page=2&a[]=b' => '/nl/over-ons?a%5B0%5D=b&page=2',
            '/over-ons' => '/nl/over-ons',
            '/number/5' => '/nl/number/5',
            '/page-cms' => '/nl/page-cms',
            '/nope' => 404, '/number/5/more' => 404, '/nl/nope' => 404, '/nl/about' => 404,
        ], ['Accept-Language' => 'nl-BE,en;q=0.5']);
    }

    #[DataProvider('cached')]
    public function test_the_next_language_is_used_if_the_page_does_not_exist(bool $cached): void
    {
        $this->pages($cached);

        $this->assertRedirects(['/promo' => '/nl/promo'], ['Accept-Language' => 'fr,nl;q=0.8']);
        $this->assertRedirects(['/promo' => '/en/promo', '/about' => '/fr/about'], ['Accept-Language' => 'fr']);
        $this->assertRedirects(['/about' => '/en/about'], ['Accept-Language' => 'ja']);
        $this->assertRedirects(['/about' => '/en/about'], ['Accept-Language' => '']);
    }

    /** Without cached routes, a test can lose the names of opened pages. That must not become an error page. */
    public function test_a_page_without_a_url_is_not_found(): void
    {
        Route::localized(fn () => Route::get('about', [PageController::class, 'index'])->name('about'));
        $this->routesAreReady();
        $this->get('/about')->assertOk();
        Route::getRoutes()->refreshNameLookups();

        $this->get('/en/about')->assertNotFound();
    }

    #[DataProvider('cached')]
    public function test_a_translated_slug_stays_in_the_language_of_its_path(bool $cached): void
    {
        $this->models($cached);

        // `berichten` is only a path in Dutch, and `posts` only in the other two.
        $this->assertRedirects([
            '/posts/my-post' => '/en/posts/my-post',
            '/berichten/mijn-bericht?page=2' => '/nl/berichten/mijn-bericht?page=2',
            '/blog/my-post' => '/en/blog/my-post',
            '/camel/my-post' => '/en/camel/my-post',
            '/dutch-french/mijn-bericht' => '/fr/dutch-french/mijn-bericht',
            // The same in every language, so these go to the language of the visitor.
            '/posts-by-id/12' => '/fr/posts-by-id/12',
            '/injected/12' => '/fr/injected/12',
        ], ['Accept-Language' => 'fr,nl;q=0.8']);
    }

    /** The fallback route runs before the middleware of the page, so a redirect would tell a guest what exists. */
    #[DataProvider('cached')]
    public function test_a_redirect_never_looks_up_a_model(bool $cached): void
    {
        $this->models($cached);

        foreach (['post', 'blog_post', 'user'] as $parameter) {
            Route::bind($parameter, fn () => $this->fail("The redirect looked up {{$parameter}}."));
        }

        $this->assertRedirects([
            '/users/1' => '/nl/users/1', '/blog/my-post' => '/en/blog/my-post', '/camel/my-post' => '/en/camel/my-post', '/posts-by-id/12' => '/nl/berichten-op-id/12',
            '/posts-by-slug/my-post' => '/en/posts-by-slug/my-post',
        ], ['Accept-Language' => 'nl']);
    }

    private function models(bool $cached): void
    {
        config(['localization.locales' => self::PREFIXED]);

        Route::middleware('web')->group(function () {
            Route::localized(function () {
                Route::get('posts/{post}', [PageController::class, 'post'])->name('posts.show');
                Route::get('posts-by-id/{post:id}', [PageController::class, 'post'])->name('posts.by-id');
                Route::get('posts-by-slug/{post:slug}', [PageController::class, 'post'])->name('posts.by-slug');
                Route::get('blog/{post}', [PageController::class, 'post'])->name('blog');
                Route::get('camel/{blog_post}', fn (Post $blogPost) => 'camel')->name('camel');
                Route::get('injected/{id}', fn (Post $post, string $id) => 'injected')->name('injected');
                Route::get('users/{user}', fn (User $user) => 'user')->name('users.show')->middleware('auth');
            });
            Route::localized(fn () => Route::get('dutch-french/{post}', [PageController::class, 'post'])->name('dutch-french'), ['nl', 'fr']);
            // Matches the same URLs in English, but it's another page.
            Route::localized(fn () => Route::get('{section}/{page}', [PageController::class, 'index'])->name('cms'), ['en']);
            Route::fallback(FallbackController::class);
        });

        $this->routesAreReady($cached);
    }

    public function test_only_get_and_head_redirect(): void
    {
        $this->pages();

        $this->post('/about')->assertStatus(405);
        $this->post('/contact')->assertStatus(405);
        $this->head('/about')->assertRedirect('http://localhost/en/about');
        $this->get('/contact')->assertNotFound();
    }

    public function test_the_response_can_be_cached_safely(): void
    {
        $this->pages();
        $response = $this->get('/about');

        $this->assertSame(['Accept-Language', 'Cookie'], $response->baseResponse->getVary());
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
    }

    public function test_the_order_of_the_detectors(): void
    {
        $this->pages();
        $browser = ['Accept-Language' => 'fr'];

        $this->actingAs(new User(['id' => 1, 'locale' => null]));
        $this->assertRedirects(['/about' => '/fr/about'], $browser);

        $this->actingAs(new User(['id' => 1, 'locale' => 'nl-BE']));
        $this->assertRedirects(['/about' => '/nl/over-ons'], $browser);

        $this->withUnencryptedCookie('locale', 'en');
        $this->assertRedirects(['/about' => '/en/about'], $browser);

        $this->withSession(['locale' => 'fr']);
        $this->assertRedirects(['/about' => '/fr/about'], $browser);
    }

    public function test_somebody_who_logs_in_stays_in_the_language_of_the_page(): void
    {
        $this->pages();

        $this->get('/nl/over-ons')->assertOk();
        $this->actingAs(new User(['id' => 1, 'locale' => 'fr']));

        $this->assertRedirects(['/' => '/nl']);
    }

    public function test_your_own_detector(): void
    {
        $this->pages();
        config(['localization.detect' => [CountryPreference::class, BrowserPreference::class]]);

        $this->assertRedirects(['/about' => '/nl/over-ons', '/promo' => '/nl/promo'], ['X-Country' => 'BE', 'Accept-Language' => 'en']);
        $this->assertRedirects(['/about' => '/fr/about'], ['X-Country' => 'FR', 'Accept-Language' => 'fr']);
    }

    public function test_unknown_languages_are_ignored(): void
    {
        $this->pages();
        $this->withUnencryptedCookie('locale', '../../evil');

        $this->assertRedirects(['/about' => '/fr/about'], ['Accept-Language' => 'fr']);
    }

    public function test_flash_messages_survive_the_redirect(): void
    {
        foreach (['/form' => 'en', '/en/form' => null] as $url => $prefix) {
            $this->refreshApplication();
            config(['localization.locales' => ['en' => ['prefix' => $prefix], 'nl' => ['prefix' => 'nl']]]);

            Route::middleware('web')->group(function () use ($url) {
                Route::localized(fn () => Route::get('form', fn () => session('status').'|'.old('name'))->name('form'));
                Route::get('save', fn () => redirect($url)->with('status', 'Saved')->withInput(['name' => 'Jo']));
                Route::fallback(FallbackController::class);
            });
            $this->routesAreReady();

            $this->followingRedirects()->get('/save')->assertContent('Saved|Jo');
            $this->get(route('form'))->assertContent('|');
        }
    }

    public function test_regional_languages(): void
    {
        $this->pages(locales: ['en_GB' => ['prefix' => 'uk'], 'nl_BE' => ['prefix' => 'be'], 'nl' => ['prefix' => 'nl']]);

        foreach (['nl-BE' => '/be/over-ons', 'nl' => '/nl/over-ons', 'nl-NL' => '/nl/over-ons', 'en-US' => '/uk/about', 'en' => '/uk/about'] as $language => $url) {
            $this->assertRedirects(['/about' => $url], ['Accept-Language' => $language]);
        }
    }

    public function test_another_region_goes_to_the_default_locale(): void
    {
        config(['app.locale' => 'en_GB']);
        $this->pages(locales: ['en_US' => ['prefix' => 'us'], 'en_GB' => ['prefix' => 'uk'], 'nl_BE' => ['prefix' => 'be'], 'nl_NL' => ['prefix' => 'nl']]);

        foreach (['en-US' => '/us/about', 'en-GB' => '/uk/about', 'en-AU' => '/uk/about', 'en' => '/uk/about', 'nl' => '/be/over-ons'] as $language => $url) {
            $this->assertRedirects(['/about' => $url], ['Accept-Language' => $language]);
        }
    }

    public function test_a_page_that_is_missing_in_the_best_region(): void
    {
        config(['app.locale' => 'en_GB']);
        $this->pages(locales: ['nl' => ['prefix' => 'nl'], 'en_US' => ['prefix' => 'us'], 'en_GB' => ['prefix' => 'uk']]);
        Route::localized(fn () => Route::get('sale', fn () => 'sale')->name('sale'), locales: ['nl', 'en_US']);
        $this->routesAreReady();

        foreach (['en-AU,nl;q=0.5' => '/us/sale', 'en-GB' => '/us/sale', 'nl' => '/nl/sale', 'fr' => '/nl/sale'] as $language => $url) {
            $this->assertRedirects(['/sale' => $url], ['Accept-Language' => $language]);
        }
    }

    #[DataProvider('cached')]
    public function test_only_locales_of_the_current_domain(bool $cached): void
    {
        $this->pages($cached, [
            'en' => ['prefix' => null, 'domain' => 'site.com'],
            'de' => ['prefix' => 'de', 'domain' => 'site.com'],
            'nl_BE' => ['prefix' => 'nl', 'domain' => 'site.be'],
            'fr_BE' => ['prefix' => 'fr', 'domain' => 'site.be'],
        ]);

        $this->assertRedirects([
            'http://site.be/about' => 'http://site.be/fr/about',
            'http://site.com/ueber' => 404,
            'http://other.com/about' => 404,
        ], ['Accept-Language' => 'de,en;q=0.9,fr;q=0.8']);
        $this->assertRedirects(['http://site.be/about' => 'http://site.be/nl/over-ons'], ['Accept-Language' => 'de,en;q=0.9']);
        $this->assertPages(['http://site.com/about' => 'about en']);
    }

    public function test_only_active_locales_of_a_tenant(): void
    {
        $this->app->make(Kernel::class)->prependMiddlewareToGroup('web', SetTenant::class);
        $this->pages();

        $this->assertRedirects(['http://tenant.test/about' => 'http://tenant.test/fr/about'], ['Accept-Language' => 'en']);
    }

    #[DataProvider('cached')]
    public function test_a_hidden_locale_never_redirects_by_language(bool $cached): void
    {
        $this->pages($cached, ['en' => ['prefix' => null], 'nl' => ['prefix' => 'nl']]);
        $this->withHeaders(['Accept-Language' => 'nl']);

        $this->assertPages(['/' => 'home en', '/about' => 'about en', '/over-ons' => 404]);
    }

    #[DataProvider('cached')]
    public function test_the_prefix_of_a_hidden_locale_is_removed(bool $cached): void
    {
        $this->pages($cached, ['en' => ['prefix' => null], 'nl' => ['prefix' => 'nl']]);

        foreach ([
            '/en' => '', '/en/about' => '/about', '/en/about?a=1' => '/about?a=1', '/en/number/5' => '/number/5', '/en/page-cms' => '/page-cms',
        ] as $url => $expected) {
            $this->get($url)->assertStatus(301)
                ->assertHeader('Location', "http://localhost{$expected}")
                ->assertHeader('Cache-Control', 'no-cache, private');
        }

        foreach (['/en/nope', '/en/plain', '/en//evil.com', '/english', '/enabout'] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->post('/en/about')->assertStatus(405);
    }

    public function test_a_prefix_of_another_locale_is_not_removed(): void
    {
        $this->pages(locales: ['en' => ['prefix' => null], 'en_US' => ['prefix' => 'en']]);

        Route::localized(fn () => Route::get('british', [PageController::class, 'index'])->name('british'), ['en']);

        $this->assertPages(['/en/about' => 'about en_US', '/en/nope' => 404, '/british' => 'british en', '/en/british' => 404]);
    }

    #[DataProvider('cached')]
    public function test_catch_all_routes(bool $cached): void
    {
        config(['localization.locales' => self::PREFIXED]);
        Route::localized(function () {
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('{slug}', [PageController::class, 'index'])->name('cms');
        });
        Route::localized(fn () => Route::get('{any}', [PageController::class, 'index'])->name('any')->where('any', '.*'), ['en']);
        Route::fallback(FallbackController::class);
        $this->routesAreReady($cached);

        // `/nl/{slug}` matches `/nl/about` too, but `about` is a page of its own.
        $this->assertRedirects(['/about' => '/nl/over-ons', '/other' => '/nl/other', '/a/b' => '/en/a/b', '/nl/a/b' => 404], ['Accept-Language' => 'nl']);
    }

    #[DataProvider('cached')]
    public function test_the_prefix_of_a_hidden_locale_is_removed_with_catch_all_routes(bool $cached): void
    {
        Route::localized(function () {
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('{any}', [PageController::class, 'index'])->name('any')->where('any', '.*');
        });
        Route::fallback(FallbackController::class);
        $this->routesAreReady($cached);

        $this->get('/en/about')->assertStatus(301)->assertHeader('Location', 'http://localhost/about');
        $this->assertPages(['/england' => 'any en', '/a/en' => 'any en']);
    }

    public function test_a_localized_fallback_route_is_not_a_page(): void
    {
        config(['localization.locales' => self::PREFIXED]);
        Route::localized(fn () => Route::fallback(fn () => abort(404))->name('fallback'));
        Route::fallback(FallbackController::class);
        $this->routesAreReady();

        $this->assertRedirects(['/nope' => 404, '/nl/nope' => 404]);
    }

    public function test_it_works_without_a_session(): void
    {
        config(['localization.locales' => self::PREFIXED]);
        Route::localized(fn () => Route::get('about', [PageController::class, 'index'])->name('about'));
        Route::fallback(FallbackController::class);
        $this->routesAreReady();

        $this->assertRedirects(['/about' => '/nl/over-ons'], ['Accept-Language' => 'nl']);
    }

    public function test_it_can_be_called_from_your_own_fallback_route(): void
    {
        config(['localization.locales' => self::PREFIXED]);
        Route::localized(fn () => Route::get('about', [PageController::class, 'index'])->name('about'));
        Route::any('{any}', fn (Request $request) => $request->is('cms') ? 'cms' : app(FallbackController::class)($request))->where('any', '.*');
        $this->routesAreReady();

        $this->assertRedirects(['/about' => '/en/about', '/nope' => 404]);
        $this->assertPages(['/cms' => 'cms']);
        $this->post('/about')->assertNotFound();
    }
}

class CountryPreference implements DetectsLocale
{
    public function detect(Request $request): string|array|null
    {
        return $request->header('X-Country') === 'BE' ? ['nl', 'fr'] : null;
    }
}
