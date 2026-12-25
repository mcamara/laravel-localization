<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Tests\TestCase;

/** With the real `route:cache` command and a real route file. */
class RouteCacheTest extends TestCase
{
    public function test_localized_routes_work_with_route_cache(): void
    {
        $this->defineCacheRoutes(str_replace('LANG', dirname(__DIR__).'/lang', <<<'PHP'
        <?php

        use Illuminate\Support\Facades\Route;

        config(['localization.locales' => ['en' => ['prefix' => null], 'nl' => ['prefix' => 'nl']]]);
        app()->useLangPath('LANG');

        Route::localized(function () {
            Route::get('about', fn () => app()->getLocale().' '.route('about'))->name('about');
        });
        PHP));

        $this->assertTrue($this->app->routesAreCached());
        $this->assertPages([
            '/about' => 'en http://localhost/about',
            '/nl/over-ons' => 'nl http://localhost/nl/over-ons',
        ]);
    }

    public function test_route_list_works(): void
    {
        Route::localized(fn () => Route::get('about', fn () => '')->name('about'));

        $this->artisan('route:list')->expectsOutputToContain('nl/over-ons')->assertOk();
    }
}
