<?php

namespace Mcamara\Localization\Routing;

use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator as LaravelUrlGenerator;
use Illuminate\Support\Arr;
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;
use Mcamara\Localization\Exceptions\MissingLocalizedRouteKey;
use Mcamara\Localization\Localization;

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

            if (! $value instanceof LocalizedUrlRoutable) {
                continue;
            }

            // `{post:id}` asks for a specific column, so it keeps using that one.
            $column = $name === null ? null : $route->bindingFieldFor($name);

            if ($column && ! $this->isLocalizedColumn($value, $column)) {
                continue;
            }

            $parameters[$key] = $value->getLocalizedRouteKey($locale);

            // Laravel would leave an empty `{post?}` out, and link to the page without a post.
            if (blank($parameters[$key])) {
                throw MissingLocalizedRouteKey::make($route, $value, $locale);
            }
        }

        return $parameters;
    }

    /**
     * Whether `{post:slug}` is the same as `{post}`, because `$post->slug` is the slug in the current locale.
     */
    private function isLocalizedColumn(LocalizedUrlRoutable $model, string $column): bool
    {
        // Without a slug in the current locale, it's empty or the slug of a fallback locale.
        if (! $value = $model->{$column}) {
            return ! $model->getLocalizedRouteKey(app()->getLocale());
        }

        foreach (array_keys(app(Localization::class)->locales()) as $locale) {
            if ($model->getLocalizedRouteKey($locale) === $value) {
                return true;
            }
        }

        return false;
    }
}
