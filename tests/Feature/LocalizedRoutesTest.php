<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use LogicException;
use Mcamara\Localization\Http\SetLocale;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class LocalizedRoutesTest extends TestCase
{
    #[DataProvider('cached')]
    public function test_every_route_exists_once_per_locale(bool $cached): void
    {
        Route::get('plain', [PageController::class, 'plain'])->name('plain');

        Route::prefix('admin')->name('admin.')->group(function () {
            Route::localized(function () {
                Route::get('users', [PageController::class, 'index'])->name('users');
                Route::get('roles', [PageController::class, 'index'])->name('roles');
            });
        });

        Route::localized(function () {
            Route::get('/', [PageController::class, 'index'])->name('home');
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('number/{id}', [PageController::class, 'show'])->name('number')->whereNumber('id');
            Route::resource('photos', PageController::class)->only('index', 'show')->parameters(['photos' => 'id']);
        });

        $this->routesAreReady($cached);

        $this->assertPages([
            '/' => 'home en', '/nl' => 'home nl', '/fr' => 'home fr',
            '/about' => 'about en', '/nl/over-ons' => 'about nl', '/fr/about' => 'about fr', '/nl/about' => 404, '/en/about' => 404,
            '/admin/users' => 'admin.users en', '/nl/beheer/gebruikers' => 'admin.users nl', '/fr/admin/users' => 'admin.users fr', '/nl/admin/roles' => 'admin.roles nl',
            '/nl/number/5' => 'number nl 5', '/nl/number/five' => 404,
            '/nl/photos' => 'photos.index nl', '/fr/photos/7' => 'photos.show fr 7',
        ]);

        $this->assertArrayNotHasKey('about', Route::getRoutes()->getRoutesByName());
        $this->assertNull(Route::getRoutes()->getByName('plain')->getAction('locale'));
        $this->assertNotContains(SetLocale::class, Route::getRoutes()->getByName('plain')->middleware());
    }

    #[DataProvider('cached')]
    public function test_routes_with_their_own_domain(bool $cached): void
    {
        Route::localized(function () {
            Route::domain('admin.site.com')->group(fn () => Route::get('about', [PageController::class, 'index'])->name('admin.about'));
            Route::domain('{account}.shop.com')->group(function () {
                Route::get('orders/{id}', fn (string $account, string $id) => "{$account} {$id} ".route('orders', [$account, 6]))->name('orders');
            });
            Route::get('status', [PageController::class, 'index'])->name('status')->domain('status.site.com');
            Route::get('about', [PageController::class, 'promo'])->name('about');
        });
        Route::domain('outer.site.com')->group(fn () => Route::localized(fn () => Route::get('outer', [PageController::class, 'index'])->name('outer')));

        $this->routesAreReady($cached);

        $this->assertPages([
            'http://admin.site.com/about' => 'admin.about en', 'http://admin.site.com/nl/about' => 'admin.about nl',
            'http://acme.shop.com/orders/5' => 'acme 5 http://acme.shop.com/orders/6', 'http://acme.shop.com/nl/orders/5' => 'acme 5 http://acme.shop.com/nl/orders/6',
            'http://status.site.com/nl/status' => 'status nl', 'http://site.com/nl/status' => 404,
            'http://outer.site.com/outer' => 'outer en', 'http://outer.site.com/nl/outer' => 'outer nl',
            'http://site.com/about' => 'about en', 'http://site.com/nl/over-ons' => 'about nl', 'http://site.com/nl/about' => 404,
        ]);
    }

    #[DataProvider('cached')]
    public function test_routes_in_some_locales_only(bool $cached): void
    {
        Route::localized(fn () => Route::get('promo', [PageController::class, 'promo'])->name('promo'), locales: ['en', 'nl']);
        Route::localized(locales: ['fr'], routes: fn () => Route::get('soldes', [PageController::class, 'promo'])->name('sale'));

        $this->routesAreReady($cached);

        $this->assertPages(['/promo' => 'promo en', '/nl/promo' => 'promo nl', '/fr/promo' => 404, '/fr/soldes' => 'sale fr', '/soldes' => 404]);
    }

    #[DataProvider('cached')]
    public function test_model_binding_uses_the_locale_and_the_column_of_the_route(bool $cached): void
    {
        Route::middleware('web')->group(fn () => Route::localized(function () {
            Route::get('posts/{post}', [PageController::class, 'post'])->name('posts.show');
            Route::get('posts-by-id/{post:id}', [PageController::class, 'post'])->name('posts.by-id');
        }));

        $this->routesAreReady($cached);

        $this->assertPages([
            '/posts/hello' => 'posts.show en en:slug=hello',
            '/nl/berichten/hallo' => 'posts.show nl nl:slug=hallo',
            '/nl/berichten-op-id/5' => 'posts.by-id nl nl:id=5',
        ]);
    }

    #[DataProvider('cached')]
    public function test_domains_with_and_without_prefixes(bool $cached): void
    {
        config(['localization.locales' => [
            'en' => ['prefix' => null, 'domain' => 'site.com'],
            'de' => ['prefix' => 'de', 'domain' => 'site.com'],
            'nl' => ['prefix' => null, 'domain' => 'site.nl'],
            'nl_BE' => ['prefix' => 'nl', 'domain' => 'site.be'],
            'fr_BE' => ['prefix' => 'fr', 'domain' => 'site.be'],
        ]]);

        Route::localized(function () {
            Route::get('/', [PageController::class, 'index'])->name('home');
            Route::get('{category}/{page}', [PageController::class, 'index'])->name('page');
            Route::get('about', [PageController::class, 'index'])->name('about');
        });

        $this->routesAreReady($cached);

        $this->assertPages([
            'http://site.com/about' => 'about en', 'http://site.com/de/about' => 'about de', 'http://site.com/de' => 'home de',
            'http://site.nl/over-ons' => 'about nl', 'http://site.nl/about' => 404,
            'http://site.be/nl/over-ons' => 'about nl_BE', 'http://site.be/fr/about' => 'about fr_BE', 'http://site.be/about' => 404,
            'http://site.nl/fr/iets' => 'page nl', // `fr` isn't a prefix on this domain.
            'http://other.com/about' => 404,
        ]);
        $this->assertSame('http://site.be/nl/over-ons', route('about.nl_BE'));
        $this->assertSame('http://site.com/de/about', route('about.de'));
    }

    #[DataProvider('cached')]
    public function test_a_catch_all_without_a_prefix_leaves_other_locales_alone(bool $cached): void
    {
        Route::localized(function () {
            Route::get('{category}/{page}', [PageController::class, 'index'])->name('page')->where('category', '^[a-z]+$');
            Route::get('{any}', [PageController::class, 'index'])->name('any')->where('any', '.*');
        });

        $this->routesAreReady($cached);

        $this->assertPages([
            '/a/b' => 'page en', '/nl/a/b' => 'page nl', '/A/b' => 'any en',
            '/nl' => 404, '/nlx' => 'any en', '/nlx/b' => 'page en', '/a/b/c' => 'any en',
        ]);
        $this->assertSame('http://localhost/a/b', route('page.en', ['a', 'b']));
    }

    public function test_routes_need_a_name(): void
    {
        $this->assertFails(LogicException::class, 'The route [about] in Route::localized() needs a name.', fn () => Route::get('about', fn () => ''));

        Route::name('admin.')->group(function () {
            $this->assertFails(LogicException::class, 'The route [users] in Route::localized() needs a name.', fn () => Route::get('users', fn () => ''));
        });
    }

    public function test_mistakes_have_a_clear_message(): void
    {
        $this->assertFails(InvalidArgumentException::class, 'Route::localized() uses locales that are not in config/localization.php: xx.', fn () => null, ['en', 'xx']);
        $this->assertFails(LogicException::class, 'Route::localized() cannot be used inside another Route::localized().', fn () => Route::localized(fn () => null));

        config(['localization.locales' => ['en' => ['prefix' => null, 'domain' => 'site.com'], 'nl' => ['prefix' => 'nl']]]);
        $this->assertFails(LogicException::class, 'If one locale in config/localization.php has a domain, all of them need one.', fn () => null);

        config(['localization.locales' => ['en' => ['prefix' => null], 'nl' => []]]);
        $this->assertFails(LogicException::class, 'The locales [en] and [nl] in config/localization.php have the same URL.', fn () => null);

        config(['localization.locales' => ['en' => ['prefix' => null, 'domain' => 'site.com'], 'nl' => ['prefix' => null, 'domain' => 'site.nl']]]);
        $message = 'The route [admin] in Route::localized() has the domain [admin.site.com], but the locales in config/localization.php have their own domains. Move the route outside Route::localized().';
        $this->assertFails(LogicException::class, $message, fn () => Route::domain('admin.site.com')->group(fn () => Route::get('admin', fn () => '')->name('admin')));
        $this->assertFails(LogicException::class, $message, fn () => Route::get('admin', fn () => '')->name('admin')->domain('admin.site.com'));
        Route::domain('admin.site.com')->group(fn () => $this->assertFails(LogicException::class, $message, fn () => Route::get('admin', fn () => '')->name('admin')));
    }

    /** After a mistake, the routes that already existed must still be there. */
    private function assertFails(string $exception, string $message, \Closure $routes, ?array $locales = null): void
    {
        Route::get('plain', [PageController::class, 'plain'])->name('plain');

        try {
            Route::localized($routes, $locales);
            $this->fail("No exception: {$message}");
        } catch (LogicException $e) {
            $this->assertInstanceOf($exception, $e);
            $this->assertSame($message, $e->getMessage());
        }

        $this->assertNotNull(Route::getRoutes()->getByAction(PageController::class.'@plain'));
    }
}
