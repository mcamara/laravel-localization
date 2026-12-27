<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\LocalizationServiceProvider;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class PackageRoutesTest extends TestCase
{
    /** The first package registers before ours, like `acme/shop` in a real app, where Laravel uses the order of Composer. */
    protected function getPackageProviders($app): array
    {
        $package = new class($app) extends ServiceProvider
        {
            public function register(): void
            {
                Localization::loadRoutesFrom(__DIR__.'/../Fixtures/package');
            }
        };

        return [$package::class, LocalizationServiceProvider::class];
    }

    #[DataProvider('cached')]
    public function test_a_package_has_its_own_translated_paths(bool $cached): void
    {
        Localization::loadRoutesFrom(__DIR__.'/../Fixtures/other-package');

        Route::localized(function () {
            foreach (['about', 'invoices', 'orders', 'contact'] as $page) {
                Route::get($page, [PageController::class, 'index'])->name($page);
            }
        });

        $this->routesAreReady($cached);

        $this->assertPages([
            '/nl/over-ons' => 'about nl', '/nl/the-app-wins' => 404,
            '/fr/a-propos' => 'about fr', '/fr/about' => 404,
            '/nl/facturen' => 'invoices nl', '/fr/invoices' => 'invoices fr',
            '/nl/bestellingen' => 'orders nl', '/nl/the-last-package-wins' => 404,
            '/about' => 'about en', '/nl/contact' => 'contact nl',
        ]);
    }

    /** A package can add its paths after the app or another package already registered routes. */
    public function test_a_package_can_add_its_paths_later(): void
    {
        Route::localized(fn () => Route::get('invoices', [PageController::class, 'index'])->name('invoices'));

        Localization::loadRoutesFrom(__DIR__.'/../Fixtures/other-package');

        Route::localized(fn () => Route::get('orders', [PageController::class, 'index'])->name('orders'));

        $this->routesAreReady();

        $this->assertPages(['/nl/facturen' => 'invoices nl', '/nl/bestellingen' => 'orders nl']);
    }

    public function test_the_directory_must_exist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The directory [/nope] with translated paths does not exist.');

        Localization::loadRoutesFrom('/nope');
    }
}
