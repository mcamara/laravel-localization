<?php

namespace Mcamara\Localization\Tests\Feature;

use Closure;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\Routing\FallbackController;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ErrorPagesTest extends TestCase
{
    /** The app has its own error page, which shows the locale and a link. */
    private function pages(bool $cached = false, string|Closure $fallback = FallbackController::class): void
    {
        $this->app->make(ExceptionHandler::class)->renderable(fn (HttpException $e) => response(
            implode(' ', [$e->getStatusCode(), app()->getLocale(), Localization::defaultLocale(), Localization::route('about', absolute: false)]), $e->getStatusCode()
        ));

        Route::get('plain', static fn () => abort(404))->name('plain');
        Route::localized(function () {
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('missing', static fn () => abort(404))->name('missing');
        });
        Route::fallback($fallback);
        $this->routesAreReady($cached);
    }

    private function assertErrors(array $pages): void
    {
        foreach ($pages as $url => $expected) {
            // A new request, which knows nothing about the previous one. Laravel Octane does the same.
            $this->app['request']->route()?->flushController();
            $this->app->forgetScopedInstances();
            $this->app->setLocale('en');
            $this->assertSame($expected, $this->get($url)->getContent(), $url);
        }
    }

    #[DataProvider('cached')]
    public function test_the_error_page_uses_the_language_of_the_url(bool $cached): void
    {
        $this->pages($cached);

        $this->assertErrors([
            '/nl/nope' => '404 nl en /nl/over-ons', '/fr/nope/more' => '404 fr en /fr/about', '/nope' => '404 en en /about', '/nlx' => '404 en en /about',
            '/nl/missing' => '404 nl en /nl/over-ons', '/plain' => '404 en en /about',
        ]);

        // Laravel only uses the fallback route for GET, but the page is still in Dutch.
        $this->assertSame('405 nl en /nl/over-ons', $this->post('/nl/over-ons')->getContent());
    }

    public function test_the_message_for_an_api_is_the_same_as_without_the_fallback_route(): void
    {
        $this->routesAreReady();
        $message = $this->getJson('/nl/api/nope')->assertNotFound()->json('message');

        Route::fallback(FallbackController::class);

        $this->assertSame('The route nl/api/nope could not be found.', $message);
        $this->getJson('/nl/api/nope')->assertNotFound()->assertJson(['message' => $message]);
    }

    public function test_domains(): void
    {
        config(['localization.locales' => [
            'en' => ['prefix' => null, 'domain' => 'site.com'],
            'nl' => ['prefix' => null, 'domain' => 'site.nl'],
            'de' => ['prefix' => null, 'domain' => 'site.de'],
            'en_GB' => ['prefix' => 'en', 'domain' => 'site.de'],
            'fr' => ['prefix' => 'fr', 'domain' => '{shop}.site.be'],
            'nl_BE' => ['prefix' => 'nl', 'domain' => '{shop}.site.be'],
        ]]);
        $this->app->make(ExceptionHandler::class)->renderable(fn (HttpException $e) => response(app()->getLocale()));
        Route::localized(fn () => Route::get('about', fn () => '')->name('about'));
        Route::fallback(FallbackController::class);
        $this->routesAreReady();

        $this->assertErrors([
            'http://site.com/nope' => 'en', 'http://site.nl/nope' => 'nl', 'http://site.de/nope' => 'de', 'http://a.site.be/nl/nope' => 'nl_BE', 'http://a.site.be/nope' => 'fr',
            'http://site.nl/fr/nope' => 'nl', 'http://other.com/nope' => 'en', 'http://a.b.site.be/nl/nope' => 'en',
        ]);
    }

    public function test_the_default_locale_with_a_prefix_on_a_domain(): void
    {
        config(['localization.locales' => [
            'nl' => ['prefix' => null, 'domain' => 'site.nl'], 'en' => ['prefix' => 'en', 'domain' => 'site.nl'],
            'fr' => ['prefix' => 'fr', 'domain' => 'site.be'], 'de' => ['prefix' => 'de', 'domain' => 'site.be'],
        ]]);
        $this->app->make(ExceptionHandler::class)->renderable(fn (HttpException $e) => response(app()->getLocale()));
        Route::fallback(FallbackController::class);

        $this->assertErrors(['http://site.nl/nope' => 'nl', 'http://site.nl/en/nope' => 'en', 'http://site.be/nope' => 'fr']);

        // The default locale of the app, and not the first one.
        config(['localization.locales' => ['nl' => ['prefix' => 'nl', 'domain' => 'site.eu'], 'en' => ['prefix' => 'en', 'domain' => 'site.eu']]]);
        $this->assertErrors(['http://site.eu/nope' => 'en', 'http://site.eu/nl/nope' => 'nl']);
    }

    /** Otherwise, a link to the homepage in the header breaks the error page. */
    public function test_the_app_locale_is_not_one_of_the_locales(): void
    {
        config(['app.locale' => 'en', 'localization.locales' => ['nl' => ['prefix' => 'nl'], 'fr' => ['prefix' => 'fr']]]);
        $this->pages();

        $this->assertErrors(['/nope' => '404 nl nl /nl/over-ons', '/fr/nope' => '404 fr nl /fr/about']);
    }

    public function test_the_app_locale_is_not_one_of_the_locales_on_a_domain(): void
    {
        config(['app.locale' => 'en', 'localization.locales' => [
            'nl' => ['prefix' => 'nl', 'domain' => 'site.be'], 'fr' => ['prefix' => 'fr', 'domain' => 'site.be'], 'de' => ['prefix' => 'de', 'domain' => 'site.de'],
        ]]);
        $this->app->make(ExceptionHandler::class)->renderable(fn (HttpException $e) => response(app()->getLocale()));
        Route::fallback(FallbackController::class);

        $this->assertErrors(['http://site.be/nope' => 'nl', 'http://site.de/nope' => 'de', 'http://other.com/nope' => 'nl']);
    }

    public function test_locales_that_are_not_active_are_ignored(): void
    {
        $this->pages();
        config(['localization.locales' => ['en' => ['prefix' => null]]]);

        $this->assertErrors(['/nl/nope' => '404 en en /about', '/nl/over-ons' => '404 en en /about']);
    }

    public function test_it_can_be_called_from_your_own_fallback_route(): void
    {
        $this->pages(fallback: fn (Request $request) => $request->is('*cms') ? 'cms' : app(FallbackController::class)($request));

        $this->assertErrors(['/nl/cms' => 'cms', '/nl/nope' => '404 nl en /nl/over-ons']);
        $this->get('/en/about')->assertRedirect('http://localhost/about');
    }

    public function test_only_the_redirects_need_the_fallback_route(): void
    {
        $this->pages(fallback: fn () => abort(404));

        $this->assertErrors(['/nl/nope' => '404 nl en /nl/over-ons', '/en/about' => '404 en en /about', '/nl/missing' => '404 nl en /nl/over-ons']);
    }
}
