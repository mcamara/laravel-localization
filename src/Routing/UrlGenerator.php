<?php

namespace Mcamara\Localization\Routing;

use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator as LaravelUrlGenerator;
use Illuminate\Support\Arr;
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;
use Mcamara\Localization\Exceptions\MissingLocalizedRouteKey;

/**
 * Laravel's URL generator with three small overrides. Keep it at these three.
 */
class UrlGenerator extends LaravelUrlGenerator
{
    /**
     * Use the slug of the route's locale when a model is passed.
     */
    public function toRoute($route, $parameters, $absolute)
    {
        if ($locale = $route->getAction('locale')) {
            $parameters = $this->localizeParameters($route, Arr::wrap($parameters), $locale);
        }

        return parent::toRoute($route, $parameters, $absolute);
    }

    /**
     * Link to the current locale, because the routes of all locales share one controller.
     */
    public function action($action, $parameters = [], $absolute = true)
    {
        $route = $this->routes->getByAction($this->formatAction($action));

        if ($name = $route?->getAction('localized')) {
            return $this->route($name, $parameters, $absolute);
        }

        return parent::action($action, $parameters, $absolute);
    }

    /**
     * Always use the collection of the router. When another package replaces it, we put ours back, and Laravel
     * still announces the other one after that.
     */
    public function setRoutes($routes)
    {
        return parent::setRoutes(app('router')->getRoutes());
    }

    private function localizeParameters(Route $route, array $parameters, string $locale): array
    {
        // Laravel gives parameters without a name to the remaining names, in order.
        $names = array_values(array_diff($route->parameterNames(), array_keys($parameters)));

        foreach ($parameters as $key => $value) {
            $name = is_int($key) ? array_shift($names) : $key;

            // `{post:id}` asks for a specific column, so it keeps using that one.
            if (! $value instanceof LocalizedUrlRoutable || ($name !== null && $route->bindingFieldFor($name))) {
                continue;
            }

            $parameters[$key] = $value->getLocalizedRouteKey($locale)
                ?? throw MissingLocalizedRouteKey::make($route, $value, $locale);
        }

        return $parameters;
    }
}
