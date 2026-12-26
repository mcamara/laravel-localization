# Upgrade guide

## From v2 to v3

Version 3 registers one normal Laravel route per locale, instead of only the routes of the current locale. That is a new API without a compatibility layer, so plan some time for it. Your URLs, translation files and translated slugs can stay the same.

**You need Laravel 12 or 13 and PHP 8.2 or newer.**

- [1. Install it](#1-install-it)
- [2. Move your config](#2-move-your-config)
- [3. Change your routes](#3-change-your-routes)
- [4. Check lang/{locale}/routes.php](#4-check-langlocaleroutesphp)
- [5. Replace the methods](#5-replace-the-methods)
- [6. Update your models](#6-update-your-models)
- [7. Update your language switcher](#7-update-your-language-switcher)
- [8. Livewire, Inertia, Ziggy and Fortify](#8-livewire-inertia-ziggy-and-fortify)
- [9. Clean up your tests and deployment](#9-clean-up-your-tests-and-deployment)
- [10. Check the result](#10-check-the-result)
- [What works differently](#what-works-differently)

### 1. Install it

Remove the cached routes of version 2 first, while its command still exists:

```bash
php artisan route:trans:clear
```

```bash
composer require mcamara/laravel-localization:^3.0
```

Composer ends with an error such as `Class "Mcamara\LaravelLocalization\Facades\LaravelLocalization" not found`, because your routes still use version 2. Version 3 is installed anyway. Artisan and your site work again after step 3, so copy the new config file yourself:

```bash
cp vendor/mcamara/laravel-localization/config/localization.php config/localization.php
```

The namespace is now `Mcamara\Localization`, the facade is `Localization` and the config file is `config/localization.php`. The Composer package has the same name as before. If your app already has a class called `Localization`, import the facade under another name.

### 2. Move your config

```php
// v2: config/laravellocalization.php
'supportedLocales' => [
    'en' => ['name' => 'English', 'script' => 'Latn', 'native' => 'English', 'regional' => 'en_GB'],
    'nl' => ['name' => 'Dutch', 'script' => 'Latn', 'native' => 'Nederlands', 'regional' => 'nl_NL'],
],
'hideDefaultLocaleInURL' => true,

// v3: config/localization.php
'locales' => [
    'en' => ['name' => 'English', 'native' => 'English', 'regional' => 'en_GB', 'prefix' => null],
    'nl' => ['name' => 'Dutch', 'native' => 'Nederlands', 'regional' => 'nl_NL', 'prefix' => 'nl'],
],
```

| v2 | v3 |
|---|---|
| `supportedLocales` | `locales`, each with a `prefix` |
| `hideDefaultLocaleInURL` | `'prefix' => null` on the default locale |
| `localesMapping` | `prefix`, for example `'en_GB' => ['prefix' => 'uk']` |
| `localesOrder` | The order of `locales` |
| `useAcceptLanguageHeader` | Keep or remove `BrowserPreference` in `detect` |
| `urlsIgnored` | Put those routes outside `Route::localized()` |
| `httpMethodsIgnored` | Remove it. Only GET and HEAD requests redirect |
| `utf8suffix` | Remove it. See [`setlocale()`](#what-works-differently) |

Then delete `config/laravellocalization.php`.

### 3. Change your routes

```php
// v2
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localeSessionRedirect', 'localizationRedirect', 'localize'],
], function () {
    Route::get(LaravelLocalization::transRoute('routes.about'), AboutController::class)->name('about');
});

// v3
Route::localized(function () {
    Route::get('about', AboutController::class)->name('about');
});

Route::fallback(FallbackController::class);
```

- **Every route in the group needs a name.** A route without one throws an error. Also look in route files that only load locally.
- **Add the fallback route** at the end of `routes/web.php`. `FallbackController` is in `Mcamara\Localization\Routing`. It does the redirects of the old middleware. Without it, `/` is a 404 if every locale has a prefix. See [Redirects and 404 pages](README.md#redirects-and-404-pages).
- **Remove the middleware** `localize`, `localeSessionRedirect`, `localeCookieRedirect` and `localizationRedirect`, also from `bootstrap/app.php` or `app/Http/Kernel.php`.
- **If you used `localeViewPath`,** replace it with a middleware of your own that calls `View::addLocation(resource_path('views/'.app()->getLocale()))`.
- **Remove the `LoadsTranslatedCachedRoutes` trait** and the call to `loadCachedRoutesUsing()`.

### 4. Check lang/{locale}/routes.php

The keys must be the names of your routes, without `routes.`. If yours already are, nothing changes.

```php
// lang/nl/routes.php
return [
    'about' => 'over-ons',            // Route::get('about', ...)->name('about')
    'posts.show' => 'berichten/{post}', // Route::get('posts/{post}', ...)->name('posts.show')
];
```

- **Routes with the same path** each need their own line. If `GET /login` and `POST /login` shared the key `login`, add `login.store` with the same path.
- **The parameters must have the same names** as in the route file. If they don't, you get an error when the routes load.
- **A missing translation** now uses the path from your route file. In version 2, that page got the key as its URL, such as `/nl/routes.about`. If search engines know such a URL, add a redirect.

### 5. Replace the methods

| v2 | v3 |
|---|---|
| `getLocalizedURL('nl')` | `Localization::url('nl')` |
| `getLocalizedURL('nl', $url)`, `localizeUrl($url)` | `route('about')` or `route('about.nl')` |
| `getURLFromRouteNameTranslated('nl', 'routes.about')` | `Localization::route('about', locale: 'nl')` |
| `getSupportedLocales()`, `getLocalesOrder()` | `Localization::locales()` |
| `getSupportedLanguagesKeys()` | `array_keys(Localization::locales())` |
| `checkLocaleInSupportedLocales($locale)` | `array_key_exists($locale, Localization::locales())` |
| `setSupportedLocales()` | Change the config, see [Tenants](README.md#tenants) |
| `getCurrentLocale()` | `app()->getLocale()` |
| `getCurrentLocaleName()`, `...Native()`, `...Regional()`, `...Script()` | `Localization::locales()[app()->getLocale()]['name']` and so on |
| `getCurrentLocaleDirection()` | Add a key such as `dir` to each locale in your config |
| `getDefaultLocale()` | `Localization::defaultLocale()` |
| `getNonLocalizedURL()`, `createUrlFromUri()`, `setBaseUrl()` | Removed. Links come from route names |
| `transRoute()`, `setLocale()` | Removed. See [step 3](#3-change-your-routes) |

- **A page that doesn't exist in a language** is always `null` now. In version 2 it could be `false`, an empty string or the homepage of that language.
- **A forgotten parameter throws an error.** `getURLFromRouteNameTranslated()` gave you a URL with `{order}` in it.
- **An extra parameter ends up in the query string,** as always in Laravel. Version 2 ignored it.

### 6. Update your models

Only for models with a slug per language. The interface moved, and that is all:

```php
// v2
use Mcamara\LaravelLocalization\Interfaces\LocalizedUrlRoutable;

// v3
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;
```

Return `null` from `getLocalizedRouteKey()` if the model has no slug in that language. This also replaces the `routes.translation` event.

### 7. Update your language switcher

```blade
{{-- v2 --}}
@foreach (LaravelLocalization::getSupportedLocales() as $locale => $properties)
    <a href="{{ LaravelLocalization::getLocalizedURL($locale, null, [], true) }}">{{ $properties['native'] }}</a>
@endforeach

{{-- v3 --}}
@foreach (Localization::alternates() as $locale => $url)
    <a href="{{ $url }}">{{ Localization::locales()[$locale]['native'] }}</a>
@endforeach
```

`alternates()` only has the languages in which the page exists. For your own `hreflang` tags, use `<x-localization::hreflang />`.

### 8. Livewire, Inertia, Ziggy and Fortify

- **Livewire:** remove `Livewire::setUpdateRoute()` with `LaravelLocalization::setLocale()`. Components now keep the language of their page by themselves.
- **Livewire and Inertia:** use a normal `<a>` for the language switcher, without `wire:navigate` and not `<Link>`.
- **Ziggy:** `@routes` works as before. If you use `new Ziggy` yourself, import `Mcamara\Localization\Integrations\Ziggy`. Don't use a generated `ziggy.js`, because it has the links of one language.
- **Fortify:** see [Fortify](README.md#fortify). Post your login form to `route('login.store')`.

### 9. Clean up your tests and deployment

- **Tests:** remove `refreshApplicationWithLocale()` and `LaravelLocalization::ENV_ROUTE_KEY`. Every language works in every test: `$this->get('/nl/over-ons')`. Before the first request, `route('about')` gives the link in the default locale. Use `route('about.nl')` for another one.
- **Tests that post to a URL without a locale,** such as `/login`, get a 405 if every locale has a prefix. Use `route('login.store')`. Check your tests for failed logins too: those can keep passing for the wrong reason.
- **Deployment:** replace `route:trans:cache` with `route:cache`, or use `optimize`. Replace `route:trans:clear` with `route:clear`, and `route:trans:list nl` with `route:list --path=nl/`.

### 10. Check the result

Nothing in your app should mention version 2 anymore:

```bash
grep -rniE "laravel-?localization|route:trans|locale(Session|Cookie)Redirect|localizationRedirect|localeViewPath" app bootstrap config lang resources routes tests
```

Compare your URLs with the ones you had:

```bash
php artisan route:list
```

The README also has [a test for typing mistakes](README.md#caching-testing-and-octane) in `lang/{locale}/routes.php`.

### What works differently

- **If the default locale has no prefix, `/` and `/about` are always in that language.** Version 2 redirected them to the saved or browser language of the visitor. The link to the default language in your switcher no longer goes through `/en/about`.
- **`/en/about` goes to `/about` with a 301** instead of a 302.
- **A redirect never looks up a model.** `/invoices/12` goes to `/nl/invoices/12`, also if that invoice doesn't exist.
- **The language is not known yet in `boot()`** of a service provider. Listen to Laravel's `LocaleUpdated` event instead.
- **PHP's `setlocale()` is no longer called.** Carbon and Laravel's `Number` use the locale of the app. If you use functions such as `strftime()`, call it yourself:

  ```php
  Event::listen(LocaleUpdated::class, function (LocaleUpdated $event) {
      setlocale(LC_TIME, (Localization::locales()[$event->locale]['regional'] ?? 'en_GB').'.UTF-8');
  });
  ```
- **Routes outside `Route::localized()`** always use the default locale.

## From v1 to v2
This package now uses [dependency injection](https://laravel.com/docs/container#introduction) to retrieve dependencies from the container.

This modification is a breaking change, especially if you had made extensions to the `__construct` method within the `Mcamara\LaravelLocalization\LaravelLocalization` class.
You may now use depdency injection in your own implementation and forward the dependencies to the parent constructor.
```php
use Mcamara\LaravelLocalization\LaravelLocalization;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

class MyLaravelLocalization extends LaravelLocalization
{
    public function __construct(
        mixed $myCustomVariable,
        Application $app,
        ConfigRepository $configRepository,
        Translator $translator,
        Router $router,
        Request $request,
        UrlGenerator $url
    ) {
        parent::__construct($app, $configRepository, $translator, $router, $request, $url);
    }
}
```

If your previous approach involved overriding the `LaravelLocalization` singleton in the container and generating a new instance of your custom implementation, there's now a more straightforward method for binding. This will automatically inject the correct dependencies for you.
```diff
use Mcamara\LaravelLocalization\LaravelLocalization;

-$this->app->singleton(LaravelLocalization::class, function () {
-    return new MyLaravelLocalization();
-});
+$this->app->singleton(LaravelLocalization::class, MyLaravelLocalization::class);
```

For more information, please see the following PR [#879](https://github.com/mcamara/laravel-localization/pull/879/files)
