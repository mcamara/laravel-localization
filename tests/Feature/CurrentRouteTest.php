<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The current route has the name from the route file, without the locale. */
class CurrentRouteTest extends TestCase
{
    private function pages(bool $cached = false): void
    {
        Route::localized(function () {
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('products', [PageController::class, 'routeChecks'])->name('products');
            Route::get('products/{id}', [PageController::class, 'routeChecks'])->name('products.show');
            Route::get('info', [PageController::class, 'promo'])->name('info.nl');
        });
        Route::get('domains', [PageController::class, 'plain'])->name('domains.nl');

        $this->routesAreReady($cached);
    }

    #[DataProvider('cached')]
    public function test_it_has_the_name_from_the_route_file(bool $cached): void
    {
        $this->pages($cached);

        $this->assertPages(['/about' => 'about en', '/nl/over-ons' => 'about nl', '/fr/about' => 'about fr', '/nl/over-ons?again' => 'about nl']);
    }

    #[DataProvider('cached')]
    public function test_names_that_end_with_a_locale(bool $cached): void
    {
        $this->pages($cached);

        $this->assertPages(['/domains' => 'domains.nl en', '/info' => 'info.nl en', '/nl/info' => 'info.nl nl']);
    }

    #[DataProvider('cached')]
    public function test_checks_of_the_current_route(bool $cached): void
    {
        $this->pages($cached);

        foreach (['', '/nl'] as $prefix) {
            $this->get("{$prefix}/products")->assertExactJson(['products' => true, 'products.*' => false, 'products.show' => false]);
            $this->get("{$prefix}/products/5")->assertExactJson(['products' => false, 'products.*' => true, 'products.show' => true]);
        }
    }

    #[DataProvider('cached')]
    public function test_links_still_work_after_the_page_was_opened(bool $cached): void
    {
        $this->pages($cached);
        $this->get('/nl/over-ons')->assertOk();
        $this->get('/fr/about')->assertOk();

        $this->assertSame('http://localhost/nl/over-ons', route('about.nl'));
        $this->assertSame('http://localhost/fr/about', route('about'));
        $this->app->setLocale('nl');
        $this->assertSame('http://localhost/nl/over-ons', route('about'));
        $this->assertSame('http://localhost/nl/over-ons', action([PageController::class, 'index']));
    }

    public function test_it_works_with_fake_events(): void
    {
        $this->pages();
        Event::fake();

        $this->assertPages(['/nl/over-ons' => 'about nl']);
    }

    public function test_other_listeners_get_the_same_name(): void
    {
        $this->pages();
        $names = [];
        Event::listen(RouteMatched::class, function (RouteMatched $event) use (&$names) {
            $names[] = $event->route->getName();
        });

        $this->get('/nl/over-ons');

        $this->assertSame(['about'], $names);
    }
}
