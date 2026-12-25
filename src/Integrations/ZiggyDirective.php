<?php

namespace Mcamara\Localization\Integrations;

use Tighten\Ziggy\BladeRouteGenerator;

/**
 * Ziggy's `@routes` directive, with the routes of the current locale.
 *
 * @internal
 */
class ZiggyDirective extends BladeRouteGenerator
{
    public function generate(mixed ...$arguments): string
    {
        [$routes, $elsewhere] = Ziggy::routes();

        $html = Ziggy::using($routes, fn () => parent::generate(...$arguments));

        // `@routes(json: true)` is for pages that don't allow inline scripts.
        if ($arguments['json'] ?? $arguments[2] ?? false) {
            return $html;
        }

        $missing = Ziggy::names($elsewhere, $arguments['group'] ?? $arguments[0] ?? null);

        return $missing === [] ? $html : $html.$this->missing($missing, $arguments['nonce'] ?? $arguments[1] ?? null);
    }

    /**
     * A link to a page that doesn't exist in this locale is `#` instead of an error that takes down the whole page.
     * They go on the JavaScript prototype of the routes: a link finds them, `route().has()` and `current()` don't.
     * The error is logged once per page, because Ziggy looks up a route twice for every link.
     *
     * @param  list<string>  $names
     */
    private function missing(array $names, ?string $nonce): string
    {
        $names = json_encode($names);
        $nonce = $nonce ? ' nonce="'.e($nonce).'"' : '';

        return <<<HTML
        <script type="text/javascript"{$nonce}>(function (names) {
            const missing = Object.create(Object.getPrototypeOf(Ziggy.routes));
            names.forEach((name) => Object.defineProperty(missing, name, { get() {
                if (names.delete(name)) {
                    console.error('Route [' + name + '] does not exist in this locale.');
                }
                const page = window.location.href.split('#')[0];
                const path = page.startsWith(Ziggy.url + '/') ? page.slice(Ziggy.url.length + 1) : '';
                return { uri: path.replace(/[{}]/g, encodeURIComponent) + '#', methods: ['GET'] };
            } }));
            Object.setPrototypeOf(Ziggy.routes, missing);
        })(new Set({$names}));</script>
        HTML;
    }
}
