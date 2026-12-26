<?php

use Mcamara\Localization\Detection\BrowserPreference;
use Mcamara\Localization\Detection\CookiePreference;
use Mcamara\Localization\Detection\CookieStore;
use Mcamara\Localization\Detection\SessionPreference;
use Mcamara\Localization\Detection\SessionStore;
use Mcamara\Localization\Detection\UserPreference;

return [

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    |
    | Every locale of your app, in the order of your language switcher.
    |
    | "prefix" is the first part of the URL. Use null to leave it out, for
    | example for the default locale. The default locale itself is Laravel's
    | own "app.locale".
    |
    | "domain" is optional. If one locale has a domain, all of them need one.
    |
    */

    'locales' => [
        'en' => ['name' => 'English', 'native' => 'English', 'regional' => 'en_GB', 'prefix' => 'en'],
        // 'nl' => ['name' => 'Dutch', 'native' => 'Nederlands', 'regional' => 'nl_NL', 'prefix' => 'nl'],
        // 'fr' => ['name' => 'French', 'native' => 'Français', 'regional' => 'fr_FR', 'prefix' => 'fr'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Language of the visitor
    |--------------------------------------------------------------------------
    |
    | Decides where a URL without a language goes, such as "/about". That needs
    | the fallback route in routes/web.php, and a prefix for every locale:
    |
    |     Route::fallback(FallbackController::class);
    |
    | The first one in "detect" that knows an active locale wins. "remember"
    | saves the locale of every localized page the visitor opens, so the last
    | used language wins from the language of the account.
    |
    */

    'detect' => [
        SessionPreference::class,
        CookiePreference::class,
        UserPreference::class,
        BrowserPreference::class,
    ],

    'remember' => [
        SessionStore::class,
        CookieStore::class,
    ],

];
