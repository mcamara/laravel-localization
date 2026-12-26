<?php

namespace Mcamara\Localization\Tests\Feature;

use Exception;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\Fixtures\SetTenant;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Errors before SetLocale: maintenance mode, a session that can't start, an expired form. */
class EarlyErrorsTest extends TestCase
{
    private bool $handlerExists = false;

    /** Before all service providers, like bootstrap/app.php. */
    protected function resolveApplicationExceptionHandler($app): void
    {
        parent::resolveApplicationExceptionHandler($app);

        if ($this->handlerExists) {
            $app->instance(ExceptionHandler::class, $this->wrap($app->make(ExceptionHandler::class)));
        } else {
            // What `$exceptions->render()` does.
            $app->afterResolving(Handler::class, $this->addErrorPage(...));
        }
    }

    /** What Collision does. */
    private function wrap(ExceptionHandler $handler): ExceptionHandler
    {
        return new class($handler) implements ExceptionHandler
        {
            public function __construct(private ExceptionHandler $handler) {}

            public function report(Throwable $e) {}

            public function shouldReport(Throwable $e)
            {
                return false;
            }

            public function renderForConsole($output, Throwable $e) {}

            public function render($request, Throwable $e)
            {
                return $this->handler->render($request, $e);
            }

            public function renderable(callable $callback): void
            {
                $this->handler->renderable($callback);
            }
        };
    }

    private function addErrorPage(ExceptionHandler $handler): void
    {
        $handler->renderable(fn (Throwable $e) => response(implode(' ', [
            $e instanceof HttpException ? $e->getStatusCode() : 500, app()->getLocale(), Localization::defaultLocale(),
        ])));
    }

    private function routes(bool $cached = false): void
    {
        Route::middleware('web')->group(function () {
            Route::get('nl/plain', [PageController::class, 'index'])->name('plain');
            Route::localized(function () {
                Route::get('about', [PageController::class, 'index'])->name('about');
                Route::post('about', [PageController::class, 'index'])->name('about.save');
            });
        });
        $this->routesAreReady($cached);
    }

    /** A middleware that fails, for every page or in the "web" group. */
    private function breakMiddleware(string $place, Throwable $error = new Exception): void
    {
        $this->app->bind('fails', fn () => new class($error)
        {
            public function __construct(private Throwable $error) {}

            public function handle(): never
            {
                throw $this->error;
            }
        });

        $kernel = $this->app->make(Kernel::class);
        $place === 'web' ? $kernel->prependMiddlewareToGroup('web', 'fails') : $kernel->pushMiddleware('fails');
    }

    private function assertErrors(array $pages, string $method = 'GET', string $default = 'en'): void
    {
        foreach ($pages as $url => $expected) {
            // A new request, which knows nothing about the previous one. Laravel Octane does the same.
            $this->app->forgetScopedInstances();
            $this->app->setLocale($default);
            $this->assertSame($expected, $this->call($method, $url)->getContent(), $url);
        }
    }

    #[DataProvider('cached')]
    public function test_the_web_group(bool $cached): void
    {
        $this->routes($cached);
        $this->breakMiddleware('web');

        // A route outside Route::localized() keeps the default locale, also if its path looks like Dutch.
        $this->assertErrors(['/nl/over-ons' => '500 nl en', '/fr/about' => '500 fr en', '/about' => '500 en en', '/nl/plain' => '500 en en']);
    }

    public function test_a_default_locale_with_a_prefix(): void
    {
        config(['app.locale' => 'nl']);
        $this->routes();
        $this->breakMiddleware('web');

        // English is the one without a prefix, and the route knows that.
        $this->assertErrors(['/about' => '500 en nl', '/nl/over-ons' => '500 nl nl'], default: 'nl');
    }

    public function test_global_middleware(): void
    {
        $this->routes();
        $this->breakMiddleware('global');

        // Laravel doesn't know the route yet, so only the URL counts.
        $this->assertErrors(['/nl/over-ons' => '500 nl en', '/about' => '500 en en', '/nlx' => '500 en en', '/nl/plain' => '500 nl en']);
    }

    public function test_maintenance_mode(): void
    {
        $this->routes();
        config(['app.maintenance' => ['driver' => 'cache', 'store' => 'array']]);
        $this->app->make(Kernel::class)->prependMiddleware(PreventRequestsDuringMaintenance::class);
        $this->app->maintenanceMode()->activate(['status' => 503]);

        $this->assertErrors(['/nl/over-ons' => '503 nl en', '/about' => '503 en en']);
    }

    public function test_an_expired_form(): void
    {
        $this->routes();
        $this->breakMiddleware('web', new TokenMismatchException);

        $this->assertErrors(['/nl/about' => '419 nl en', '/about' => '419 en en'], 'POST');
    }

    public function test_urls_without_a_route(): void
    {
        $this->routes();

        $this->assertErrors(['/nl/nope' => '404 nl en', '/nope' => '404 en en']);
        $this->assertErrors(['/nl/nope' => '404 nl en', '/nl/plain' => '405 nl en', '/nope' => '404 en en'], 'POST');
    }

    public static function places(): array
    {
        return ['web' => ['web'], 'global' => ['global']];
    }

    #[DataProvider('places')]
    public function test_domains(string $place): void
    {
        config(['localization.locales' => [
            'en' => ['prefix' => null, 'domain' => 'site.com'],
            'nl' => ['prefix' => null, 'domain' => 'site.nl'],
            'fr' => ['prefix' => 'fr', 'domain' => '{shop}.site.be'],
            'nl_BE' => ['prefix' => 'nl', 'domain' => '{shop}.site.be'],
        ]]);
        Route::middleware('web')->domain('other.com')->get('about', [PageController::class, 'index'])->name('other');
        $this->routes();
        $this->breakMiddleware($place);

        $this->assertErrors([
            'http://site.com/about' => '500 en en', 'http://site.nl/over-ons' => '500 nl en', 'http://a.site.be/nl/over-ons' => '500 nl_BE en',
            'http://a.site.be/fr/about' => '500 fr en', 'http://other.com/about' => '500 en en',
        ]);
    }

    #[DataProvider('places')]
    public function test_tenants(string $place): void
    {
        $locales = config('localization.locales');
        $this->app->make(Kernel::class)->pushMiddleware(SetTenant::class);
        $this->routes();
        $this->breakMiddleware($place);

        // This tenant has no English, so `/about` is in its own default language.
        foreach (['http://tenant.test/nl/over-ons' => '500 nl fr', 'http://tenant.test/about' => '500 fr fr', 'http://site.test/about' => '500 en en', 'http://site.test/nl/over-ons' => '500 nl en'] as $url => $expected) {
            config(['localization.locales' => $locales]);
            $this->assertErrors([$url => $expected]);
        }
    }

    /** After SetLocale, the page itself decides. */
    public function test_a_page_can_still_change_the_locale(): void
    {
        Route::localized(fn () => Route::get('about', function () {
            app()->setLocale('fr');
            abort(503);
        })->name('about'));
        $this->routesAreReady();

        $this->assertErrors(['/nl/over-ons' => '503 fr en']);
    }

    /** Otherwise, the developer sees an error about the error page. */
    public function test_a_mistake_in_the_config_still_shows_its_own_error(): void
    {
        foreach ([['en', 'nl'], ['nl' => 'Dutch'], []] as $locales) {
            config(['localization.locales' => $locales]);
            $this->assertErrors(['/nl/nope' => $locales === [] ? '404 en ' : '404 en '.array_key_first($locales)]);
        }
    }

    public function test_another_package_can_wrap_the_exception_handler_first(): void
    {
        $this->handlerExists = true;
        $this->refreshApplication();
        $this->addErrorPage($this->app->make(ExceptionHandler::class));
        $this->routes();
        $this->breakMiddleware('global');

        $this->assertErrors(['/nl/over-ons' => '500 nl en']);
    }
}
