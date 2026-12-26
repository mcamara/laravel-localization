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
        return Ziggy::inCurrentLocale(fn () => parent::generate(...$arguments));
    }
}
