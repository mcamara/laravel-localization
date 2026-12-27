<?php

namespace Mcamara\Localization\Contracts;

use Illuminate\Http\Request;

/**
 * Finds the language a visitor prefers. Add your own to "detect" in config/localization.php.
 */
interface DetectsLocale
{
    /**
     * One or more languages in order of preference, or null if there is no preference.
     *
     * @return string|list<string>|null
     */
    public function detect(Request $request): string|array|null;
}
