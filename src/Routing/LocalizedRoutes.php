<?php

namespace Mcamara\Localization\Routing;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use LogicException;
use Mcamara\Localization\Http\SetLocale;
use Mcamara\Localization\Localization;

/**
 * Runs a group of routes once and copies every route per locale.
 */
class LocalizedRoutes
{
    /** @var list<string> */
    private array $paths = [];

    /** @var array<string, array<string, mixed>> */
    private array $translations = [];

    private bool $collecting = false;

    public function __construct(
        private Application $app,
        private Router $router,
    ) {}

    /**
     * @param  list<string>|null  $locales
     */
    public function register(Closure $routes, ?array $locales = null): void
    {
        if ($this->collecting) {
            throw new LogicException('Route::localized() cannot be used inside another Route::localized().');
        }

        $config = $this->app->make(Localization::class)->locales();
        $this->validate($config);

        $locales ??= array_keys($config);

        if ($unknown = array_diff($locales, array_keys($config))) {
            throw new InvalidArgumentException(sprintf(
                'Route::localized() uses locales that are not in config/localization.php: %s.', implode(', ', $unknown)
            ));
        }

        $originals = $this->collect($routes);

        foreach ($locales as $locale) {
            foreach ($originals as $original) {
                $this->router->getRoutes()->add($this->copy($original, $locale, $config));
            }
        }
    }

    /**
     * Also look for translated paths in the lang directory of a package.
     */
    public function loadTranslationsFrom(string $path): void
    {
        $this->paths[] = $path;
    }

    /**
     * @return Route[]
     */
    private function collect(Closure $routes): array
    {
        $existing = $this->router->getRoutes();

        if (! $existing instanceof RouteCollection) {
            throw new LogicException('Route::localized() cannot add routes when the routes are cached.');
        }

        $this->collecting = true;
        $this->router->setRoutes(new RouteCollection);

        try {
            $this->router->group([], $routes);

            return $this->router->getRoutes()->getRoutes();
        } finally {
            $this->router->setRoutes($existing);
            $this->collecting = false;
        }
    }

    private function copy(Route $original, string $locale, array $config): Route
    {
        $name = $original->getName();

        // A route without its own name in a `name('admin.')` group is called `admin.`.
        if ($name === null || str_ends_with($name, '.')) {
            throw new LogicException("The route [{$original->uri()}] in Route::localized() needs a name.");
        }

        $prefix = $config[$locale]['prefix'] ?? null;
        $domain = $config[$locale]['domain'] ?? null;

        // Using the domain of the locale would put a route for `admin.example.com` on the public website.
        if ($domain !== null && $original->getDomain() !== null) {
            throw new LogicException(
                "The route [{$name}] in Route::localized() has the domain [{$original->getDomain()}], but the locales in config/localization.php have their own domains. Move the route outside Route::localized()."
            );
        }

        $route = clone $original;

        // Laravel rebuilds a cached route from its group prefix, which doesn't fit a translated path.
        $route->setAction([
            ...Arr::except($original->getAction(), 'prefix'),
            'as' => "{$name}.{$locale}",
            'locale' => $locale,
            'localized' => $name,
        ]);

        $path = $this->path($original, $locale);
        $route->setUri(trim($prefix.'/'.trim($path, '/'), '/') ?: '/');

        // `{post:slug}` in the route file also counts for a translation that says `{post}`.
        $route->setBindingFields($route->bindingFields() + $original->bindingFields());

        if ($domain !== null) {
            $route->domain($domain);
        }

        if ($prefix === null) {
            $this->excludePrefixes($route, $locale, $domain, $config);
        }

        return $route->middleware(SetLocale::class);
    }

    /**
     * Without a prefix, `/{category}/{page}` would also match `/nl/about`, and `/en/about` which redirects to `/about`.
     */
    private function excludePrefixes(Route $route, string $locale, ?string $domain, array $config): void
    {
        $prefixes = [$locale, ...array_filter(array_column(
            array_filter($config, fn (array $settings) => ($settings['domain'] ?? null) === $domain),
            'prefix',
        ))];

        if (! preg_match('/^\{(\w+)\??\}/', $route->uri(), $match)) {
            return;
        }

        // Symfony removes anchors at the start and end only, and ours comes first.
        $pattern = preg_replace('/^(?:\^|\\\\A)|(?:(?<!\\\\)\$|\\\\z)$/', '', $route->wheres[$match[1]] ?? '[^/]+');
        $prefixes = implode('|', array_map(preg_quote(...), $prefixes));

        $route->where($match[1], "(?!(?:{$prefixes})(?:/|$))(?:{$pattern})");
    }

    /**
     * The path in the app's own file, or else in the package that was added last, or else in the route file.
     */
    private function path(Route $original, string $locale): string
    {
        foreach ([$this->app->langPath(), ...array_reverse($this->paths)] as $directory) {
            $file = "{$directory}/{$locale}/routes.php";
            $path = Arr::get($this->translationsIn($file), $original->getName());

            if (! is_string($path)) {
                continue;
            }

            // With another name, the controller would get an empty model instead of an error.
            if ($this->parameters($path) !== $this->parameters($original->uri())) {
                throw new LogicException(
                    "The path [{$path}] for the route [{$original->getName()}] in {$file} needs the same parameters as [{$original->uri()}]."
                );
            }

            return $path;
        }

        return $original->uri();
    }

    /**
     * The names in the path, sorted because a translation can use another order.
     *
     * @return list<string>
     */
    private function parameters(string $path): array
    {
        // A new route, because a route remembers its names and would pass them on to its copies.
        $names = (new Route('GET', $path, null))->parameterNames();
        sort($names);

        return $names;
    }

    /**
     * Read directly, so that apps with translations in a database are not affected.
     */
    private function translationsIn(string $file): array
    {
        return $this->translations[$file] ??= is_file($file) ? require $file : [];
    }

    private function validate(array $config): void
    {
        $domains = array_filter(array_column($config, 'domain'));

        if ($domains !== [] && count($domains) !== count($config)) {
            throw new LogicException('If one locale in config/localization.php has a domain, all of them need one.');
        }

        $used = [];

        foreach ($config as $locale => $settings) {
            $key = ($settings['domain'] ?? '').'/'.($settings['prefix'] ?? '');

            if (isset($used[$key])) {
                throw new LogicException("The locales [{$used[$key]}] and [{$locale}] in config/localization.php have the same URL.");
            }

            $used[$key] = $locale;
        }
    }
}
