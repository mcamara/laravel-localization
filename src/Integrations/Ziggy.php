<?php

namespace Mcamara\Localization\Integrations;

use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tighten\Ziggy\Ziggy as BaseZiggy;

/**
 * The routes of the current locale, under the names from the route file. Use this one instead of Ziggy's own class
 * to pass the routes to JavaScript yourself. The `@routes` directive and `ziggy:generate` already do.
 */
class Ziggy extends BaseZiggy
{
    public function __construct(mixed ...$arguments)
    {
        self::using(self::routes()[0], fn () => parent::__construct(...$arguments));
    }

    /**
     * Ziggy creates its own objects with the routes in its cache, so give it other ones there.
     *
     * @internal
     *
     * @param  array<string, Route>  $routes
     */
    public static function using(array $routes, Closure $callback): mixed
    {
        $original = static::$cache;

        try {
            static::$cache = self::describe($routes);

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
     * The names that are left after the filters in config/ziggy.php and the group.
     *
     * @internal
     *
     * @param  array<string, Route>  $routes
     * @return list<string>
     */
    public static function names(array $routes, array|string|null $group = null): array
    {
        return $routes === [] ? [] : self::using(
            $routes, fn () => array_keys((new BaseZiggy($group))->toArray()['routes'])
        );
    }

    /**
     * Ziggy reads all routes of the router. With 15 locales, most of that work would be for nothing.
     *
     * @param  array<string, Route>  $routes
     */
    private static function describe(array $routes): mixed
    {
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
            app()->instance('router', $router);
        }
    }
}
