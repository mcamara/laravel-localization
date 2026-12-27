<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\Http\SetLocale;
use Mcamara\Localization\Localization as LocalizationService;
use Mcamara\Localization\LocalizationServiceProvider;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\Fixtures\SetTenant;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class SetLocaleTest extends TestCase
{
    #[DataProvider('cached')]
    public function test_a_guest_goes_to_the_login_page_of_the_locale(bool $cached): void
    {
        Route::middleware('web')->group(fn () => Route::localized(function () {
            Route::get('login', [PageController::class, 'index'])->name('login');
            Route::get('account', [PageController::class, 'index'])->name('account')->middleware('auth');
        }));

        $this->routesAreReady($cached);

        $this->get('/account')->assertRedirect('http://localhost/login');
        $this->get('/nl/account')->assertRedirect('http://localhost/nl/inloggen');
    }

    public function test_routes_outside_a_localized_group_keep_the_locale_of_the_app(): void
    {
        config(['app.locale' => 'fr']);
        $this->app->setLocale('fr');
        Route::get('webhook', [PageController::class, 'plain'])->name('webhook');

        $this->assertPages(['/webhook' => 'webhook fr']);
    }

    public function test_the_default_locale_stays_the_same_during_a_request(): void
    {
        Route::localized(fn () => Route::get('default', fn () => Localization::defaultLocale().' '.config('app.locale'))->name('default'));

        $this->assertSame('en', Localization::defaultLocale());
        $this->assertPages(['/nl/default' => 'en nl', '/fr/default' => 'en fr', '/default' => 'en en']);
    }

    public function test_the_default_is_the_first_active_locale_if_app_locale_is_not_active(): void
    {
        config(['app.locale' => 'de']);
        $this->assertSame('en', Localization::defaultLocale());

        config(['localization.locales' => []]);
        $this->assertNull(Localization::defaultLocale());
    }

    /** Laravel Octane starts the app once, and handles every request in a copy with its own config. */
    public function test_a_request_does_not_change_the_locale_of_the_next_one(): void
    {
        Route::localized(fn () => Route::get('about', fn () => app()->getLocale().' '.Localization::defaultLocale())->name('about'));
        Route::get('plain', fn () => app()->getLocale().' '.Localization::defaultLocale())->name('plain');
        $this->routesAreReady();
        $this->app->make(Kernel::class)->pushMiddleware(SetTenant::class);

        $app = $this->app;
        $this->assertTrue($app->resolved(LocalizationService::class));

        foreach (['/nl/over-ons' => 'nl en', '/plain' => 'en en', '/fr/about' => 'fr en', 'http://tenant.test/nl/over-ons' => 'nl fr', '/plain?again' => 'en en', '/about' => 'en en'] as $url => $expected) {
            $copy = clone $app;
            $copy->instance('config', clone $app['config']);
            $this->useApplication($copy);

            $this->assertSame($expected, $copy->make(Kernel::class)->handle(Request::create($url))->getContent(), $url);
            $this->assertSame('en', $app->getLocale(), $url);

            $this->useApplication($app);
            $app->forgetScopedInstances();
        }
    }

    private function useApplication(Application $app): void
    {
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $app->instance('app', $app);
        $app->instance(Container::class, $app);
        $app['router']->setContainer($app);
        $app->make(Kernel::class)->setApplication($app);
    }

    /** In a real app, the kernel already exists when the service providers boot. */
    public function test_middleware_that_another_package_added_stays(): void
    {
        $this->app->make(Kernel::class);
        $this->app['router']->pushMiddlewareToGroup('web', SetTenant::class);

        $this->app->getProvider(LocalizationServiceProvider::class)->boot();

        $this->assertContains(SetTenant::class, $this->app['router']->getMiddlewareGroups()['web']);
    }

    public static function tenantMiddleware(): array
    {
        $cases = [];

        foreach (self::cached() as $name => [$cached]) {
            foreach (['web', 'global', 'priority'] as $place) {
                $cases["{$name}, {$place}"] = [$cached, $place];
            }
        }

        return $cases;
    }

    #[DataProvider('tenantMiddleware')]
    public function test_a_tenant_can_have_fewer_locales_and_its_own_default(bool $cached, string $place): void
    {
        $kernel = $this->app->make(Kernel::class);
        $group = ['web'];

        match ($place) {
            'web' => $kernel->prependMiddlewareToGroup('web', SetTenant::class),
            'global' => $kernel->pushMiddleware(SetTenant::class),
            'priority' => [$group[] = SetTenant::class, $kernel->addToMiddlewarePriorityBefore(SetLocale::class, SetTenant::class)],
        };

        Route::middleware($group)->group(fn () => Route::localized(function () {
            Route::get('default', fn () => Localization::defaultLocale())->name('default');
            Route::get('account', [PageController::class, 'index'])->name('account')->middleware('auth');
        }));

        $this->routesAreReady($cached);

        $this->assertPages(['http://all.test/fr/default' => 'en', 'http://all.test/nl/default' => 'en']);
        $this->refreshLocales();
        $this->assertPages(['http://tenant.test/nl/default' => 'fr']);
        $this->refreshLocales();
        $this->assertPages(['http://tenant.test/default' => 404, 'http://tenant.test/account' => 404]);
    }

    /** Each real request starts with the config of the app. */
    private function refreshLocales(): void
    {
        $this->app->forgetScopedInstances();
        $this->app->setLocale('en');
        config(['localization.locales' => ['en' => ['prefix' => null], 'nl' => ['prefix' => 'nl'], 'fr' => ['prefix' => 'fr']]]);
    }
}
