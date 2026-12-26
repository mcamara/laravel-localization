<?php

namespace Mcamara\Localization\Routing;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use Mcamara\Localization\Localization;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Reads the locale from a URL when there is no localized route that says it.
 *
 * @internal
 */
class RequestedUrl
{
    public function __construct(
        private Localization $localization,
        private Router $router,
    ) {}

    /**
     * The active locales on the domain of the request.
     *
     * @return array<string, array<string, mixed>>
     */
    public function locales(Request $request): array
    {
        return array_filter($this->localization->locales(), function ($settings) use ($request) {
            if (! $domain = $settings['domain'] ?? null) {
                return true;
            }

            // A domain can have parameters, such as `{shop}.example.com`.
            $pattern = preg_replace('/\\\\\{\w+\\\\\}/', '[^.]+', preg_quote(preg_replace('#^https?://#', '', $domain), '#'));

            return preg_match("#^{$pattern}$#i", $request->getHost()) === 1;
        });
    }

    /**
     * The locale without a prefix on the domain of the request.
     */
    public function hiddenLocale(Request $request): ?string
    {
        foreach ($this->locales($request) as $locale => $settings) {
            if (($settings['prefix'] ?? null) === null) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * The locale whose prefix is in the URL.
     */
    public function prefixLocale(Request $request): ?string
    {
        foreach ($this->locales($request) as $locale => $settings) {
            if (($prefix = $settings['prefix'] ?? null) !== null && $request->is($prefix, "{$prefix}/*")) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * The locale for the error page of this request, or null for the default locale of the app.
     */
    public function errorPageLocale(Request $request): ?string
    {
        $route = $request->route();

        if ($route && ! $route->isFallback) {
            $locale = $route->getAction('locale');

            // The package does nothing for routes outside Route::localized().
            if ($locale === null || isset($this->localization->locales()[$locale])) {
                return $locale;
            }
        }

        if ($locale = $this->prefixLocale($request)) {
            return $locale;
        }

        $locales = $this->locales($request);
        $default = $this->localization->defaultLocale();

        // An error page with links can't use an "app.locale" without pages.
        $keep = isset($this->localization->locales()[app()->getLocale()]) ? null : $default;

        // Without domains, `/nope` keeps the locale of the app. A domain says more than that.
        if (array_filter(array_column($locales, 'domain')) === []) {
            return $keep;
        }

        return $this->hiddenLocale($request) ?? (isset($locales[$default]) ? $keep : array_key_first($locales));
    }

    /**
     * The localized route for a path on the domain of the request.
     */
    public function match(Request $request, string $path, string $locale): ?Route
    {
        $prefix = $this->localization->locales()[$locale]['prefix'] ?? null;
        $url = $request->getSchemeAndHttpHost().rtrim(Str::start((string) $prefix, '/'), '/').Str::start($path, '/');

        try {
            $route = $this->router->getRoutes()->match(Request::create($url));
        } catch (HttpExceptionInterface) {
            return null;
        }

        return $route->getAction('locale') === $locale && ! $route->isFallback ? $route : null;
    }
}
