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
 * Redirects `/about` to the language of the visitor, when every locale has a prefix.
 *
 * Route::fallback(RedirectController::class);
 */
class RedirectController
{
    public function __construct(
        private Localization $localization,
        private RequestedUrl $url,
        private VisitorLocale $visitor,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        // With a hidden locale, a URL without a prefix always means that locale.
        if (! $request->isMethodSafe() || $this->url->hiddenLocale($request) || $this->url->prefixLocale($request)) {
            throw new NotFoundHttpException;
        }

        $default = $this->localization->defaultLocale();
        $locales = $this->visitor->sort($request, array_keys($this->url->locales($request)), $default);
        $routes = $this->matches($request, $locales);

        if ($routes === []) {
            throw new NotFoundHttpException;
        }

        if ($this->hasTranslatedSlug($routes[0])) {
            $locales = $this->localesOfPath($routes, $default);
        }

        foreach ($locales as $locale) {
            if ($url = $this->localization->urlOf($routes[0], $locale)) {
                $query = $request->getQueryString();

                return (new RedirectResponse($query === null ? $url : "{$url}?{$query}"))
                    ->setVary(['Accept-Language', 'Cookie']);
            }
        }

        throw new NotFoundHttpException;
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
