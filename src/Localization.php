<?php

namespace Mcamara\Localization;

use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;
use Mcamara\Localization\Exceptions\MissingLocalizedRouteKey;
use Mcamara\Localization\Routing\LocalizedRoutes;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * Always uses app() instead of keeping the application. Laravel Octane gives every request its own copy, and this
 * object can already exist before the first request. Changing the locale would then change it for all later requests.
 */
class Localization
{
    private const PAGE = 'localization.page';

    private ?string $defaultLocale = null;

    private ?string $currentLocale = null;

    /**
     * The active locales with their settings, in the order of the config.
     *
     * @return array<string, array<string, mixed>>
     */
    public function locales(): array
    {
        return config('localization.locales', []);
    }

    /**
     * Laravel's "app.locale", or the first active locale if that one isn't active.
     */
    public function defaultLocale(): ?string
    {
        $default = $this->defaultLocale ?? config('app.locale');
        $locales = $this->locales();

        return isset($locales[$default]) ? $default : array_key_first($locales);
    }

    /**
     * The URL of a localized route, or null if the page doesn't exist in that locale. An unknown route or locale throws.
     */
    public function route(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true): ?string
    {
        $locale ??= app()->getLocale();

        if (! isset($this->locales()[$locale])) {
            throw new RouteNotFoundException(sprintf(
                'Cannot link to route [%s]: the locale [%s] is not active, only [%s].', $name, $locale, implode(', ', array_keys($this->locales()))
            ));
        }

        if ($route = $this->findRoute($name, $locale)) {
            return $this->link($route, $parameters, $absolute);
        }

        if (! $this->isLocalizedName($name)) {
            throw new RouteNotFoundException("Route [{$name}] not defined in Route::localized().");
        }

        return null;
    }

    /**
     * The URL of the current page in another locale, or null if it doesn't exist there.
     */
    public function url(string $locale): ?string
    {
        $request = app('request')->attributes->get(self::PAGE) ?? app('request');
        $current = $request->route();

        if (! $current instanceof Route || ! $this->isLocalizedPage($current)) {
            return null;
        }

        if (! $url = $this->urlOf($current, $locale)) {
            return null;
        }

        // Read from the original query string, because middleware can turn empty values into null.
        parse_str((string) $request->getQueryString(), $query);

        if (isset($query['signature'])) {
            // Older versions of Laravel 12 and 13 can't handle a list, such as `?signature[]=1`.
            foreach (is_string($request->query('signature')) ? [true, false] : [] as $absolute) {
                if (app('url')->hasValidSignature($request, $absolute)) {
                    return $this->sign($current->getAction('localized'), $locale, $this->parametersOf($current), $query, $absolute);
                }
            }

            // Never sign a page that wasn't signed correctly itself.
            $query = Arr::except($query, ['signature', 'expires']);
        }

        return $query === [] ? $url : $url.'?'.Arr::query($query);
    }

    /**
     * For packages with their own translated paths, in "{locale}/routes.php" in this directory. The app's file wins.
     */
    public function loadRoutesFrom(string $path): void
    {
        if (! is_dir($path)) {
            throw new InvalidArgumentException("The directory [{$path}] with translated paths does not exist.");
        }

        // Also works in a package that Laravel registers before this one.
        app()->afterResolving(LocalizedRoutes::class, fn (LocalizedRoutes $routes) => $routes->loadTranslationsFrom($path));

        if (app()->resolved(LocalizedRoutes::class)) {
            app(LocalizedRoutes::class)->loadTranslationsFrom($path);
        }
    }

    /**
     * The URL of a localized route in another locale, with the same parameters.
     *
     * @internal
     */
    public function urlOf(Route $route, string $locale): ?string
    {
        if (! $target = $this->findRoute($route->getAction('localized'), $locale)) {
            return null;
        }

        try {
            return $this->link($target, $this->parametersOf($route));
        } catch (UrlGenerationException) {
            // The visitor opened `/search/{term}`. Laravel sees braces in a value as a forgotten parameter.
            return null;
        }
    }

    /**
     * The URL of the current page in every locale in which it exists.
     *
     * @return array<string, string>
     */
    public function alternates(): array
    {
        $urls = [];

        foreach (array_keys($this->locales()) as $locale) {
            $urls[$locale] = $this->url($locale);
        }

        return array_filter($urls);
    }

    /**
     * Use the locale for the current request, and remember the default locale.
     *
     * @internal
     */
    public function useLocale(string $locale): void
    {
        $configured = config('app.locale');

        // Laravel's setLocale() overwrites "app.locale". Any other value than the one we set
        // ourselves comes from the app, for example from its tenant middleware.
        if ($configured !== $this->currentLocale) {
            $this->defaultLocale = $configured;
        }

        app()->setLocale($this->currentLocale = $locale);
    }

    /**
     * Whether the current request already has the locale of its page.
     *
     * @internal
     */
    public function hasLocale(): bool
    {
        return $this->currentLocale !== null;
    }

    /**
     * The page that the visitor is on, when the current request is for something on that page.
     *
     * @internal
     */
    public function usePage(Request $page): void
    {
        app('request')->attributes->set(self::PAGE, $page);
    }

    /**
     * The active locales in which a route exists.
     *
     * @internal
     */
    public function localesOf(string $name): array
    {
        return array_values(array_filter(array_keys($this->locales()), fn (string $locale) => $this->findRoute($name, $locale)));
    }

    private function findRoute(string $name, string $locale): ?Route
    {
        if (! isset($this->locales()[$locale])) {
            return null;
        }

        $route = app('router')->getRoutes()->getByName("{$name}.{$locale}");

        return $route?->getAction('locale') === $locale ? $route : null;
    }

    private function link(Route $route, mixed $parameters, bool $absolute = true): ?string
    {
        try {
            return app('url')->toRoute($route, $parameters, $absolute);
        } catch (MissingLocalizedRouteKey) {
            return null;
        }
    }

    /**
     * Also in locales that are not active, for example because the tenant doesn't use them.
     */
    private function isLocalizedName(string $name): bool
    {
        foreach (app('router')->getRoutes() as $route) {
            if ($route->getAction('localized') === $name) {
                return true;
            }
        }

        return false;
    }

    private function isLocalizedPage(Route $route): bool
    {
        return $route->getAction('locale') !== null
            && in_array('GET', $route->methods(), true)
            && ! $route->isFallback;
    }

    /**
     * Only the parameters in the URL. Laravel also adds defaults, such as the view of Route::view().
     */
    private function parametersOf(Route $route): array
    {
        $parameters = [];

        foreach (Arr::only($route->parametersWithoutNulls(), $route->parameterNames()) as $name => $value) {
            // An optional parameter with its default value doesn't need to be in the URL.
            if (str_contains($route->uri(), "{{$name}?}") && $value === ($route->defaults[$name] ?? null)) {
                continue;
            }

            // Everything except a model with translated slugs looks the same in every locale.
            $parameters[$name] = $value instanceof LocalizedUrlRoutable ? $value : $route->originalParameter($name, $value);
        }

        return $parameters;
    }

    private function sign(string $name, string $locale, array $parameters, array $query, bool $absolute): string
    {
        $signed = app('url')->signedRoute(
            "{$name}.{$locale}",
            $parameters + Arr::except($query, ['signature', 'expires']),
            isset($query['expires']) ? Carbon::createFromTimestamp($query['expires']) : null,
            $absolute,
        );

        if ($absolute) {
            return $signed;
        }

        // `signed:relative` leaves the domain out of the signature, but the link still needs it.
        $root = Str::chopEnd($this->route($name, $parameters, $locale), $this->route($name, $parameters, $locale, false));

        return $root.$signed;
    }
}
