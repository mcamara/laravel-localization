<?php

namespace Mcamara\Localization\Contracts;

use Illuminate\Http\Request;

/**
 * Saves the locale of the page a visitor opens. Add your own to "remember" in config/localization.php.
 */
interface RemembersLocale
{
    public function remember(Request $request, string $locale): void;
}
