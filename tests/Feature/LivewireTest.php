<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Mcamara\Localization\Localization;
use Mcamara\Localization\Tests\Fixtures\Post;
use Mcamara\Localization\Tests\Fixtures\PostComponent;
use Mcamara\Localization\Tests\Fixtures\SetTenant;
use Mcamara\Localization\Tests\Fixtures\User;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/** Opens a page and sends the same requests as Livewire's JavaScript. */
class LivewireTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), LivewireServiceProvider::class];
    }

    private function registerRoutes(bool $cached = false, array $middleware = ['web']): void
    {
        $this->app['view']->addLocation(dirname(__DIR__).'/Fixtures/views');
        Livewire::component('post', PostComponent::class);

        // Every locale has its own slug, and the other ones don't exist.
        Route::bind('post', function (string $slug) {
            $slugs = ['en' => 'my-post', 'nl' => 'mijn-bericht', 'fr' => 'mon-article'];

            return $slug === $slugs[app()->getLocale()] ? new Post(['slugs' => $slugs]) : abort(404);
        });

        // Livewire 4 has its own way to register a page.
        $page = Route::hasMacro('livewire') ? Route::livewire(...) : Route::get(...);

        Route::middleware($middleware)->group(function () use ($page) {
            Route::localized(function () use ($page) {
                $page('posts/{post}', PostComponent::class)->name('posts.show');
                Route::get('articles/{post}', static fn (Post $post) => Blade::render('<h1>Article</h1> <livewire:post />'))->name('articles.show');
                $page('account', PostComponent::class)->name('account')->middleware('auth');
                Route::get('about', static fn () => '')->name('about');
                Route::get('login', static fn () => '')->name('login');
            });

            $page('ping', PostComponent::class)->name('ping');
        });

        $this->routesAreReady($cached);
    }

    /** The component on this page, as Livewire's JavaScript keeps it. */
    private function open(string $url): string
    {
        preg_match('/wire:snapshot="([^"]+)"/', $this->get($url)->assertOk()->getContent(), $match);

        return html_entity_decode($match[1], ENT_QUOTES);
    }

    private function update(string $snapshot, ?string $method = null, string $host = 'localhost'): TestResponse
    {
        // A new request, which knows nothing about the previous one.
        $this->app->forgetScopedInstances();
        Livewire::flushState();
        $this->app->setLocale('en');

        $calls = $method ? [['path' => '', 'method' => $method, 'params' => [], 'metadata' => []]] : [];

        return $this->call('POST', "http://{$host}".Livewire::getUpdateUri(), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LIVEWIRE' => '1',
        ], content: json_encode(['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => $calls]]]));
    }

    private function shown(TestResponse $response): array
    {
        preg_match('#<script>(.+?)</script>#', $response->assertOk()->json('components.0.effects.html'), $match);

        return json_decode($match[1], true);
    }

    public static function pages(): array
    {
        $component = ['/posts/my-post', '/nl/berichten/mijn-bericht', '/fr/posts/mon-article'];
        $normal = ['/articles/my-post', '/nl/articles/mijn-bericht', '/fr/articles/mon-article'];

        return [
            'the page is a component' => [$component, false],
            'the page is a component, cached' => [$component, true],
            'a component on a normal page' => [$normal, false],
            'a component on a normal page, cached' => [$normal, true],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_component_keeps_the_locale_of_its_page(array $paths, bool $cached): void
    {
        $this->registerRoutes($cached);

        $alternates = array_combine(['en', 'nl', 'fr'], array_map(fn (string $path) => "http://localhost{$path}", $paths));

        foreach (['en' => '/about', 'nl' => '/nl/over-ons', 'fr' => '/fr/about'] as $locale => $about) {
            $snapshot = $this->open($alternates[$locale]);

            $this->assertSame(
                ['locale' => $locale, 'default' => 'en', 'about' => $about, 'alternates' => $alternates],
                $this->shown($this->update($snapshot)),
            );
            $this->assertStringContainsString(
                "Required in {$locale}", $this->update($snapshot, 'save')->json('components.0.effects.html')
            );
            $this->assertStringEndsWith($about, $this->update($snapshot, 'leave')->json('components.0.effects.redirect'));
        }
    }

    public function test_a_component_on_a_page_without_a_locale(): void
    {
        $this->registerRoutes();

        $this->assertSame(
            ['locale' => 'en', 'default' => 'en', 'about' => '/about', 'alternates' => []],
            $this->shown($this->update($this->open('/ping'))),
        );
    }

    public function test_a_logged_out_visitor_goes_to_the_login_page_in_the_locale_of_the_page(): void
    {
        $this->registerRoutes();
        $snapshot = $this->actingAs(new User(['id' => 1]))->open('/nl/account');

        $this->assertSame('nl', $this->shown($this->update($snapshot))['locale']);

        $this->app['auth']->forgetGuards();

        $this->update($snapshot)->assertRedirect('http://localhost/nl/inloggen');
    }

    /** So that middleware with `$request->routeIs('posts.show')` does the same as on the page itself. */
    #[DataProvider('cached')]
    public function test_an_update_has_the_name_from_the_route_file(bool $cached): void
    {
        $this->registerRoutes($cached);
        $snapshot = $this->open('/nl/berichten/mijn-bericht');

        // Opening the page changed the name of its route. A new request starts with the original one.
        $this->refreshApplication();
        $this->registerRoutes($cached);
        Route::bind('post', function (string $slug, RoutingRoute $route) use (&$name) {
            $name = $route->getName();

            return new Post;
        });

        $this->update($snapshot)->assertOk();
        $this->assertSame('posts.show', $name);
    }

    /** With `wire:poll`, a tab in the background would otherwise keep changing the locale of the visitor. */
    public function test_an_update_is_not_a_choice_for_that_locale(): void
    {
        $this->registerRoutes();
        $snapshot = $this->open('/nl/berichten/mijn-bericht');
        $this->get('/fr/about')->assertSessionHas('locale', 'fr');

        $this->update($snapshot)->assertOk()->assertSessionHas('locale', 'fr');
    }

    #[TestWith(['web'])]
    #[TestWith(['route'])]
    public function test_a_component_keeps_the_locales_of_its_tenant(string $place): void
    {
        if ($place === 'web') {
            // Livewire's own route is in this group too.
            $this->app->make(Kernel::class)->prependMiddlewareToGroup('web', SetTenant::class);
            $this->registerRoutes();
        } else {
            $this->registerRoutes(middleware: [SetTenant::class, 'web']);
            Livewire::addPersistentMiddleware(SetTenant::class);
        }

        $snapshot = $this->open('http://tenant.test/nl/berichten/mijn-bericht');
        config(['localization.locales' => ['en' => ['prefix' => null], 'nl' => ['prefix' => 'nl'], 'fr' => ['prefix' => 'fr']]]);

        $this->assertSame([
            'locale' => 'nl',
            'default' => 'fr',
            'about' => '/nl/over-ons',
            'alternates' => [
                'nl' => 'http://tenant.test/nl/berichten/mijn-bericht',
                'fr' => 'http://tenant.test/fr/posts/mon-article',
            ],
        ], $this->shown($this->update($snapshot, host: 'tenant.test')));
    }

    /** Livewire::test() replaces all routes to add its own page. */
    #[DataProvider('cached')]
    public function test_links_in_a_component_test(bool $cached): void
    {
        $this->registerRoutes($cached);
        $component = new class extends Component
        {
            public function save()
            {
                return $this->redirectRoute('about');
            }

            public function render()
            {
                return '<a href="'.route('about').'"></a>';
            }
        };

        // Opening a page changes the name of its route.
        $this->get('/nl/over-ons')->assertOk();

        foreach (['en' => 'http://localhost/about', 'nl' => 'http://localhost/nl/over-ons'] as $locale => $url) {
            $this->app->setLocale($locale);

            Livewire::test($component::class)->assertSeeHtml("href=\"{$url}\"")->call('save')->assertRedirect($url);

            $this->assertSame($url, route('about'));
            $this->assertSame('http://localhost/nl/over-ons', route('about.nl'));
            $this->assertTrue(Route::has('about'));
        }

        $this->get('/nl/over-ons')->assertOk();
    }
}
