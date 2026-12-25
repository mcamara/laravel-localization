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
     * @return array{results: list<mixed>, errors: list<string>}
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
                ], $this->visit($url, $code, imported: $imported)['results'], $url);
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
            ], $this->visit($url, $code)['results'], $url);
        }
    }

    #[DataProvider('cached')]
    public function test_the_current_route_has_the_name_from_the_route_file(bool $cached): void
    {
        $this->registerRoutes($cached);

        $code = ['route().current()', "route().current('posts.*')", "route().current('about')", 'route().params'];

        $this->assertSame(['posts.show', true, false, ['post' => 'x']], $this->visit('/nl/berichten/x', $code)['results']);
        $this->assertSame(['posts.show', true, false, ['post' => 'x']], $this->visit('/posts/x', $code)['results']);
        $this->assertSame(['about', false, true, []], $this->visit('/nl/over-ons', $code)['results']);
        $this->assertSame(['ping', false, false, []], $this->visit('/ping', $code)['results']);
    }

    #[DataProvider('cached')]
    public function test_a_page_that_does_not_exist_in_this_locale_is_a_link_to_nowhere(bool $cached): void
    {
        $this->registerRoutes($cached);

        $code = ["route('promo')", "route('promo') && route().has('promo')", "route().has('about')", "route().current('promo')", 'Object.keys(Ziggy.routes).includes("promo")'];

        foreach ([false, true] as $imported) {
            $page = $this->visit('/nl/over-ons?a={b}', $code, imported: $imported);
            $this->assertSame(['http://localhost/nl/over-ons?a=%7Bb%7D#', false, true, false, false], $page['results']);
            $this->assertSame(['Route [promo] does not exist in this locale.'], $page['errors']);
        }

        $this->assertSame(['http://localhost/nl#'], $this->visit('/nl#top', ["route('promo')"])['results']);

        $page = $this->visit('/about', $code);
        $this->assertSame(['http://localhost/promo', true, true, false, true], $page['results']);
        $this->assertSame([], $page['errors']);
    }

    public function test_a_typo_is_still_an_error(): void
    {
        $this->registerRoutes();

        foreach (['/nl/over-ons', '/about'] as $url) {
            foreach (['abuot', 'about.nl', 'promo.en'] as $name) {
                $this->assertStringStartsWith('Error: Ziggy error', $this->visit($url, ["route('{$name}')"])['results'][0]);
            }
        }
    }

    public function test_filters_and_groups_use_the_names_from_the_route_file(): void
    {
        $this->registerRoutes();
        $code = ['Object.keys(Ziggy.routes).sort()', "route('promo')", "route('admin.promo')"];

        config(['ziggy.only' => ['about', 'posts.show', 'promo']]);
        $page = $this->visit('/nl/over-ons', $code);
        $this->assertSame(['about', 'posts.show'], $page['results'][0]);
        $this->assertSame('http://localhost/nl/over-ons#', $page['results'][1]);
        $this->assertStringStartsWith('Error: Ziggy error', $page['results'][2]);
        $this->assertStringNotContainsString('admin', $this->html('/nl/over-ons'));

        config(['ziggy' => ['groups' => ['public' => ['about', 'promo'], 'admin' => ['admin.*', 'ping']]]]);
        $page = $this->visit('/nl/over-ons', $code, "@routes('public')");
        $this->assertSame([['about'], 'http://localhost/nl/over-ons#'], array_slice($page['results'], 0, 2));
        $this->assertStringNotContainsString('admin', $this->html('/nl/over-ons', "@routes('public')"));

        // The second one on a page adds its routes to the first one.
        $page = $this->visit('/nl/over-ons', $code, "@routes('public') @routes('admin')");
        $this->assertSame([['about', 'ping'], 'http://localhost/nl/over-ons#', 'http://localhost/nl/over-ons#'], $page['results']);
    }

    public function test_the_nonce_is_on_every_script(): void
    {
        $this->registerRoutes();

        $html = $this->html('/nl/over-ons', "@routes(nonce: 'abc')");
        $this->assertSame(2, substr_count($html, '<script'));
        $this->assertSame(2, substr_count($html, 'nonce="abc"'));

        // Nothing extra when every page exists.
        $this->assertSame(1, substr_count($this->html('/about'), '<script'));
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
            $this->visit('/nl/over-ons', ["route('about')"], '@routes(json: true)', imported: true)['results'],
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

    public function test_locales_with_their_own_domain(): void
    {
        config(['localization.locales' => [
            'en' => ['domain' => 'example.com', 'prefix' => null],
            'nl' => ['domain' => 'example.be', 'prefix' => 'nl'],
        ]]);
        $this->registerRoutes();

        $code = ["route('about')", 'route().current()', "route('promo')"];

        $this->assertSame(['http://example.be/nl/over-ons', 'about', 'http://example.be/nl/over-ons#'], $this->visit('http://example.be/nl/over-ons', $code)['results']);
        $this->assertSame(['http://example.com/about', 'about', 'http://example.com/promo'], $this->visit('http://example.com/about', $code)['results']);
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
}
