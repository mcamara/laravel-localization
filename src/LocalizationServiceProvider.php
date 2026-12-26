<?php

namespace Mcamara\Localization;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use Mcamara\Localization\Detection\CookieStore;
use Mcamara\Localization\Exceptions\PageNotFound;
use Mcamara\Localization\Http\SetLocale;
use Mcamara\Localization\Integrations\WayfinderHelper;
use Mcamara\Localization\Integrations\ZiggyCommand;
use Mcamara\Localization\Integrations\ZiggyDirective;
use Mcamara\Localization\Routing\LocalizedRoutes;
use Mcamara\Localization\Routing\RouteCollection;
use Mcamara\Localization\Routing\UrlGenerator;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;
use Tighten\Ziggy\BladeRouteGenerator;
use Tighten\Ziggy\CommandRouteGenerator;

class LocalizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/localization.php', 'localization');

        $this->app->scoped(Localization::class);
        $this->app->singleton(LocalizedRoutes::class);

        $this->registerRoutes();
        $this->registerUrlGenerator();
        $this->registerRouteMacro();
        $this->registerCurrentRouteName();
        $this->registerZiggy();
        $this->registerWayfinder();
    }

    public function boot(): void
    {
        $this->bootPublishing();
        $this->bootBladeComponents();
        $this->bootErrorPages();
        $this->bootCookies();
        $this->bootMiddlewarePriority();
        $this->bootLivewire();
    }

    /**
     * Makes `route('about')` and `Route::has('about')` work with the page in the current locale.
     */
    protected function registerRoutes(): void
    {
        $router = $this->app['router'];
        $routes = new RouteCollection;

        foreach ($router->getRoutes() as $route) {
            $routes->add($route);
        }

        $router->setRoutes($routes);

        // Laravel makes a new collection when it loads the cached routes.
        $this->app->rebinding('routes', function ($app, $routes) {
            if ($routes instanceof CompiledRouteCollection) {
                RouteCollection::addTo($routes);
            }
        });
    }

    /**
     * The same as in Laravel's RoutingServiceProvider, which also adds the session and key to this one.
     */
    protected function registerUrlGenerator(): void
    {
        $this->app->singleton('url', function ($app) {
            $app->instance('routes', $routes = $app['router']->getRoutes());

            return new UrlGenerator(
                $routes,
                $app->rebinding('request', fn ($app, $request) => $app['url']->setRequest($request)),
                $app['config']['app.asset_url'],
            );
        });
    }

    /**
     * Route::localized()
     */
    protected function registerRouteMacro(): void
    {
        Router::macro('localized', function (Closure $routes, ?array $locales = null): void {
            app(LocalizedRoutes::class)->register($routes, $locales);
        });
    }

    /**
     * The current route has the name from the route file, so `Route::is('about')` is true in every locale.
     */
    protected function registerCurrentRouteName(): void
    {
        // Not in boot(), so that other packages listening to this event get that name too.
        $this->app['events']->listen(RouteMatched::class, function (RouteMatched $event) {
            if ($name = $event->route->getAction('localized')) {
                $event->route->action['as'] = $name;
            }
        });
    }

    /**
     * Only used when the app has Ziggy. Without it, nothing asks for these classes.
     */
    protected function registerZiggy(): void
    {
        $this->app->bind(BladeRouteGenerator::class, ZiggyDirective::class);
        $this->app->bind(CommandRouteGenerator::class, ZiggyCommand::class);
    }

    /**
     * Only does something after `wayfinder:generate`.
     */
    protected function registerWayfinder(): void
    {
        $this->app['events']->listen(CommandFinished::class, WayfinderHelper::class);
    }

    protected function bootPublishing(): void
    {
        $this->publishes([
            __DIR__.'/../config/localization.php' => $this->app->configPath('localization.php'),
        ], 'localization-config');
    }

    /**
     * <x-localization::hreflang />
     */
    protected function bootBladeComponents(): void
    {
        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade) {
            $blade->componentNamespace('Mcamara\\Localization\\View', 'localization');
        });
    }

    /**
     * Runs before the error handling of the app, so its own 404 page gets the right locale too.
     */
    protected function bootErrorPages(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            if (method_exists($handler, 'map')) {
                foreach ([NotFoundHttpException::class, MethodNotAllowedHttpException::class] as $exception) {
                    $handler->map($exception, fn (Throwable $e) => app(PageNotFound::class)(app('request'), $e));
                }
            }
        });
    }

    protected function bootCookies(): void
    {
        if (in_array(CookieStore::class, $this->app['config']->get('localization.remember', []), true)) {
            EncryptCookies::except(CookieStore::NAME);
        }
    }

    /**
     * Authentication redirects to a localized login page, and models can have a slug per locale.
     */
    protected function bootMiddlewarePriority(): void
    {
        $this->callAfterResolving(Kernel::class, function (Kernel $kernel) {
            $kernel->addToMiddlewarePriorityBefore(
                [AuthenticatesRequests::class, Authenticate::class, SubstituteBindings::class], SetLocale::class
            );
        });
    }

    /**
     * A Livewire component keeps the locale of its page. Otherwise, `/nl/berichten/mijn-bericht` is a 404 on update.
     */
    protected function bootLivewire(): void
    {
        $this->app->booted(function () {
            if ($this->app->bound('livewire')) {
                $this->app['livewire']->addPersistentMiddleware(SetLocale::class);
            }
        });
    }
}
