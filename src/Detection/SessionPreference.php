<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\DetectsLocale;

class SessionPreference implements DetectsLocale
{
    public function detect(Request $request): ?string
    {
        $locale = $request->hasSession() ? $request->session()->get(SessionStore::KEY) : null;

        return is_string($locale) ? $locale : null;
    }
}
