<?php

namespace Mcamara\Localization\Exceptions;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Mcamara\Localization\Localization;
use Mcamara\Localization\Routing\RequestedUrl;
use Throwable;

/**
 * Handles URLs without a route. There is no route to tell the locale, so it comes from the URL.
 *
 * @internal
 */
class PageNotFound
{
    public function __construct(
        private Localization $localization,
        private RequestedUrl $url,
    ) {}

    public function __invoke(Request $request, Throwable $exception): Throwable
    {
        $route = $request->route();

        if ($route !== null && ! $route->isFallback) {
            return $exception;
        }

        if ($redirect = $this->withoutPrefix($request)) {
            return new HttpResponseException($redirect);
        }

        if ($locale = $this->localeOfErrorPage($request)) {
            $this->localization->useLocale($locale);
        }

        return $exception;
    }

    /**
     * `/en/about` is `/about` when English has no prefix.
     */
    private function withoutPrefix(Request $request): ?RedirectResponse
    {
        $locale = $this->url->hiddenLocale($request);

        if ($locale === null || ! $request->isMethodSafe() || ! $request->is($locale, "{$locale}/*") || $this->url->prefixLocale($request)) {
            return null;
        }

        $path = substr(ltrim($request->getPathInfo(), '/'), strlen($locale));

        if (! $route = $this->url->match($request, $path, $locale)) {
            return null;
        }

        if (! $url = $this->localization->urlOf($route, $locale)) {
            return null;
        }

        $query = $request->getQueryString();

        return new RedirectResponse($query === null ? $url : "{$url}?{$query}", 301);
    }

    private function localeOfErrorPage(Request $request): ?string
    {
        if ($locale = $this->url->prefixLocale($request)) {
            return $locale;
        }

        $locales = $this->url->locales($request);

        // Without domains, `/nope` keeps the locale of the app. A domain says more than that.
        if (array_filter(array_column($locales, 'domain')) === []) {
            return null;
        }

        return $this->url->hiddenLocale($request)
            ?? (isset($locales[$this->localization->defaultLocale()]) ? null : array_key_first($locales));
    }
}
