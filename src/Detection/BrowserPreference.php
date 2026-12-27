<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\DetectsLocale;

class BrowserPreference implements DetectsLocale
{
    public function detect(Request $request): array
    {
        return $request->getLanguages();
    }
}
