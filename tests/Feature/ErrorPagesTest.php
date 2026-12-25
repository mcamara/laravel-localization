<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ErrorPagesTest extends TestCase
{
    /** The app has its own error page, which shows the locale and a link. */
    private function pages(bool $cached = false): void
    {
        $this->app->make(ExceptionHandler::class)->renderable(fn (HttpException $e) => response(
            implode(' ', [$e->getStatusCode(), app()->getLocale(), Localization::defaultLocale(), Localization::route('about', absolute: false)]), $e->getStatusCode()
        ));

        Route::get('plain', static fn () => abort(404))->name('plain');
        Route::localized(function () {
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('missing', static fn () => abort(404))->name('missing');
        });
        $this->routesAreReady($cached);
    }

    private function assertErrors(array $pages): void
    {
        foreach ($pages as $url => $expected) {
            $this->app->setLocale('en');
            $this->app->forgetScopedInstances();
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

        $this->assertSame('405 nl en /nl/over-ons', $this->post('/nl/over-ons')->getContent());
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

        $this->assertErrors(['http://site.nl/nope' => 'nl', 'http://site.nl/en/nope' => 'en', 'http://site.be/nope' => 'fr']);
    }

    public function test_locales_that_are_not_active_are_ignored(): void
    {
        $this->pages();
        config(['localization.locales' => ['en' => ['prefix' => null]]]);

        $this->assertErrors(['/nl/nope' => '404 en en /about', '/nl/over-ons' => '404 en en /about']);
    }

    public function test_the_fallback_route_of_the_app_keeps_working(): void
    {
        $this->pages();
        Route::fallback(fn () => request()->is('*cms') ? 'cms' : abort(404));

        $this->assertErrors(['/nl/cms' => 'cms', '/nl/nope' => '404 nl en /nl/over-ons']);
    }
}
