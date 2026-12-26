<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Integrations\Ziggy;
use Mcamara\Localization\Tests\Fixtures\Page;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tighten\Ziggy\BladeRouteGenerator;
use Tighten\Ziggy\Ziggy as BaseZiggy;
use Tighten\Ziggy\ZiggyServiceProvider;

class ZiggyTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), ZiggyServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        BaseZiggy::clearRoutes();
    }

    private function registerRoutes(bool $cached = false): void
    {
        Route::middleware('web')->group(function () {
            Route::localized(function () {
                Route::get('/', static fn () => Blade::render(config('test.view')))->name('home');
                Route::get('about', static fn () => Blade::render(config('test.view')))->name('about');
                Route::get('posts/{post}', static fn (Page $post) => Blade::render(config('test.view')))->name('posts.show');
                Route::get('pages/{id}', static fn () => '')->name('pages');
            });

            Route::localized(function () {
                Route::get('promo', static fn () => '')->name('promo');
                Route::get('admin/promo', static fn () => '')->name('admin.promo');
            }, array_values(array_diff(array_keys(config('localization.locales')), ['nl'])));

            Route::get('ping', static fn () => Blade::render(config('test.view')))->name('ping');
            Route::get('unnamed', static fn () => '');
        });

        $this->routesAreReady($cached);
    }

    /** The HTML of a page with these Ziggy directives. */
    private function html(string $url, string $view = '@routes'): string
    {
        config(['test.view' => $view]);
        BladeRouteGenerator::$generated = null;
        $this->app->setLocale('en');

        return $this->get($url)->assertOk()->getContent();
    }

    /**
     * Opens the page and runs JavaScript on it, with Ziggy's own code.
     *
     * @param  list<string>  $code
     * @return list<mixed>
     */
    private function visit(string $url, array $code, string $view = '@routes', bool $imported = false): array
    {
        if (! $node = (new ExecutableFinder)->find('node')) {
            getenv('CI') ? $this->fail('These tests need Node.') : $this->markTestSkipped('These tests need Node.');
        }

        $process = new Process([$node, __DIR__.'/../Fixtures/browser.mjs'], input: json_encode([
            'html' => $this->html($url, $view),
            'url' => str_starts_with($url, 'http') ? $url : "http://localhost{$url}",
            'module' => $imported ? realpath(__DIR__.'/../../vendor/tightenco/ziggy/dist/index.esm.js') : null,
            'code' => $code,
        ]));

        return json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private function names(array $ziggy): array
    {
        return collect($ziggy['routes'])->keys()->reject(fn ($name) => str_starts_with($name, 'storage.'))->sort()->values()->all();
    }

    #[DataProvider('cached')]
    public function test_links_are_in_the_language_of_the_page(bool $cached): void
    {
        $this->registerRoutes($cached);

        $code = [
            "route('home')",
            "route('about')",
            "route('about', { page: 2 })",
            "route('about', undefined, false)",
            "route('posts.show', 'x')",
            "route('posts.show', { id: 5, slug: 'mijn-bericht' })", // Uses the route key of the model.
            "route('ping')",
        ];

        foreach (['/nl/over-ons', '/nl/berichten/x'] as $url) {
            foreach ([false, true] as $imported) {
                $this->assertSame([
                    'http://localhost/nl',
                    'http://localhost/nl/over-ons',
                    'http://localhost/nl/over-ons?page=2',
                    '/nl/over-ons',
                    'http://localhost/nl/berichten/x',
                    'http://localhost/nl/berichten/mijn-bericht',
                    'http://localhost/ping',
                ], $this->visit($url, $code, imported: $imported), $url);
            }
        }

        foreach (['/about', '/ping'] as $url) {
            $this->assertSame([
                'http://localhost',
                'http://localhost/about',
                'http://localhost/about?page=2',
                '/about',
                'http://localhost/posts/x',
                'http://localhost/posts/mijn-bericht',
                'http://localhost/ping',
            ], $this->visit($url, $code), $url);
        }
    }

    #[DataProvider('cached')]
    public function test_the_current_route_has_the_name_from_the_route_file(bool $cached): void
    {
        $this->registerRoutes($cached);

        $code = ['route().current()', "route().current('posts.*')", "route().current('about')", 'route().params'];

        $this->assertSame(['posts.show', true, false, ['post' => 'x']], $this->visit('/nl/berichten/x', $code));
        $this->assertSame(['posts.show', true, false, ['post' => 'x']], $this->visit('/posts/x', $code));
        $this->assertSame(['about', false, true, []], $this->visit('/nl/over-ons', $code));
        $this->assertSame(['ping', false, false, []], $this->visit('/ping', $code));
    }

    #[DataProvider('cached')]
    public function test_a_page_that_does_not_exist_in_this_locale_is_an_error(bool $cached): void
    {
        $this->registerRoutes($cached);

        $code = ["route('promo')", "route().has('promo')", "route().has('about')", "route().current('promo')"];

        // The same as `route('promo')` in PHP.
        foreach ([false, true] as $imported) {
            $results = $this->visit('/nl/over-ons', $code, imported: $imported);
            $this->assertStringStartsWith('Error: Ziggy error', $results[0]);
            $this->assertSame([false, true, false], array_slice($results, 1));
        }

        $this->assertSame(['http://localhost/promo', true, true, false], $this->visit('/about', $code));
    }

    public function test_a_typo_is_still_an_error(): void
    {
        $this->registerRoutes();

        foreach (['/nl/over-ons', '/about'] as $url) {
            foreach (['abuot', 'about.nl', 'promo.en'] as $name) {
                $this->assertStringStartsWith('Error: Ziggy error', $this->visit($url, ["route('{$name}')"])[0]);
            }
        }
    }

    public function test_filters_and_groups_use_the_names_from_the_route_file(): void
    {
        $this->registerRoutes();
        $code = ['Object.keys(Ziggy.routes).sort()'];

        config(['ziggy.only' => ['about', 'posts.show', 'promo']]);
        $this->assertSame([['about', 'posts.show']], $this->visit('/nl/over-ons', $code));
        $this->assertSame([['about', 'posts.show', 'promo']], $this->visit('/about', $code));

        config(['ziggy' => ['groups' => ['public' => ['about', 'promo'], 'admin' => ['admin.*', 'ping']]]]);
        $this->assertSame([['about']], $this->visit('/nl/over-ons', $code, "@routes('public')"));

        // The second one on a page adds its routes to the first one.
        $this->assertSame([['about', 'ping']], $this->visit('/nl/over-ons', $code, "@routes('public') @routes('admin')"));
    }

    public function test_the_nonce_is_on_the_script(): void
    {
        $this->registerRoutes();

        $html = $this->html('/nl/over-ons', "@routes(nonce: 'abc')");
        $this->assertSame([1, 1], [substr_count($html, '<script'), substr_count($html, 'nonce="abc"')]);
    }

    public function test_the_directive_can_write_json_only(): void
    {
        if ((new ReflectionMethod(BladeRouteGenerator::class, 'generate'))->getNumberOfParameters() < 3) {
            $this->markTestSkipped('This version of Ziggy cannot write JSON.');
        }

        $this->registerRoutes();

        $html = $this->html('/nl/over-ons', '@routes(json: true)');
        $this->assertSame(1, substr_count($html, '<script'));
        $this->assertSame(
            ['http://localhost/nl/over-ons'],
            $this->visit('/nl/over-ons', ["route('about')"], '@routes(json: true)', imported: true),
        );
    }

    #[DataProvider('cached')]
    public function test_the_routes_can_be_passed_to_javascript_without_the_directive(bool $cached): void
    {
        $this->registerRoutes($cached);
        $original = app('router');

        $this->app->setLocale('nl');
        $dutch = (new Ziggy)->toArray();
        $this->assertSame(['about', 'home', 'pages', 'ping', 'posts.show'], $this->names($dutch));
        $this->assertSame('nl/over-ons', $dutch['routes']['about']['uri']);
        $this->assertSame(['post' => 'slug'], $dutch['routes']['posts.show']['bindings']);

        $this->app->setLocale('en');
        $english = (new Ziggy)->toArray();
        $this->assertSame(['about', 'admin.promo', 'home', 'pages', 'ping', 'posts.show', 'promo'], $this->names($english));
        $this->assertSame('about', $english['routes']['about']['uri']);

        config(['ziggy.groups' => ['public' => ['about']]]);
        $custom = (new Ziggy('public', 'https://cdn.example.com'))->toArray();
        $this->assertSame(['about'], array_keys($custom['routes']));
        $this->assertSame('https://cdn.example.com', $custom['url']);

        // Nothing of this is left behind.
        $this->assertSame($original, app('router'));
        $this->assertSame('http://localhost/about', route('about'));
        $this->assertContains('about.nl', $this->names((new BaseZiggy)->toArray()));
        $this->assertSame('about.nl', Route::getRoutes()->getByName('about.nl')->getName());
    }

    /** With Laravel Octane, reading cached routes with a closure on every page would use more and more memory. */
    #[DataProvider('cached')]
    public function test_the_routes_are_read_once_per_locale(bool $cached): void
    {
        $this->registerRoutes($cached);
        $described = function (string $locale) {
            $this->app->setLocale($locale);

            return Ziggy::inCurrentLocale(fn () => (new BaseZiggy)->filter('*')->toArray() + ['id' => spl_object_id((fn () => BaseZiggy::$cache)->bindTo(null, BaseZiggy::class)())]);
        };

        [$english, $dutch] = [$described('en'), $described('nl')];
        $this->assertSame([$english, $dutch], [$described('en'), $described('nl')]);
        $this->assertNotSame($english['id'], $dutch['id']);

        // A new app, for example in the next test, can have other routes.
        $this->refreshApplication();
        Route::localized(fn () => Route::get('other', static fn () => '')->name('other'));
        $this->assertSame(['other'], $this->names($described('nl')));
    }

    public function test_locales_with_their_own_domain(): void
    {
        config(['localization.locales' => [
            'en' => ['domain' => 'example.com', 'prefix' => null],
            'nl' => ['domain' => 'example.be', 'prefix' => 'nl'],
        ]]);
        $this->registerRoutes();

        $code = ["route('about')", 'route().current()', "route().has('promo')"];

        $this->assertSame(['http://example.be/nl/over-ons', 'about', false], $this->visit('http://example.be/nl/over-ons', $code));
        $this->assertSame(['http://example.com/about', 'about', true], $this->visit('http://example.com/about', $code));
    }

    public function test_the_generated_files_have_every_name_once(): void
    {
        $this->registerRoutes();
        $path = base_path($folder = 'storage/framework/testing/ziggy-'.uniqid());

        try {
            $this->app->setLocale('nl');
            $this->artisan('ziggy:generate', ['path' => "{$folder}/ziggy.js", '--types' => true])->assertOk();

            $file = File::get("{$path}/ziggy.js");
            $routes = json_decode(substr($file, $start = strlen('const Ziggy = '), strpos($file, "};\n") + 1 - $start), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(['about', 'admin.promo', 'home', 'pages', 'ping', 'posts.show', 'promo'], $this->names($routes));
            $this->assertSame('nl/over-ons', $routes['routes']['about']['uri']);
            $this->assertSame('promo', $routes['routes']['promo']['uri']);

            $types = File::get("{$path}/ziggy.d.ts");
            $this->assertStringContainsString('"promo"', $types);
            $this->assertStringNotContainsString('about.nl', $types);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_generating_the_routes_of_a_multilingual_site_gives_a_warning(): void
    {
        $this->registerRoutes();
        $file = ($folder = 'storage/framework/testing/ziggy-'.uniqid()).'/ziggy.js';
        $warning = 'This file only has the links of one locale.';

        try {
            $this->artisan('ziggy:generate', ['path' => $file])->expectsOutputToContain($warning)->assertOk();
            $this->artisan('ziggy:generate', ['path' => $file, '--types-only' => true])->doesntExpectOutputToContain($warning)->assertOk();

            config(['localization.locales' => ['en' => ['name' => 'English', 'prefix' => null]]]);
            $this->artisan('ziggy:generate', ['path' => $file])->doesntExpectOutputToContain($warning)->assertOk();
        } finally {
            File::deleteDirectory(base_path($folder));
        }
    }
}
