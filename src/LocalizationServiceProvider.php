<?php

namespace Mcamara\Localization;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Routing\UrlGenerator as UrlGeneratorContract;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use LogicException;
use Mcamara\Localization\Detection\CookieStore;
use Mcamara\Localization\Http\SetLocale;
use Mcamara\Localization\Integrations\WayfinderHelper;
use Mcamara\Localization\Integrations\ZiggyCommand;
use Mcamara\Localization\Integrations\ZiggyDirective;
use Mcamara\Localization\Routing\LocalizedRoutes;
use Mcamara\Localization\Routing\RequestedUrl;
use Mcamara\Localization\Routing\RouteCollection;
use Mcamara\Localization\Routing\UrlGenerator;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Tighten\Ziggy\BladeRouteGenerator;
use Tighten\Ziggy\CommandRouteGenerator;
use Throwable;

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
        $this->registerErrorPages();
        $this->registerMiddlewarePriority();
        $this->registerZiggy();
        $this->registerWayfinder();
    }

    public function boot(): void
    {
        $this->bootPublishing();
        $this->bootBladeComponents();
        $this->bootCookies();
        $this->bootLivewire();
        $this->bootUrlGenerator();
    }

    /**
     * Makes `route('about')` and `Route::has('about')` work with the page in the current locale.
     */
    protected function registerRoutes(): void
    {
        $router = $this->app['router'];
        $router->setRoutes(RouteCollection::from($router->getRoutes()));

        // Laravel makes a new collection when it loads the cached routes, and so does Livewire::test().
        $this->app->rebinding('routes', function ($app, $routes) {
            if ($routes instanceof CompiledRouteCollection) {
                RouteCollection::addTo($routes);
            } elseif (! $routes instanceof RouteCollection) {
                $app['router']->setRoutes(RouteCollection::from($routes));
            }
        });
    }

    /**
     * The same as in Laravel's RoutingServiceProvider, which also adds the session and key to this one. It doesn't
     * announce the routes again. That is an endless loop when another package used the URL generator earlier.
     */
    protected function registerUrlGenerator(): void
    {
        $this->app->singleton('url', function ($app) {
            return new UrlGenerator(
                $app['router']->getRoutes(),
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
     * An error before SetLocale, such as maintenance mode or a session that can't start, is still in the right language.
     */
    protected function registerErrorPages(): void
    {
        $setLocale = function (ExceptionHandler $handler) {
            $handler->renderable(function (Throwable $e, Request $request) {
                if (app(Localization::class)->hasLocale()) {
                    return;
                }

                if ($locale = app(RequestedUrl::class)->errorPageLocale($request)) {
                    app(Localization::class)->useLocale($locale);
                }
            });
        };

        // Not afterResolving(), because the error pages in the app's bootstrap/app.php are added there.
        $this->app->resolving(Handler::class, $setLocale);

        // Collision, which every new Laravel app has, wraps the handler in its own class on the command line.
        if ($this->app->resolved(ExceptionHandler::class) && method_exists($this->app[ExceptionHandler::class], 'renderable')) {
            $setLocale($this->app[ExceptionHandler::class]);
        }
    }

    /**
     * Authentication redirects to a localized login page, and models can have a slug per locale.
     */
    protected function registerMiddlewarePriority(): void
    {
        // Not in boot(). This resets the middleware groups, so middleware that another package added in boot() would be gone.
        $this->callAfterResolving(Kernel::class, function (Kernel $kernel) {
            $kernel->addToMiddlewarePriorityBefore(
                [AuthenticatesRequests::class, Authenticate::class, SubstituteBindings::class], SetLocale::class
            );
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

    protected function bootCookies(): void
    {
        if (in_array(CookieStore::class, $this->app['config']->get('localization.remember', []), true)) {
            EncryptCookies::except(CookieStore::NAME);
        }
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

    /**
     * Another URL generator would silently give links to the wrong locale, so that is an error.
     */
    protected function bootUrlGenerator(): void
    {
        $this->callAfterResolving('url', function (UrlGeneratorContract $url) {
            if (! $url instanceof UrlGenerator) {
                throw new LogicException(sprintf(
                    'The URL generator is replaced with [%s]. Remove it, or let it extend [%s].', $url::class, UrlGenerator::class
                ));
            }

            // Laravel's "Route [login] not defined" is confusing when the route does exist, but not in for example `nl_BE`.
            $url->resolveMissingNamedRoutesUsing(function (string $name) {
                if ($locales = app(Localization::class)->localesOf($name)) {
                    throw new RouteNotFoundException(sprintf(
                        'Route [%s] not defined in the current locale [%s], only in [%s].', $name, app()->getLocale(), implode(', ', $locales)
                    ));
                }
            });
        });
    }
}
