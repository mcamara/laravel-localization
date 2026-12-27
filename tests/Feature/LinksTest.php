<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Mcamara\Localization\Exceptions\MissingLocalizedRouteKey;
use Mcamara\Localization\Facades\Localization;
use Mcamara\Localization\LocalizationServiceProvider;
use Mcamara\Localization\Tests\Fixtures\Article;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\Fixtures\Post;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class LinksTest extends TestCase
{
    private function links(bool $cached): void
    {
        Route::get('plain', [PageController::class, 'plain'])->name('plain');
        Route::get('legacy', fn () => '')->name('legacy.nl');

        Route::prefix('admin')->name('admin.')->group(
            fn () => Route::localized(fn () => Route::get('users', [PageController::class, 'index'])->name('users'))
        );

        Route::localized(function () {
            Route::get('about', [PageController::class, 'index'])->name('about');
            Route::get('number/{id}', [PageController::class, 'show'])->name('number');
            Route::get('posts/{post}', [PageController::class, 'post'])->name('posts.show');
            Route::get('posts-by-id/{post:id}', [PageController::class, 'post'])->name('posts.by-id');
            Route::get('{category:id}/posts/{post}', [PageController::class, 'post'])->name('categories.posts');
        });

        Route::localized(fn () => Route::get('promo', [PageController::class, 'promo'])->name('promo'), ['en']);

        $this->routesAreReady($cached);
    }

    #[DataProvider('cached')]
    public function test_route_links_to_the_current_locale(bool $cached): void
    {
        $this->links($cached);

        $this->assertSame('http://localhost/about', route('about'));
        $this->app->setLocale('nl');
        $this->assertSame('http://localhost/nl/over-ons', route('about'));
        $this->assertSame('/nl/number/5?page=2', route('number', ['id' => 5, 'page' => 2], false));
        $this->assertSame('http://localhost/nl/beheer/gebruikers', route('admin.users'));
        $this->assertSame('http://localhost/about', route('about.en'));
        $this->assertSame('http://localhost/plain', route('plain'));
        $this->assertSame('http://localhost/nl/over-ons', redirect()->route('about')->getTargetUrl());
    }

    #[DataProvider('cached')]
    public function test_missing_pages_throw(bool $cached): void
    {
        $this->links($cached);
        $this->app->setLocale('nl');

        // `legacy.nl` is a normal route that only looks localized.
        foreach ([fn () => route('promo'), fn () => action([PageController::class, 'promo']), fn () => route('nope'), fn () => route('legacy')] as $link) {
            try {
                $link();
                $this->fail('No exception');
            } catch (RouteNotFoundException $e) {
                $this->assertStringContainsString('not defined', $e->getMessage());
            }
        }
    }

    #[DataProvider('cached')]
    public function test_links_with_the_locale_as_an_argument(bool $cached): void
    {
        $this->links($cached);
        $post = new Post(['id' => 5, 'slugs' => ['en' => 'my-post', 'nl' => 'mijn-bericht']]);
        $this->app->setLocale('nl');

        $this->assertSame('http://localhost/nl/over-ons', Localization::route('about'));
        $this->assertSame('http://localhost/about', Localization::route('about', locale: 'en'));
        $this->assertSame('http://localhost/posts/my-post', Localization::route('posts.show', $post, 'en'));
        $this->assertSame('/nl/berichten/mijn-bericht?page=2', Localization::route('posts.show', ['post' => $post, 'page' => 2], absolute: false));

        $this->assertLinkFails(MissingLocalizedRouteKey::class, 'has no route key for locale [fr].', fn () => Localization::route('posts.show', $post, 'fr'));
        $this->assertLinkFails(RouteNotFoundException::class, 'Route [promo.nl] not defined.', fn () => Localization::route('promo'));
        $this->assertLinkFails(RouteNotFoundException::class, 'Route [abuot.en] not defined.', fn () => Localization::route('abuot', locale: 'en'));
        $this->assertLinkFails(RouteNotFoundException::class, 'Route [about.de] not defined.', fn () => Localization::route('about', locale: 'de'));
        $this->assertLinkFails(RouteNotFoundException::class, 'Route [plain.nl] not defined.', fn () => Localization::route('plain'));
    }

    /** The link can be for the website of another tenant, which has other locales. */
    #[DataProvider('cached')]
    public function test_links_to_a_locale_that_is_not_active(bool $cached): void
    {
        $this->links($cached);
        config(['localization.locales' => Arr::only(config('localization.locales'), ['en', 'nl'])]);

        $this->assertSame('/fr/about', route('about.fr', absolute: false));
        $this->assertSame('/fr/about', Localization::route('about', locale: 'fr', absolute: false));
    }

    private function assertLinkFails(string $exception, string $message, callable $link): void
    {
        try {
            $url = $link();
        } catch (\Exception $e) {
            $this->assertInstanceOf($exception, $e);
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail("No exception, but {$url}");
    }

    #[DataProvider('cached')]
    public function test_has_only_finds_pages_in_the_current_locale(bool $cached): void
    {
        $this->links($cached);

        // Routes can still be added after the cached ones, also before something makes the first link.
        Route::get('late', ['as' => 'late', fn () => '']);
        $this->app->forgetInstance('url');
        route('about');

        foreach (['en' => true, 'nl' => false] as $locale => $promo) {
            $this->app->setLocale($locale);

            $this->assertTrue(Route::has('about'));
            $this->assertTrue(Route::has(['about', 'admin.users', 'plain', 'late', 'about.nl', 'legacy.nl']));
            $this->assertSame($promo, Route::has('promo'));
            $this->assertSame($promo, Route::has(['about', 'promo']));
            $this->assertSame("about.{$locale}", Route::getRoutes()->getByName('about')->getName());

            foreach (['nope', 'legacy', 'promo.nl', 'about.nl.nl', '', null] as $name) {
                $this->assertFalse(Route::has($name), (string) $name);
            }
        }
    }

    #[DataProvider('cached')]
    public function test_a_normal_route_with_the_same_name_comes_first(bool $cached): void
    {
        Route::get('old-about', fn () => '')->name('about');
        $this->links($cached);

        $this->assertSame('http://localhost/old-about', route('about'));
    }

    public function test_keeps_the_routes_of_packages_that_come_first(): void
    {
        $this->app['router']->setRoutes(new RouteCollection);
        Route::get('early', ['as' => 'early', fn () => 'early']);

        (new LocalizationServiceProvider($this->app))->register();

        $this->assertTrue(Route::has('early'));
        $this->assertPages(['/early' => 'early']);
    }

    #[DataProvider('cached')]
    public function test_the_app_can_still_handle_missing_routes_itself(bool $cached): void
    {
        $this->links($cached);
        $this->app->setLocale('nl');
        URL::resolveMissingNamedRoutesUsing(fn (string $name) => "/missing/{$name}");

        $this->assertSame('http://localhost/nl/over-ons', route('about'));
        $this->assertSame('/missing/promo', route('promo'));
    }

    #[DataProvider('cached')]
    public function test_logged_in_visitors_of_a_guest_page_go_to_their_own_locale(bool $cached): void
    {
        Route::localized(function () {
            Route::get('home', fn () => 'home')->name('home');
            Route::get('sign-in', fn () => 'login')->name('login')->middleware(['web', 'guest']);
        });
        $this->routesAreReady($cached);

        $this->actingAs(new User)->get('/nl/inloggen')->assertRedirect('http://localhost/nl/home');
        $this->get('/sign-in')->assertRedirect('http://localhost/home');
    }

    #[DataProvider('cached')]
    public function test_action_links_to_the_current_locale(bool $cached): void
    {
        $this->links($cached);

        foreach (['en' => '', 'nl' => '/nl'] as $locale => $prefix) {
            $this->app->setLocale($locale);
            $this->assertSame("http://localhost{$prefix}/number/5?q=1", action([PageController::class, 'show'], ['id' => 5, 'q' => 1]));
            $this->assertSame("http://localhost{$prefix}/number/5", redirect()->action([PageController::class, 'show'], 5)->getTargetUrl());
            $this->assertSame('http://localhost/plain', action([PageController::class, 'plain']));
        }
    }

    #[DataProvider('cached')]
    public function test_a_model_uses_the_slug_of_the_route(bool $cached): void
    {
        $this->links($cached);
        $post = new Post(['id' => 5, 'slugs' => ['en' => 'my-post', 'nl' => 'mijn-bericht']]);

        foreach (['en', 'nl'] as $locale) {
            $this->app->setLocale($locale);

            foreach ([$post, [$post], ['post' => $post]] as $parameters) {
                $this->assertSame('http://localhost/nl/berichten/mijn-bericht', route('posts.show.nl', $parameters));
                $this->assertSame('http://localhost/posts/my-post', route('posts.show.en', $parameters));
                $this->assertSame('http://localhost/nl/berichten-op-id/5', route('posts.by-id.nl', $parameters));
            }

            $this->assertSame('http://localhost/nl/berichten/eigen-slug', route('posts.show.nl', 'eigen-slug'));
            $this->assertSame('http://localhost/nl/berichten/mijn-bericht?page=2', route('posts.show.nl', ['post' => $post, 'page' => 2]));

            // `{category:id}` has its own column, `{post}` doesn't.
            $this->assertSame('http://localhost/nl/3/posts/mijn-bericht', route('categories.posts.nl', [3, $post]));
            $this->assertSame('http://localhost/nl/3/posts/mijn-bericht', route('categories.posts.nl', ['category' => 3, $post]));
        }

        $this->assertSame('http://localhost/nl/berichten/mijn-bericht', route('posts.show', $post));

        $this->expectException(UrlGenerationException::class);
        route('posts.show.fr', $post);
    }

    #[DataProvider('cached')]
    public function test_a_route_with_the_column_of_the_slug(bool $cached): void
    {
        Route::localized(function () {
            Route::get('articles/{article:slug}', [PageController::class, 'index'])->name('articles.show');
            Route::get('articles-by-id/{article:id}', [PageController::class, 'index'])->name('articles.by-id');
            Route::get('articles-by-code/{article:code}', [PageController::class, 'index'])->name('articles.by-code');
        });
        $this->routesAreReady($cached);
        $article = new Article(['id' => 5, 'slugs' => ['en' => 'my-article', 'nl' => 'mijn-artikel']]);
        $dutch = new Article(['id' => 6, 'slugs' => ['nl' => 'alleen-nederlands']]);

        // Neither has a slug in French, and that doesn't change the links to the other languages.
        foreach (['en', 'nl', 'fr'] as $locale) {
            $this->app->setLocale($locale);
            $this->assertSame('http://localhost/nl/articles/alleen-nederlands', route('articles.show.nl', $dutch));

            foreach ([$article, [$article], ['article' => $article]] as $parameters) {
                $this->assertSame('http://localhost/articles/my-article', route('articles.show.en', $parameters));
                $this->assertSame('http://localhost/nl/articles/mijn-artikel', route('articles.show.nl', $parameters));
                $this->assertSame('http://localhost/nl/articles-by-id/5', route('articles.by-id.nl', $parameters));
            }
        }

        $this->app->setLocale('en');

        foreach (['articles.show.fr' => MissingLocalizedRouteKey::class, 'articles.by-code.nl' => UrlGenerationException::class] as $name => $exception) {
            try {
                $this->fail(route($name, $article));
            } catch (UrlGenerationException $e) {
                $this->assertSame($exception, $e::class);
            }
        }
    }

    #[DataProvider('cached')]
    public function test_an_empty_slug_is_no_slug(bool $cached): void
    {
        Route::localized(function () {
            Route::get('news/{post?}', [PageController::class, 'index'])->name('news');
            Route::get('posts/{post}', [PageController::class, 'index'])->name('posts.show');
        });
        $this->routesAreReady($cached);

        foreach (['news.nl', 'posts.show.nl'] as $name) {
            $this->assertStringEndsWith('/0', route($name, new Post(['slugs' => ['nl' => '0']])));

            foreach ([null, ''] as $slug) {
                try {
                    $this->fail(route($name, new Post(['slugs' => ['en' => 'my-post', 'nl' => $slug]])));
                } catch (UrlGenerationException $e) {
                    $this->assertInstanceOf(MissingLocalizedRouteKey::class, $e);
                }
            }
        }

        $this->assertSame('http://localhost/nl/news', route('news.nl'));
    }

    #[DataProvider('cached')]
    public function test_signed_urls(bool $cached): void
    {
        $this->links($cached);
        $this->app->setLocale('nl');
        $post = new Post(['id' => 5, 'slugs' => ['en' => 'my-post', 'nl' => 'mijn-bericht']]);

        foreach ([URL::signedRoute('posts.show', $post), URL::temporarySignedRoute('posts.show.nl', now()->addHour(), $post)] as $url) {
            $this->assertStringStartsWith('http://localhost/nl/berichten/mijn-bericht?', $url);
            $this->assertTrue(URL::hasValidSignature(Request::create($url)));
            $this->assertFalse(URL::hasValidSignature(Request::create(str_replace('mijn', 'jouw', $url))));
        }
    }
}
