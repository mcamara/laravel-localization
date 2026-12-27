<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\DetectsLocale;

class CookiePreference implements DetectsLocale
{
    public function detect(Request $request): ?string
    {
        $locale = $request->cookie(CookieStore::NAME);

        return is_string($locale) ? $locale : null;
    }
}
