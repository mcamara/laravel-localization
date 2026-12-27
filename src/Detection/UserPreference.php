<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\DetectsLocale;

class UserPreference implements DetectsLocale
{
    public function detect(Request $request): ?string
    {
        $user = $request->user();

        return $user instanceof HasLocalePreference ? $user->preferredLocale() : null;
    }
}
