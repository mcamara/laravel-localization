# Upgrade guide

## From v2 to v3

Version 3 registers one normal Laravel route per locale, instead of only the routes of the current locale. That is a new API without a compatibility layer, so plan some time for it. Your URLs, translation files and translated slugs can stay the same.

**You need Laravel 12 or 13 and PHP 8.2 or newer.**

**The biggest change is when the language is set.** Version 2 did that while Laravel loaded your route files. So your whole app had a language very early, also on pages that have nothing to do with your translated routes. Version 3 does it in a middleware on the routes in `Route::localized()`, just before authentication and route model binding. Everything else uses your `app.locale`:

| Your code runs in | Version 2 | Version 3 |
|---|---|---|
| A page in the group | The language of the URL | The language of the URL |
| A page outside the group, such as an admin panel or an API | The language of the URL or the browser | `app.locale` |
| Global middleware | The language of the URL or the browser | `app.locale` |
| `boot()` of a service provider | Often the language of the URL or the browser | `app.locale` |

This goes wrong without an error, so look for code that relied on it. [Step 3](#3-change-your-routes) shows what to do.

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

Packages that use version 2 themselves must support version 3 first. This lists them:

```bash
composer why mcamara/laravel-localization
```

Remove the cached routes of version 2 first, while its command still exists:

```bash
php artisan route:trans:clear
```

```bash
composer require mcamara/laravel-localization:^3.0
```

Composer ends with an error such as `Class "Mcamara\LaravelLocalization\Facades\LaravelLocalization" not found`, because your routes still use version 2. Version 3 is installed anyway. Artisan and your site work again once nothing in your app uses version 2 anymore, so copy the new config file yourself:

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
'hideDefaultLocaleInURL' => false,

// v3: config/localization.php
'locales' => [
    'en' => ['name' => 'English', 'native' => 'English', 'regional' => 'en_GB', 'prefix' => 'en'],
    'nl' => ['name' => 'Dutch', 'native' => 'Nederlands', 'regional' => 'nl_NL', 'prefix' => 'nl'],
],
```

| v2 | v3 |
|---|---|
| `supportedLocales` | `locales`, each with a `prefix` |
| `'hideDefaultLocaleInURL' => true` | `'prefix' => null` on the default locale |
| `localesMapping` | `prefix`, for example `'en_GB' => ['prefix' => 'uk']` |
| `localesOrder` | The order of `locales`. Version 2 only used it in `getLocalesOrder()` |
| `useAcceptLanguageHeader` | Keep or remove `BrowserPreference` in `detect`. `UserPreference` is new there, so remove it if the language of the account shouldn't count |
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

- **Every route in the group needs a name.** A route without one throws an error. Also look in route files that only load locally. Write out the routes of `Auth::routes()`, because some of them have no name.
- **Put `Route::middleware()` and `Route::prefix()` inside the group,** not in front of `localized()`.
- **Add the fallback route** at the end of `routes/web.php`. `FallbackController` is in `Mcamara\Localization\Routing`. It does the redirects of the old middleware. Without it, `/` is a 404 if every locale has a prefix. See [Redirects and 404 pages](README.md#redirects-and-404-pages).
- **If your app redirects old URLs** when a page is a 404, check them in the fallback route too. Otherwise, a page such as `{page}` in the group sends `/old-page` to `/nl/old-page` first, and the redirect is never found:

  ```php
  Route::fallback(fn (Request $request) => OldUrl::redirect($request) ?? app(FallbackController::class)($request));
  ```
- **Check the routes outside the group.** Version 2 used the language of the browser there, version 3 always the default locale. Move routes that return text or links into the group, such as a JSON search. An admin panel like Filament keeps its own routes, so give it a locale of its own if it followed the browser.
- **Check where those routes send visitors.** From a route outside the group, `route('login')` is the login page in the default language. If guests come from such a route, for example with Passport, redirect them to `/login`. The fallback route then picks their language. The same goes for `redirect()->route('home')` after logging out.
- **Remove the middleware** `localize`, `localeSessionRedirect`, `localeCookieRedirect` and `localizationRedirect`, also from `bootstrap/app.php` or `app/Http/Kernel.php`.
- **If you only used one of the session and cookie middleware,** change `detect` and `remember` in the config too. `localeSessionRedirect` is now `SessionPreference` and `SessionStore`, `localeCookieRedirect` is `CookiePreference` and `CookieStore`.
- **If you used `localeViewPath`,** replace it with a middleware of your own that calls `View::addLocation(resource_path('views/'.app()->getLocale()))`.
- **Remove the `LoadsTranslatedCachedRoutes` trait** and the call to `loadCachedRoutesUsing()`.
- **Search your service providers for queries and translations in `boot()`,** such as `View::share()`. The language is not known there yet, so they silently use the default one. Use a callback instead:

  ```php
  // v2
  View::share('menu', Page::orderByTranslation('title')->get());

  // v3
  View::composer('layouts.app', fn ($view) => $view->with('menu', Page::orderByTranslation('title')->get()));
  ```

  The same goes for the constructor of a controller that extends Laravel's `Controller`. Move that code to the method.

### 4. Check lang/{locale}/routes.php

The keys must be the names of your routes, without `routes.`. If yours already are, nothing changes. A key without a route gives no error, so add [the test for typing mistakes](README.md#caching-testing-and-octane) now.

```php
// lang/nl/routes.php
return [
    'about' => 'over-ons',            // Route::get('about', ...)->name('about')
    'posts.show' => 'berichten/{post}', // Route::get('posts/{post}', ...)->name('posts.show')
];
```

- **Routes with the same path** each need their own line. If `GET /login` and `POST /login` shared the key `login`, add `login.store` with the same path.
- **The parameters must have the same names** as in the route file. If they don't, you get an error when the routes load.
- **A missing translation** now uses the path from your route file. In version 2, that page got the key as its URL, such as `/nl/routes.about`. If search engines know such a URL, add a redirect. If you had an `app.fallback_locale`, the page had the path of that language, so add that path to keep the URL.
- **Only the files are read.** If you had your own translator to load these paths, for example because your other translations are in the database, remove it.

### 5. Replace the methods

| v2 | v3 |
|---|---|
| `getLocalizedURL('nl')` | `Localization::url('nl')` |
| `getLocalizedURL('nl', $url)`, `localizeUrl($url)` | `route('about')` or `route('about.nl')` |
| `getURLFromRouteNameTranslated('nl', 'routes.about')` | `route('about.nl')`, or `Localization::route('about', locale: $locale)` with a variable |
| `getSupportedLocales()`, `getLocalesOrder()` | `Localization::locales()` |
| `getSupportedLanguagesKeys()` | `array_keys(Localization::locales())` |
| `checkLocaleInSupportedLocales($locale)` | `array_key_exists($locale, Localization::locales())` |
| `setSupportedLocales()` | Change the config, see [Multi-tenancy](README.md#multi-tenancy) |
| `getCurrentLocale()` | `app()->getLocale()` |
| `getCurrentLocaleName()`, `...Native()`, `...Regional()`, `...Script()` | `Localization::locales()[app()->getLocale()]['name']` and so on |
| `getCurrentLocaleDirection()` | Add a key such as `dir` to each locale in your config |
| `getDefaultLocale()` | `Localization::defaultLocale()` |
| `getNonLocalizedURL()`, `createUrlFromUri()`, `setBaseUrl()` | Removed. Links come from route names |
| `transRoute()`, `setLocale()` | Removed. See [step 3](#3-change-your-routes) |
| `setLocale('nl')`, for example in a job | `app()->setLocale('nl')` |
| Your own code for a signed link in another language | `URL::signedRoute('invitation.nl', $invitation)` |

- **A link to a page that doesn't exist in that language throws an error.** In version 2 it could be `false`, an empty string or the homepage of that language. Only `Localization::url()` returns `null`, and `Localization::alternates()` leaves the language out.
- **A forgotten or empty parameter throws an error.** `getURLFromRouteNameTranslated()` gave you a URL with `{order}` in it, or left out an empty slug. Look for models without a slug in one of the languages, and see [step 6](#6-update-your-models).
- **A route that doesn't exist throws an error too.** `getURLFromRouteNameTranslated()` linked to the homepage. Look for models and pages with a link to a route that you removed. A package that links to a route the app can leave out checks it first: `Route::has("products.show.{$locale}")`.
- **For links to the current page, use `Localization::alternates()`.** Code that makes them from the name of the current route breaks on pages with a parameter.
- **If your app has its own `url` or `UrlGenerator`,** you probably don't need it anymore. Otherwise, let it extend `Mcamara\Localization\Routing\UrlGenerator`. Any other one throws an error, because translated slugs and `action()` would give the wrong link.
- **If you extended the `LaravelLocalization` class** to change the languages, see [Multi-tenancy](README.md#multi-tenancy). If you added your own methods, move them to a class of your own. `Localization::locales()` gives you everything from the config.
- **An extra parameter ends up in the query string,** as always in Laravel. Version 2 ignored it.

### 6. Update your models

For models with a slug per language, the interface moved:

```php
// v2
use Mcamara\LaravelLocalization\Interfaces\LocalizedUrlRoutable;

// v3
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;
```

Return `null` from `getLocalizedRouteKey()` if the model has no slug in that language. This also replaces the `routes.translation` event. If your controller looks up the model itself, [give it to the route](README.md#translated-slugs) too.

If your models have a slug per language without this interface, for example in the columns `slug_nl` and `slug_fr`, add it. You can then pass the model to `route()`, and your language switcher leaves out the languages without a slug.

**Check your sitemaps, search results and other lists of models.** `route()` throws an error for a model without a slug in that language, so skip those first:

```php
$posts->filter(fn (Post $post) => $post->getLocalizedRouteKey($locale))
```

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
- **Fortify:** see [Fortify](README.md#fortify). Call `Fortify::ignoreRoutes()` in `register()`. In `boot()` it's too late, and `route('login')` is then the login page without a locale. Post your login form to `route('login.store')`.

### 9. Clean up your tests and deployment

- **Tests:** remove `refreshApplicationWithLocale()` and `LaravelLocalization::ENV_ROUTE_KEY`. Every language works in every test: `$this->get('/nl/over-ons')`. Before the first request, `route('about')` gives the link in the default locale. Use `route('about.nl')` for another one, or replace `refreshApplicationWithLocale('nl')` with `app()->setLocale('nl')`.
- **Tests with the language cookie:** use `assertPlainCookie('locale', 'nl')` and `withUnencryptedCookie('locale', 'nl')`.
- **Tests that post to a URL without a locale,** such as `/login`, get a 405 if every locale has a prefix. Use `route('login.store')`. Check your tests for failed logins too: those can keep passing for the wrong reason.
- **Deployment:** replace `route:trans:cache` with `route:cache`, or use `optimize`. Two routes can't have the same name there. Version 2 allowed that. Replace `route:trans:clear` with `route:clear`, and `route:trans:list nl` with `route:list --path=nl/`.

### 10. Check the result

Nothing in your app should mention version 2 anymore:

```bash
grep -rniE "laravel-?localization|route:trans|locale(Session|Cookie)Redirect|localizationRedirect|localeViewPath" --exclude-dir=cache app bootstrap config database lang resources routes tests
```

Compare your URLs with the ones you had:

```bash
php artisan route:list
```

Open a page of every type in every language too, also with a model that has no slug in one of them. Most mistakes in links only show up there, not in your tests.

### What works differently

- **If the default locale has no prefix, `/` and `/about` are always in that language.** Version 2 redirected them to the saved or browser language of the visitor. The link to the default language in your switcher no longer goes through `/en/about`.
- **`/en/about` then goes to `/about` with a 301** instead of a 302.
- **A redirect never looks up a model.** `/invoices/12` goes to `/nl/invoices/12`, also if that invoice doesn't exist.
- **A URL without a locale and without a page** gets a 404 page in the default language. Version 2 used the language of the browser.
- **A POST to a URL without a locale** is a 405 if every locale has a prefix. Version 2 accepted it, so check your JavaScript, apps and other sites that post to yours. A GET on a URL that only accepts POST is now a 404.
- **The `locale` cookie of version 2 is not used,** because it was encrypted. Returning visitors get the language of their browser once.
- **Links in mails and notifications** are in the language of the mail, not of the page that sent it. That language must be in your config: with `nl_BE` as the language of a user and only `nl` in the config, `route()` throws an error.
- **Links with special characters are encoded,** as always in Laravel: `/privé` is `/priv%C3%A9`. Browsers show both the same. If you store or compare paths, use `rawurldecode()` first.
- **The page of an expired form** is in the default language if your app has its own `App\Exceptions\Handler`. Set the locale earlier to fix that:

  ```php
  // bootstrap/app.php, or add SetLocale::class after StartSession in $middlewarePriority of your Kernel
  $middleware->prependToPriorityList(before: ShareErrorsFromSession::class, prepend: SetLocale::class);
  ```
- **PHP's `setlocale()` is no longer called.** Carbon and Laravel's `Number` use the locale of the app. If your prices or dates use functions such as `localeconv()` or `strftime()`, they silently lose their format. Call it yourself then:

  ```php
  // In boot() of a service provider. The last line is for commands and routes outside the group.
  $setLocale = function (string $locale) {
      $regional = (Localization::locales()[$locale]['regional'] ?? 'en_GB').'.UTF-8';
      setlocale(LC_TIME, $regional);
      setlocale(LC_MONETARY, $regional);
  };

  Event::listen(LocaleUpdated::class, fn (LocaleUpdated $event) => $setLocale($event->locale));
  $setLocale(app()->getLocale());
  ```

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
