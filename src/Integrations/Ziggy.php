<?php

namespace Mcamara\Localization\Integrations;

use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Routing\Router;
use Tighten\Ziggy\Ziggy as BaseZiggy;
use WeakMap;

/**
 * The routes of the current locale, under the names from the route file. Use this one instead of Ziggy's own class
 * to pass the routes to JavaScript yourself. The `@routes` directive and `ziggy:generate` already do.
 */
class Ziggy extends BaseZiggy
{
    /** @var WeakMap<RouteCollectionInterface, array<string, mixed>>|null */
    private static ?WeakMap $described = null;

    public function __construct(mixed ...$arguments)
    {
        self::inCurrentLocale(fn () => parent::__construct(...$arguments));
    }

    /**
     * Reads the routes once per locale, like Ziggy itself. With Laravel Octane, reading them on every page is slow,
     * and PHP never frees the memory for cached routes with a closure. A new app has another route collection.
     *
     * @internal
     */
    public static function inCurrentLocale(Closure $callback): mixed
    {
        self::$described ??= new WeakMap;

        $collection = app('router')->getRoutes();
        $locale = app()->getLocale();
        $described = self::$described[$collection] ?? [];
        $described[$locale] ??= self::describe(self::routes()[0]);
        self::$described[$collection] = $described;

        return self::using($described[$locale], $callback);
    }

    /**
     * Ziggy creates its own objects with the routes in its cache, so give it other ones there.
     *
     * @internal
     */
    public static function using(mixed $described, Closure $callback): mixed
    {
        $original = static::$cache;

        try {
            static::$cache = $described;

            return $callback();
        } finally {
            static::$cache = $original;
        }
    }

    /**
     * The routes of the current locale, and those of the pages that only exist in other locales.
     *
     * @internal
     *
     * @return array{array<string, Route>, array<string, Route>}
     */
    public static function routes(): array
    {
        $locale = app()->getLocale();
        $routes = $elsewhere = [];

        foreach (app('router')->getRoutes() as $route) {
            $name = $route->getAction('localized') ?? $route->getName();

            if ($name === null) {
                continue;
            }

            if (in_array($route->getAction('locale'), [null, $locale], true)) {
                $routes[$name] = $route;
            } else {
                $elsewhere[$name] ??= $route;
            }
        }

        return [$routes, array_diff_key($elsewhere, $routes)];
    }

    /**
     * Ziggy reads all routes of the router. With 15 locales, most of that work would be for nothing.
     *
     * @internal
     *
     * @param  array<string, Route>  $routes
     */
    public static function describe(array $routes): mixed
    {
        $original = static::$cache;

        // Ziggy needs it, and it must not be created with the temporary router.
        app('url');

        $router = app('router');
        $temporary = new Router(app('events'), app());

        foreach ($routes as $name => $route) {
            $route = clone $route;
            $route->action['as'] = $name;
            $temporary->getRoutes()->add($route);
        }

        static::$cache = null;
        app()->instance('router', $temporary);

        try {
            return (new BaseZiggy)->routes;
        } finally {
            static::$cache = $original;
            app()->instance('router', $router);
        }
    }
}
