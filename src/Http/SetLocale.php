<?php

namespace Mcamara\Localization\Http;

use Closure;
use Illuminate\Http\Request;
use Mcamara\Localization\Detection\VisitorLocale;
use Mcamara\Localization\Localization;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sets and remembers the locale of the matched route. Added to every route in Route::localized().
 */
class SetLocale
{
    public function __construct(
        private Localization $localization,
        private VisitorLocale $visitor,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($locale = $request->route()?->getAction('locale')) {
            // The app can narrow down the locales per request, for example per tenant.
            if (! isset($this->localization->locales()[$locale])) {
                throw new NotFoundHttpException;
            }

            $this->localization->useLocale($locale);

            // Livewire runs this again for the page of the component, each time that component updates.
            if ($request->hasHeader('X-Livewire')) {
                $this->localization->usePage($request);

                // Livewire finds this route itself, so it doesn't have the name from the route file yet.
                $request->route()->action['as'] = $request->route()->getAction('localized');
            } else {
                $this->visitor->remember($request, $locale);
            }
        }

        return $next($request);
    }
}
