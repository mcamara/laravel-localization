<?php

namespace Mcamara\Localization\Routing;

use Closure;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection as BaseRouteCollection;

/**
 * Finds `about.nl` for the name `about` when the current locale is Dutch. Laravel uses this for `route()`,
 * `Route::has()` and everything else with a route name.
 */
class RouteCollection extends BaseRouteCollection
{
    /**
     * @param  (Closure(string): ?Route)|null  $cached
     */
    public function __construct(private ?Closure $cached = null) {}

    /**
     * @param  iterable<Route>  $routes
     */
    public static function from(iterable $routes): self
    {
        $collection = new self;

        foreach ($routes as $route) {
            // The route of an opened page is called `about`, see registerCurrentRouteName().
            if ($name = $route->getAction('localized')) {
                $route->action['as'] = "{$name}.{$route->getAction('locale')}";
            }

            $collection->add($route);
        }

        return $collection;
    }

    /**
     * Laravel looks in the cached routes first, and then in a normal collection with the routes added later.
     * That second one can't be replaced from the outside.
     */
    public static function addTo(CompiledRouteCollection $routes): void
    {
        (function () {
            // Laravel also announces the same collection again when it makes the URL generator.
            if (! $this->routes instanceof RouteCollection) {
                $this->routes = new RouteCollection(
                    fn (string $name) => isset($this->attributes[$name]) ? $this->getByName($name) : null
                );
            }
        })->call($routes);
    }

    public function getByName($name)
    {
        return parent::getByName($name) ?? $this->inCurrentLocale($name);
    }

    private function inCurrentLocale($name): ?Route
    {
        // Uses app(), because Laravel Octane keeps this object and gives every request its own application.
        $locale = app()->getLocale();
        $route = parent::getByName("{$name}.{$locale}") ?? ($this->cached ? ($this->cached)("{$name}.{$locale}") : null);

        return $route?->getAction('locale') === $locale ? $route : null;
    }
}
