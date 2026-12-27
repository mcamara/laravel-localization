<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\RemembersLocale;

class SessionStore implements RemembersLocale
{
    public const KEY = 'locale';

    public function remember(Request $request, string $locale): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::KEY, $locale);
        }
    }
}
