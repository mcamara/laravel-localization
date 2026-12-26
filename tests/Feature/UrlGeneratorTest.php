<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Routing\UrlGenerator as LaravelUrlGenerator;
use Illuminate\Support\Facades\Route;
use LogicException;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\LocalizationServiceProvider;
use Mcamara\Localization\Routing\FallbackController;
use Mcamara\Localization\Routing\UrlGenerator;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class UrlGeneratorTest extends TestCase
{
    #[DataProvider('cached')]
    public function test_a_visitor_can_put_braces_in_the_url(bool $cached): void
    {
        config(['localization.locales.en.prefix' => 'en']);
        Route::localized(function () {
            Route::get('search/{term}', static fn () => Localization::alternates())->name('search');
        });
        Route::fallback(FallbackController::class);
        $this->routesAreReady($cached);

        // Laravel sees these as a forgotten parameter.
        foreach (['%7Bterm%7D', 'a%7Bb%7Dc', '%7B%7D'] as $term) {
            $this->get("/nl/search/{$term}")->assertOk()->assertExactJson([]);
            $this->get("/search/{$term}")->assertNotFound();
        }

        $this->get('/nl/search/%7Bterm')->assertOk()->assertJsonPath('en', 'http://localhost/en/search/%7Bterm');
        $this->get('/search/%7Bterm')->assertRedirect('http://localhost/en/search/%7Bterm');
    }

    #[DataProvider('cached')]
    public function test_the_error_for_a_missing_route_names_the_locale(bool $cached): void
    {
        Route::localized(fn () => Route::get('about', static fn () => 'about')->name('about'));
        Route::localized(fn () => Route::get('promo', static fn () => 'promo')->name('promo'), ['nl', 'fr']);
        $this->routesAreReady($cached);

        foreach ([
            ['about', 'nl_BE', 'Route [about] not defined in the current locale [nl_BE], only in [en, nl, fr].'],
            ['promo', 'en', 'Route [promo] not defined in the current locale [en], only in [nl, fr].'],
            ['nope', 'nl', 'Route [nope] not defined.'],
        ] as [$name, $locale, $message]) {
            $this->app->setLocale($locale);

            try {
                $this->fail(route($name));
            } catch (RouteNotFoundException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    public function test_another_package_can_use_the_url_generator_first(): void
    {
        $this->app->make('url');

        (new LocalizationServiceProvider($this->app))->register();

        $this->assertInstanceOf(UrlGenerator::class, $this->app->make('url'));
        $this->assertSame('http://localhost/about', url('about'));
    }

    #[DataProvider('replacements')]
    public function test_another_url_generator_is_an_error(string $method): void
    {
        $this->app->{$method}('url', fn () => new LaravelUrlGenerator($this->app['router']->getRoutes(), $this->app['request']));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The URL generator is replaced with [Illuminate\Routing\UrlGenerator]. Remove it, or let it extend [Mcamara\Localization\Routing\UrlGenerator].');

        url('about');
    }

    public static function replacements(): array
    {
        return ['bound again' => ['singleton'], 'extended' => ['extend']];
    }

    public function test_an_app_can_extend_the_url_generator(): void
    {
        $this->app->singleton('url', fn ($app) => new class($app['router']->getRoutes(), $app['request']) extends UrlGenerator {});
        Route::localized(fn () => Route::get('about', static fn () => 'about')->name('about'));
        $this->routesAreReady();
        $this->app->setLocale('nl');

        $this->assertSame('http://localhost/nl/over-ons', route('about'));
    }
}
