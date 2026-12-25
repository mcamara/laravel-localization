<?php

namespace Mcamara\Localization\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** tenant.test has Dutch and French, with French as default. Every other host has all locales. */
class SetTenant
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->getHost() === 'tenant.test') {
            config(['localization.locales' => Arr::only(config('localization.locales'), ['nl', 'fr'])]);
            app()->setLocale('fr');
        }

        return $next($request);
    }
}
