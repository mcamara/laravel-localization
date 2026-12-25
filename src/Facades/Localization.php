<?php

namespace Mcamara\Localization\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array<string, array<string, mixed>> locales()
 * @method static string|null defaultLocale()
 * @method static string|null route(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true)
 * @method static string|null url(string $locale)
 * @method static array<string, string> alternates()
 * @method static void loadRoutesFrom(string $path)
 *
 * @see \Mcamara\Localization\Localization
 */
class Localization extends Facade
{
    /** The default locale belongs to one request, so don't hold on to the object of an earlier one. */
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return \Mcamara\Localization\Localization::class;
    }
}
