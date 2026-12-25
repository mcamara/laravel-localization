<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\UrlGenerator as LaravelUrlGenerator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Mcamara\Localization\Routing\UrlGenerator;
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

    public function test_an_app_with_its_own_url_generator(): void
    {
        $this->app->singleton('url', fn ($app) => new class($app['router']->getRoutes(), $app['request']) extends LaravelUrlGenerator {});
        Route::localized(fn () => Route::get('about', [PageController::class, 'index'])->name('about'));
        $this->routesAreReady();

        $this->assertNotInstanceOf(UrlGenerator::class, app('url'));
        $this->app->setLocale('nl');
        $this->assertSame('http://localhost/nl/over-ons', app('url')->route('about'));
    }
}
