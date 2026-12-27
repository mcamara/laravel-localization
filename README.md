# Laravel Localization

[![Latest Version on Packagist](https://img.shields.io/packagist/v/mcamara/laravel-localization.svg?style=flat-square)](https://packagist.org/packages/mcamara/laravel-localization)
[![Total Downloads](https://img.shields.io/packagist/dt/mcamara/laravel-localization.svg?style=flat-square)](https://packagist.org/packages/mcamara/laravel-localization)
![GitHub Actions](https://github.com/mcamara/laravel-localization/actions/workflows/run-tests.yml/badge.svg)

Easy localization for Laravel. Write your routes once, and every page gets its own URL in each of your languages.

The package offers the following:

- **Smart routing:** define your routes only once, no matter how many languages you use
- **Translated URLs:** `/en/about` in English, `/nl/over-ons` in Dutch, with [translated slugs](#translated-slugs) for your models too
- **Language detection:** from the session, a cookie, the user's account or the browser
- **Smart redirects:** `/about` sends visitors to the page in their own language
- **Language switcher and hreflang:** links to the current page in every language
- **Your choice of URLs:** a prefix or a [domain](#domains) per language, with the option to [hide the default language](#hiding-the-default-language)
- **JavaScript support:** works with [Ziggy](#ziggy), [Wayfinder](#wayfinder) and [Inertia](#inertia)
- **Just Laravel routes:** `route()`, `route:cache`, signed URLs, model binding and tests work as you're used to

> This is the documentation of version 3. Coming from version 2? Read the [upgrade guide](UPGRADING.md).

## How it looks

```php
Route::localized(function () {
    Route::get('about', AboutController::class)->name('about');
});
```

| Name | URL |
|---|---|
| `about.en` | `/en/about` |
| `about.nl` | `/nl/over-ons` |

`route('about')` gives you the URL in the current language.

## Table of contents

- [Installation](#installation)
- [Configuration](#configuration)
- [Routes](#routes)
- [Translated paths](#translated-paths)
- [Links](#links)
- [Language switcher and hreflang](#language-switcher-and-hreflang)
- [Translated slugs](#translated-slugs)
- [Redirects and 404 pages](#redirects-and-404-pages)
- [The language of the visitor](#the-language-of-the-visitor)
- [Livewire](#livewire)
- [JavaScript](#javascript): [Ziggy](#ziggy), [Wayfinder](#wayfinder) and [Inertia](#inertia)
- [Fortify](#fortify)
- [Multi-tenancy](#multi-tenancy)
- [Packages with their own routes](#packages-with-their-own-routes)
- [Caching, testing and Octane](#caching-testing-and-octane)
- [Changing what the package sets up](#changing-what-the-package-sets-up)

## Installation

| Laravel | PHP | Version |
|---|---|---|
| 12 and 13 | 8.2 and up | 3.x |
| 10 to 13 | 8.2 and up | 2.x |
| 6 to 10 | 7 and up | 1.8.x |

```bash
composer require mcamara/laravel-localization
```

```bash
php artisan vendor:publish --tag=localization-config
```

Then:

1. Add your languages to `config/localization.php`. See [Configuration](#configuration).
2. Put your routes inside `Route::localized()`. See [Routes](#routes).
3. Add the fallback route at the end of `routes/web.php`. See [Redirects and 404 pages](#redirects-and-404-pages).
4. Translate the paths in `lang/{locale}/routes.php`. See [Translated paths](#translated-paths).

## Configuration

```php
// config/localization.php

'locales' => [
    'en' => ['name' => 'English', 'native' => 'English', 'regional' => 'en_GB', 'prefix' => 'en'],
    'nl' => ['name' => 'Dutch', 'native' => 'Nederlands', 'regional' => 'nl_NL', 'prefix' => 'nl'],
    'fr' => ['name' => 'French', 'native' => 'Français', 'regional' => 'fr_FR', 'prefix' => 'fr'],
],
```

- **`prefix`** is the first part of the URL. It doesn't have to match the locale: `'en_GB' => ['prefix' => 'uk']` works.
- **The order** is the order of your language switcher.
- **The default locale** is Laravel's own `app.locale`, so there is no separate setting. If that one isn't in the list, the first locale is the default.
- **Other keys** are up to you. The package only uses `prefix` and `domain`. You get all of them back from `Localization::locales()`.

During a request, `config('app.locale')` is the current locale. Use `Localization::defaultLocale()` if you need the default one.

### Domains

Every locale can have its own domain, its own prefix, or both. The names are left out here:

```php
'locales' => [
    'en'    => ['domain' => 'example.com', 'prefix' => null], // example.com/about
    'nl_BE' => ['domain' => 'example.be', 'prefix' => 'nl'],  // example.be/nl/over-ons
    'fr_BE' => ['domain' => 'example.be', 'prefix' => 'fr'],  // example.be/fr/a-propos
],
```

- If one locale has a domain, all of them need one.
- A domain with one language doesn't need a prefix, so use `null` there.
- A locale has one domain and one prefix. For Dutch on both `example.nl` and `example.be/nl`, add two locales, such as `nl` and `nl_BE`.
- `Route::domain('admin.example.com')` works inside `Route::localized()`, but only if your locales don't have domains.

### Hiding the default language

To get `/about` instead of `/en/about`, set the prefix of your default locale to `null`:

```php
'en' => ['name' => 'English', 'native' => 'English', 'regional' => 'en_GB', 'prefix' => null],
```

- **`/` and `/about` are then English for everyone.** They never redirect, so the [language of the visitor](#the-language-of-the-visitor) isn't used.
- **`/en/about` goes to `/about`** with a 301, if you have the [fallback route](#redirects-and-404-pages).

## Routes

Put normal Laravel routes inside `Route::localized()`. Groups, middleware and resource routes work as usual:

```php
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Routing\FallbackController;

Route::localized(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('about', AboutController::class)->name('about');

    Route::middleware('auth')->group(function () {
        Route::resource('posts', PostController::class);
    });
});

// Routes outside the group have one URL and always use the default locale.
Route::post('webhook', WebhookController::class);

Route::fallback(FallbackController::class);
```

**Every route in the group needs a name,** because translations are looked up by name. A route without one throws an error.

**The URL decides the language.** `/nl/over-ons` is Dutch for everyone, whatever language they prefer. The locale is already set when authentication and route model binding run.

### Pages in some languages only

```php
Route::localized(function () {
    Route::get('promo', PromoController::class)->name('promo');
}, locales: ['en', 'nl']);
```

`/fr/promo` is a 404, and the language switcher and `hreflang` tags leave French out.

### The name of the current route

It's the name from your route file, in every language:

```php
// On /en/posts/my-post and on /nl/berichten/mijn-bericht
Route::currentRouteName();  // posts.show
Route::is('posts.*');       // true
app()->getLocale();         // en or nl
```

## Translated paths

Add them to `lang/{locale}/routes.php`, with the name of the route as the key:

```php
// lang/nl/routes.php

return [
    'about' => 'over-ons',
    'posts.index' => 'berichten',
    'posts.show' => 'berichten/{post}',
];
```

- **Write the full path,** including any `Route::prefix()` around the route, but without the prefix of the locale.
- **Keep the names of the parameters.** `{post}` stays `{post}`, and they stay in the same order. Otherwise, you get an error when the routes load.
- **A route without a translation** uses the path from your route file.
- **Every route has its own line.** `login` and `login.store` have the same path in the route file, so translate both.

Routes in a group, or from `Route::resource()`, need a line for every route too:

```php
// Route::prefix('shop')->group(...)
'shop.index' => 'winkel',
'shop.cart' => 'winkel/winkelmandje',

// Route::resource('photos', PhotoController::class)
'photos.index' => 'fotos',
'photos.show' => 'fotos/{photo}',
```

Laravel's own command shows the result:

```bash
php artisan route:list --path=nl/
```

## Links

| You want a link to | Use |
|---|---|
| A page in the current language | `route('about')` |
| A page in another language | `route('about.nl')` |
| The same, with the language in a variable | `Localization::route('about', locale: $locale)` |
| The current page in another language | `Localization::url('nl')` |
| The current page in every language | `Localization::alternates()` |

The facade is `Mcamara\Localization\Facades\Localization`. In Blade, `Localization` works without an import.

**A link to a page that doesn't exist in that language throws an error,** just like a typing mistake in the name of a route. If a page is in [some languages only](#pages-in-some-languages-only), check it first:

```blade
@if (Route::has('promo'))
    <a href="{{ route('promo') }}">Promo</a>
@endif
```

**The current page may not exist in every language.** `Localization::alternates()` leaves those languages out, so use that for a language switcher. `Localization::url('nl')` returns `null`, so you can choose a fallback: `Localization::url('nl') ?? route('home.nl')`.

**Post forms to a localized URL,** such as `route('posts.store')`. Redirects and validation messages are then in the right language.

### Signed URLs

They work the same way as other links:

```php
URL::signedRoute('invoice', $invoice);    // in the current language
URL::signedRoute('invoice.nl', $invoice); // in Dutch
```

On a signed page, the links to the other languages are signed too, with the same expiry time. So the language switcher keeps working.

**Do you ignore parameters** with `validateSignatures(except: ['utm_source'])`? A visitor who opens a signed page with `?utm_source=...` then gets a 403 after switching language, because the package only signs links if the full URL has a valid signature.

## Language switcher and hreflang

```blade
@foreach (Localization::alternates() as $locale => $url)
    <a href="{{ $url }}" hreflang="{{ str_replace('_', '-', $locale) }}">
        {{ Localization::locales()[$locale]['native'] }}
    </a>
@endforeach
```

Only the languages in which the page exists are in the list. The query string stays, so `?page=2` is still there after switching. The list is empty on pages outside `Route::localized()`, on the 404 page of an unknown URL, and on a page that is the direct answer to a POST request.

To always show every language, link to the homepage if the page doesn't exist in that language:

```blade
@foreach (Localization::locales() as $locale => $settings)
    <a href="{{ Localization::url($locale) ?? Localization::route('home', locale: $locale) }}" hreflang="{{ str_replace('_', '-', $locale) }}">
        {{ $settings['native'] }}
    </a>
@endforeach
```

For search engines, add this to your `<head>`:

```blade
<x-localization::hreflang />
```

It adds a tag for every language of the page, and `x-default` for the default locale. A page in one language gets no tags.

## Translated slugs

For models with a slug per language, implement `LocalizedUrlRoutable`. In this example, `slugs` is a JSON column such as `{"en": "my-post", "nl": "mijn-bericht"}`:

```php
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;

class Post extends Model implements LocalizedUrlRoutable
{
    protected $casts = ['slugs' => 'array'];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    // $post->slug is the slug in the current language.
    public function getSlugAttribute(): ?string
    {
        return $this->getLocalizedRouteKey(app()->getLocale());
    }

    // The slug in any language, for links.
    public function getLocalizedRouteKey(string $locale): ?string
    {
        return $this->slugs[$locale] ?? null;
    }

    // Finds the post for a URL.
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $field ??= $this->getRouteKeyName();
        $column = $field === 'slug' ? 'slugs->'.app()->getLocale() : $field;

        return parent::resolveRouteBindingQuery($query, $value, $column);
    }
}
```

Pass the model to a link, and it uses the slug of that language:

```php
route('posts.show.nl', $post); // /nl/berichten/mijn-bericht
```

- **Return `null` if there is no slug in a language.** The language switcher then leaves that language out, and a link to it throws an error. A fallback to another language would link to a page that may not exist.
- **`{post}` and `{post:slug}` both work,** as always in Laravel. If you leave out `getRouteKeyName()`, the route key is the id, so write `{post:slug}` in your routes.
- **Use `Post $post` in your controller.** If you look up the post yourself with a `string $slug`, the language switcher doesn't know the other slugs. Tell it which post it is: `$request->route()->setParameter('slug', $post);`
- **It doesn't have to be a model.** Any class with `LocalizedUrlRoutable` works, for example for pages from an API.

**With `HasTranslatableSlug` from `spatie/laravel-sluggable`,** you only need the interface, `getRouteKeyName()` and this method:

```php
public function getLocalizedRouteKey(string $locale): ?string
{
    return $this->getTranslation('slug', $locale, false) ?: null;
}
```

The trait has this method too, but without a slug in a language, that one gives the slug of your fallback language. The language switcher then links to a page that doesn't exist.

## Redirects and 404 pages

Add one line at the end of `routes/web.php`:

```php
Route::fallback(FallbackController::class);
```

Laravel uses it for every GET URL without a page:

| URL | Result |
|---|---|
| `/` | 302 to the home page in the language of the visitor, such as `/nl` |
| `/about` | 302 to the page in the language of the visitor, such as `/nl/over-ons` |
| `/nl/nope` | Your normal 404 page, in Dutch |

Without that line, all of these are a 404 page, including `/`.

- **Other error pages** are in the language of the URL too, such as maintenance mode or an expired form. They don't need the fallback route. With your own `App\Exceptions\Handler` class, see the [upgrade guide](UPGRADING.md#what-works-differently). Only a page made with `php artisan down --render` has one language, because it's a fixed file.
- **Models are never looked up for a redirect.** `/invoices/12` goes to `/nl/invoices/12` whether that invoice exists or not, so a guest can't find out which private pages exist.
- **A translated slug stays in its own language,** because only the model knows the other ones. `/posts/my-post` goes to `/en/posts/my-post`, also for a Dutch visitor.
- **The fallback route also runs its middleware,** in the default language. If your `web` group has a middleware that shows or redirects to another page, leave it out: `Route::fallback(...)->withoutMiddleware(ShowWaitingPage::class)`.
- **If you use the name of the current route on your 404 page,** give the fallback route a name. Otherwise, Laravel makes one up when the routes are cached.
- **Laravel keeps one fallback route.** If your app already has one, end it with `return app(FallbackController::class)($request);`.

## The language of the visitor

This decides where a URL without a language goes, such as `/` or `/about`. A URL with a language, such as `/nl/over-ons`, never redirects to another one.

```php
// config/localization.php

'detect' => [
    SessionPreference::class, // the last language they used
    CookiePreference::class,  // the same, after the session is gone
    UserPreference::class,    // preferredLocale() on your User model
    BrowserPreference::class, // the Accept-Language header
],

'remember' => [
    SessionStore::class,
    CookieStore::class,
],
```

The first one that knows a language of your site wins. If none does, it's the default locale. Change the order, remove some, or add your own:

```php
use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\DetectsLocale;

class CountryPreference implements DetectsLocale
{
    public function detect(Request $request): string|array|null
    {
        return $request->header('CF-IPCountry') === 'BE' ? ['nl', 'fr'] : null;
    }
}
```

- **A region that you don't have** gets another one with the same language. With `en_US` and `en_GB`, a visitor with `en-AU` gets your default locale if that's one of them, and otherwise the first one in your config. If a page doesn't exist in that one, they get the other.
- **`UserPreference`** needs Laravel's `HasLocalePreference` interface on your user model. The package never changes the user.
- **The last language they used wins from the account.** Put `UserPreference` first if you want it the other way around.
- **To change the language yourself,** redirect to a page in that language: `redirect(Localization::route('profile', locale: 'nl'))`. That page is then remembered.
- **The cookie** is called `locale` and is not encrypted. If your pages are not in the `web` group, add Laravel's `AddQueuedCookiesToResponse` to your own group. Without it, the cookie is never sent. To store the language somewhere else, implement `RemembersLocale`.

## Livewire

Works with Livewire 3 and 4 without any setup. Put your pages inside `Route::localized()`, also when a page is a component itself. Leave Livewire's own update route alone.

During an update, a component keeps the language of its page: translations, validation messages, `route()`, redirects and translated slugs.

- **Use a normal link for the language switcher, without `wire:navigate`.** Otherwise, a component in `@persist` and Ziggy's routes stay in the old language.
- **Inside a component, the query string is gone after an update.** `Localization::alternates()` then has no `?page=2`. In your layout, it does.

## JavaScript

The same rule as in PHP: use the name from your route file, and you get the URL in the current locale.

### Ziggy

Works with Ziggy 2 without any setup. `@routes` only sends the routes of the current locale, under their normal names:

```js
route('posts.show', post);     // /nl/berichten/mijn-bericht on a Dutch page
route().current('posts.show'); // true
```

If you pass the routes to JavaScript yourself, such as for server-side rendering with Inertia, use this class instead of Ziggy's own:

```php
use Mcamara\Localization\Integrations\Ziggy;

'ziggy' => fn () => [...(new Ziggy)->toArray(), 'location' => $request->url()],
```

- **Use `@routes`, not a generated `ziggy.js`.** That file has the links of one language. `php artisan ziggy:generate --types-only` is fine.
- **A page that doesn't exist in the current language** throws an error. Check it first with `route().has('promo')`.
- **For a link in another language,** pass it from PHP: `Localization::route('posts.show', $post, 'nl')`.

### Wayfinder

Works with Wayfinder 0.1.23 and up. Wayfinder writes a function for every locale. `wayfinder:generate` also adds a helper that picks the right one:

```ts
import posts from '@/routes/posts';
import { localized } from '@/wayfinder/localized';

const { show, update } = localized(posts);

show(post);        // { url: '/nl/berichten/mijn-bericht', method: 'get' } on a Dutch page
update.form(post); // everything else of Wayfinder works too

localized(posts, 'nl').show('mijn-bericht'); // always Dutch
```

The current locale comes from `<html lang>`, so set that in your layout: `<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">`. If you have it somewhere else, use `setLocale()`. For example in Vue, where `locale` is a prop you share in `HandleInertiaRequests`:

```ts
// resources/js/app.ts
import { usePage } from '@inertiajs/vue3';
import { setLocale } from '@/wayfinder/localized';

setLocale(() => usePage().props.locale as string);
```

In React, use a hook of your own:

```ts
// resources/js/hooks/useLocalized.ts
import { usePage } from '@inertiajs/react';
import { localized, type Locale } from '@/wayfinder/localized';

export const useLocalized = <T extends object>(routes: T) =>
    localized(routes, usePage<{ locale: Locale }>().props.locale);
```

- **Import routes by name** (`@/routes/...`). Importing localized routes by controller (`@/actions/...`) isn't supported.
- **A page that doesn't exist in the current language** throws an error.
- **Only import what you need.** `@/routes/posts/show` makes a smaller build than `@/routes/posts`.
- **In development,** add `config/localization.php` and `lang/**/routes.php` to the `patterns` of Wayfinder's Vite plugin.
- **The URLs are in your build.** If you cache the build, include `routes/**`, `lang/**/routes.php`, `config/localization.php` and `composer.lock` in the cache key.

<details>
<summary><strong>Wayfinder with server-side rendering</strong></summary>

The server has no `<html lang>`, so `localized(posts)` throws an error there until you set the locale. Inertia hides that error: the page still works, but isn't rendered on the server. You only see it in the output of `inertia:start-ssr`.

The React hook above already works. For Vue, or for `localized()` outside a component, keep the locale per request. One Node process renders pages for several visitors at the same time, so a normal variable could give them each other's language:

```ts
// resources/js/ssr.ts
import { AsyncLocalStorage } from 'node:async_hooks';
import { setLocale } from '@/wayfinder/localized';

const store = new AsyncLocalStorage<string>();
setLocale(() => store.getStore());

createServer((page) =>
    store.run(page.props.locale as string, () => createInertiaApp({ page, /* ... */ })),
);
```

</details>

### Inertia

**Use a normal `<a>` for the language switcher, not `<Link>`.** The routes and `<html lang>` only change when the page really reloads. Pass the links from PHP with `Localization::alternates()`.

If a form or redirect can end in another language, such as a login that goes to the language of the user, add the locale to the asset version. Inertia then reloads the page by itself:

```php
// app/Http/Middleware/HandleInertiaRequests.php

public function version(Request $request): ?string
{
    return parent::version($request).app()->getLocale();
}
```

## Fortify

Load Fortify's routes in the localized group yourself:

```php
// app/Providers/AppServiceProvider.php

public function register(): void
{
    Fortify::ignoreRoutes();
}

public function boot(): void
{
    // Fortify's redirects are fixed paths, so change them together with the locale.
    Event::listen(LocaleUpdated::class, fn () => config([
        'fortify.home' => route('dashboard'),
        'fortify.redirects.logout' => route('home'),
    ]));
}
```

```php
// routes/web.php

Route::localized(function () {
    require base_path('vendor/laravel/fortify/routes/routes.php');
});
```

**Jetstream** works the same way: call `Jetstream::ignoreRoutes()` as well, and add `require base_path('vendor/laravel/jetstream/routes/livewire.php');` to the group (or `inertia.php`).

`LocaleUpdated` is `Illuminate\Foundation\Events\LocaleUpdated`. Post your forms to `route('login.store')`, and translate `login` and `login.store` separately.

## Multi-tenancy

Does one app run several websites, each with its own languages? List every language in `config/localization.php`, and tell the package in your tenant middleware which ones the current tenant has:

```php
// app/Http/Middleware/SetTenant.php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class SetTenant
{
    public function handle(Request $request, Closure $next): mixed
    {
        $tenant = Tenant::where('domain', $request->getHost())->firstOrFail();

        config(['localization.locales' => Arr::only(config('localization.locales'), $tenant->locales)]);

        app()->setLocale($tenant->default_locale);

        return $next($request);
    }
}
```

This is the website of a tenant with Dutch and French, and Dutch as default:

| URL | Result |
|---|---|
| `/nl/over-ons` | The Dutch page |
| `/en/about` | 404, and English is not in the language switcher |
| `/` with a French browser | 302 to `/fr` |
| `/` with an English browser | 302 to `/nl` |

This also works with cached routes.

### Add the middleware

It must run before the middleware of this package. If it doesn't, you get no error, and the other languages stay reachable. There are two ways to do that.

**For all your pages:**

```php
// bootstrap/app.php

use App\Http\Middleware\SetTenant;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(prepend: [SetTenant::class]);
})
```

**For some of your pages.** Laravel sorts middleware, so putting it first in a group is not enough:

```php
// bootstrap/app.php

use App\Http\Middleware\SetTenant;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;

->withMiddleware(function (Middleware $middleware) {
    $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: SetTenant::class);
})
```

```php
// routes/web.php

Route::middleware(SetTenant::class)->group(function () {
    Route::localized(function () {
        // ...
    });

    Route::fallback(FallbackController::class);
});
```

**Put the fallback route in the group too.** Otherwise, it redirects to languages that the tenant doesn't have.

With Livewire, you also need this:

```php
// app/Providers/AppServiceProvider.php

public function boot(): void
{
    Livewire::addPersistentMiddleware(SetTenant::class);
}
```

### Good to know

- **Don't forget `setLocale()`.** If a tenant doesn't have your `app.locale`, `route('about')` links to a language without pages when you use it outside `Route::localized()`.
- **Only [hide a language](#hiding-the-default-language) that every tenant has.** If English has no prefix, `/` is the English homepage, so it's a 404 for a tenant without English. With a prefix for every language, `/` goes to a language that the tenant has.
- **The prefix and the paths of a language** are the same for every tenant.
- **`route('about.fr')` also works if this tenant has no French,** so you can link to the website of another tenant. For links within the same website, only use the languages in `Localization::locales()`.

## Packages with their own routes

A package can ship its own translated paths:

```php
// In register() of the service provider of the package
Localization::loadRoutesFrom(__DIR__.'/../lang');
```

The app's own `lang/{locale}/routes.php` always wins. The paths belong to route names, so a route of the app with the same name gets the path of the package too. Use a prefix in the names of your package, such as `shop.addresses.index`.

## Caching, testing and Octane

**Caching:** use `php artisan route:cache` or `php artisan optimize`, as in any other app.

**Octane** works without any setup.

**Tests** need no setup either:

```php
$this->get('/nl/over-ons')->assertOk();
$this->get(route('about.nl'))->assertOk();
```

A typing mistake in the name of a route in `lang/{locale}/routes.php` gives no error: that page keeps the path from your route file. This test finds them:

```php
public function test_every_translated_path_belongs_to_a_route(): void
{
    foreach (array_keys(Localization::locales()) as $locale) {
        $file = lang_path("{$locale}/routes.php");

        foreach (is_file($file) ? array_keys(Arr::dot(require $file)) : [] as $name) {
            $this->assertTrue(Route::has("{$name}.{$locale}"), "There is no route for [{$name}] in {$file}.");
        }
    }
}
```

## Changing what the package sets up

The service provider has one method per part, such as `registerZiggy()` and `bootLivewire()`. Extend it to replace or skip one:

```php
class LocalizationServiceProvider extends \Mcamara\Localization\LocalizationServiceProvider
{
    protected function bootLivewire(): void {}
}
```

Add your class to `bootstrap/providers.php`, and stop Laravel from loading the original in `composer.json`:

```json
"extra": {
    "laravel": {
        "dont-discover": ["mcamara/laravel-localization"]
    }
}
```

The short `Localization` alias is then gone too, so import the facade in Blade: `@use('Mcamara\Localization\Facades\Localization')`.

## Collaborators
- [Adam Nielsen (iwasherefirst2)](https://github.com/iwasherefirst2)

Ask [mcamara](https://github.com/mcamara) if you want to be one of them!

## Changelog

View changelog here -> [changelog](CHANGELOG.md)

## License

Laravel Localization is an open-sourced laravel package licensed under the MIT license
