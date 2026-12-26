<?php

namespace Mcamara\Localization\Routing;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;
use Mcamara\Localization\Detection\VisitorLocale;
use Mcamara\Localization\Localization;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Handles every URL without a page. Add it at the end of routes/web.php:
 *
 * Route::fallback(FallbackController::class);
 */
class FallbackController
{
    public function __construct(
        private Localization $localization,
        private RequestedUrl $url,
        private VisitorLocale $visitor,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        if ($request->isMethodSafe() && $redirect = $this->redirect($request)) {
            return $redirect;
        }

        if ($locale = $this->localeOfErrorPage($request)) {
            $this->localization->useLocale($locale);
        }

        throw new NotFoundHttpException;
    }

    private function redirect(Request $request): ?RedirectResponse
    {
        // `/nl/nope` already says which language it is.
        if ($this->url->prefixLocale($request)) {
            return null;
        }

        $hidden = $this->url->hiddenLocale($request);

        return $hidden === null ? $this->toVisitorLocale($request) : $this->withoutPrefix($request, $hidden);
    }

    /**
     * `/en/about` goes to `/about` when English has no prefix.
     */
    private function withoutPrefix(Request $request, string $locale): ?RedirectResponse
    {
        if (! $request->is($locale, "{$locale}/*")) {
            return null;
        }

        $route = $this->url->match($request, substr(ltrim($request->getPathInfo(), '/'), strlen($locale)), $locale);
        $url = $route ? $this->localization->urlOf($route, $locale) : null;

        return $url === null ? null : $this->redirectTo($url, $request, 301);
    }

    /**
     * `/about` goes to `/nl/over-ons` for a Dutch visitor, when every locale has a prefix.
     */
    private function toVisitorLocale(Request $request): ?RedirectResponse
    {
        $default = $this->localization->defaultLocale();
        $locales = $this->visitor->sort($request, array_keys($this->url->locales($request)), $default);
        $routes = $this->matches($request, $locales);

        if ($routes === []) {
            return null;
        }

        if ($this->hasTranslatedSlug($routes[0])) {
            $locales = $this->localesOfPath($routes, $default);
        }

        foreach ($locales as $locale) {
            if ($url = $this->localization->urlOf($routes[0], $locale)) {
                return $this->redirectTo($url, $request, 302)->setVary(['Accept-Language', 'Cookie']);
            }
        }

        return null;
    }

    private function redirectTo(string $url, Request $request, int $status): RedirectResponse
    {
        $query = $request->getQueryString();

        return new RedirectResponse($query === null ? $url : "{$url}?{$query}", $status);
    }

    /**
     * The language of the prefix or domain, or null for the default locale of the app.
     */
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

    /**
     * The routes this path has in any locale. A fixed path like `/about` wins from `/{slug}`.
     *
     * @param  list<string>  $locales
     * @return list<Route>
     */
    private function matches(Request $request, array $locales): array
    {
        $routes = [];

        foreach ($locales as $locale) {
            $routes[] = $this->url->match($request, $request->getPathInfo(), $locale);
        }

        $routes = array_filter($routes);
        usort($routes, fn (Route $a, Route $b) => count($a->parameterNames()) <=> count($b->parameterNames()));

        return $routes;
    }

    /**
     * Only the model knows its slug in the other locales, but never look it up here. This runs before the
     * middleware of the page, so the redirect would tell a guest which private pages exist, and their slugs.
     */
    private function hasTranslatedSlug(Route $route): bool
    {
        foreach ($route->signatureParameters(LocalizedUrlRoutable::class) as $parameter) {
            foreach ([$parameter->getName(), Str::snake($parameter->getName())] as $name) {
                // `{post:id}` asks for a specific column, which is the same in every locale.
                if (in_array($name, $route->parameterNames(), true) && ! $route->bindingFieldFor($name)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The slug in `/posts/my-post` is English if `posts` is the English path. The default locale goes first,
     * because the path can be the same in several locales.
     *
     * @param  non-empty-list<Route>  $routes
     * @return list<string>
     */
    private function localesOfPath(array $routes, ?string $default): array
    {
        $locales = [];

        foreach ($routes as $route) {
            if ($route->getAction('localized') === $routes[0]->getAction('localized')) {
                $locales[] = $route->getAction('locale');
            }
        }

        return in_array($default, $locales, true) ? [$default] : $locales;
    }
}
