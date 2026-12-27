<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Laravel\Ranger\RangerServiceProvider;
use Laravel\Surveyor\SurveyorServiceProvider;
use Laravel\Wayfinder\WayfinderServiceProvider;
use Mcamara\Localization\Tests\Fixtures\PostController;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Runs the real command, so that a new version of Wayfinder that writes other files fails here first. */
class WayfinderTest extends TestCase
{
    use WithConsoleEvents;

    private string $path;

    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            ...array_filter([
                WayfinderServiceProvider::class,
                RangerServiceProvider::class, // Only in 1.0, just like the next one.
                SurveyorServiceProvider::class,
            ], class_exists(...)),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/wayfinder-'.uniqid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    private function registerRoutes(bool $cached = false): void
    {
        Route::localized(function () {
            Route::get('about', static fn () => '')->name('about');
            Route::get('posts', [PostController::class, 'index'])->name('posts.index');
            Route::get('posts/{post}', [PostController::class, 'show'])->name('posts.show');
            Route::put('posts/{post}', [PostController::class, 'update'])->name('posts.update');
            Route::get('archive/{year}/{month?}', [PostController::class, 'archive'])->name('posts.archive');
            Route::get('login', static fn () => '')->name('login');
            Route::post('login', static fn () => '')->name('login.store');
            Route::get('login/name', static fn () => '')->name('login.name'); // Functions already have a `name`.
        });

        Route::localized(fn () => Route::get('promo', static fn () => '')->name('promo'), ['en']);
        Route::get('posts-export', static fn () => '')->name('posts.export');

        $this->generate($cached);
    }

    private function generate(bool $cached = false): void
    {
        $this->routesAreReady($cached);
        $this->artisan('wayfinder:generate', ['--path' => $this->path, '--with-form' => true])->assertOk();
    }

    /** These tests always run on GitHub, but a computer may not have Node or TypeScript. */
    private function find(string $program, string $needs): string
    {
        return (new ExecutableFinder)->find($program)
            ?? (getenv('CI') ? $this->fail($needs) : $this->markTestSkipped($needs));
    }

    /**
     * Runs JavaScript with the generated files.
     *
     * @param  list<string>  $code
     * @return list<mixed>
     */
    private function visit(?string $lang, array $code): array
    {
        $needs = 'These tests need Node 22.18 or higher.';
        $node = $this->find('node', $needs);

        // Older versions can't read TypeScript.
        if (trim((new Process([$node, '-p', '!!process.features.typescript']))->mustRun()->getOutput()) !== 'true') {
            getenv('CI') ? $this->fail($needs) : $this->markTestSkipped($needs);
        }

        $process = new Process([$node, '--no-warnings', __DIR__.'/../Fixtures/wayfinder.mjs'], input: json_encode([
            'path' => $this->path,
            'lang' => $lang,
            'code' => $code,
        ]));

        return json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    #[DataProvider('cached')]
    public function test_links_are_in_the_current_language(bool $cached): void
    {
        $this->registerRoutes($cached);

        $code = [
            "localized(await routes('about'))()",
            "localized(await routes('about')).url({ query: { page: 2 } })",
            "localized(await routes('posts')).index().url",
            "localized(await routes('posts')).show('x').url",
            "localized(await routes('posts')).show({ slug: 'x' }).url", // Uses the route key of the model.
            "localized(await routes('posts/show'))('x').url", // One route instead of the whole folder.
            "localized(await routes('posts')).update('x')",
            "localized(await routes('posts')).update.form('x')",
            "localized(await routes('posts')).update.form.put('x').action",
            "localized(await routes('posts')).show.definition.url",
            "localized(await routes('posts')).archive([2026, 12]).url",
        ];

        $this->assertSame([
            ['url' => '/nl/over-ons', 'method' => 'get'],
            '/nl/over-ons?page=2',
            '/nl/posts',
            '/nl/berichten/x',
            '/nl/berichten/x',
            '/nl/berichten/x',
            ['url' => '/nl/posts/x', 'method' => 'put'],
            ['action' => '/nl/posts/x?_method=PUT', 'method' => 'post'],
            '/nl/posts/x?_method=PUT',
            '/nl/berichten/{post}',
            '/nl/archive/2026/12',
        ], $this->visit('nl', $code));

        $this->assertSame([
            ['url' => '/about', 'method' => 'get'],
            '/about?page=2',
            '/posts',
            '/posts/x',
            '/posts/x',
            '/posts/x',
            ['url' => '/posts/x', 'method' => 'put'],
            ['action' => '/posts/x?_method=PUT', 'method' => 'post'],
            '/posts/x?_method=PUT',
            '/posts/{post}',
            '/archive/2026/12',
        ], $this->visit('en', $code));
    }

    public function test_routes_below_another_route(): void
    {
        $this->registerRoutes();

        $this->assertSame(['/nl/inloggen', '/nl/login', '/nl/login/name', '/posts-export'], $this->visit('nl', [
            "localized(await routes('login'))().url",
            "localized(await routes('login')).store().url",
            "localized(await routes('login')).name().url",
            "localized(await routes('posts')).export().url", // Not localized.
        ]));
    }

    /** Wayfinder makes a folder for each of these. */
    public function test_names_without_a_dot(): void
    {
        Route::localized(function () {
            Route::get('posts', [PostController::class, 'index'])->name('postsIndex');
            Route::get('posts/{post}', [PostController::class, 'show'])->name('posts-show');
        });
        $this->generate();

        $this->assertSame(['/nl/posts', '/nl/posts/x', '/nl/posts/x'], $this->visit('nl', [
            "localized(await routes('postsIndex'))().url",
            "localized(await routes('posts-show'))('x').url",
            "localized({ index: await routes('postsIndex'), show: await routes('posts-show') }).show('x').url",
        ]));
    }

    public function test_a_route_that_does_not_exist_in_the_current_language(): void
    {
        $this->registerRoutes();

        $code = ["localized(await routes('promo'))().url", "localized(await routes('promo')).url()", "page.lang in (await routes('promo'))"];
        $error = 'Error: This route exists in [en], but not in [nl].';

        $this->assertSame([$error, $error, false], $this->visit('nl', $code));
        $this->assertSame(['/promo', '/promo', true], $this->visit('en', $code));
        $this->assertSame('Error: This route exists in [en], but not in [undefined].', $this->visit(null, ["(page.lang = undefined, localized(await routes('promo'))())"])[0]);
    }

    public function test_links_in_another_language(): void
    {
        $this->registerRoutes();

        $this->assertSame(['/nl/berichten/x', '/nl/login', '/posts/x'], $this->visit('en', [
            "localized(await routes('posts'), 'nl').show('x').url",
            "localized(await routes('login'), 'nl').store().url",
            "localized(await routes('posts')).show('x').url",
        ]));
    }

    public function test_the_locale_can_come_from_somewhere_else(): void
    {
        $this->registerRoutes();

        $this->assertSame([['/posts/x', '/nl/berichten/x', '/fr/posts/x']], $this->visit('en', [
            "((posts) => ((show) => [show('x').url, (setLocale(() => 'nl'), show('x').url), localized(posts, 'fr').show('x').url])(localized(posts).show))(await routes('posts'))",
        ]));
    }

    public function test_there_is_no_document_on_the_server(): void
    {
        $this->registerRoutes();

        $this->assertSame([
            null,
            'Error: There is no <html lang> on the server. Call setLocale(), or pass the locale to localized().',
            '/nl/over-ons',
            '/posts-export',
            '/fr/about',
        ], $this->visit('en', [
            'void delete globalThis.document',
            "localized(await routes('about'))().url",
            "localized(await routes('about'), 'nl')().url",
            "localized(await routes('posts')).export().url", // Not localized.
            "(setLocale(() => 'fr'), localized(await routes('about'))().url)",
        ]));
    }

    /** With server-side rendering, one process renders pages in all languages. */
    public function test_the_language_is_read_for_each_link(): void
    {
        $this->registerRoutes();

        $this->assertSame([['/posts/x', '/nl/berichten/x', '/fr/posts/x']], $this->visit('en', [
            "((show) => ['en', 'nl', 'fr'].map((lang) => (page.lang = lang, show('x').url)))(localized(await routes('posts')).show)",
        ]));
    }

    public function test_locales_with_a_region_or_script(): void
    {
        config(['localization.locales' => [
            'en' => ['prefix' => null],
            'nl_BE' => ['prefix' => 'be'],
            'zh-Hans' => ['prefix' => 'zh'],
        ]]);

        Route::localized(fn () => Route::get('about', static fn () => '')->name('about'));
        Route::localized(fn () => Route::get('promo', static fn () => '')->name('promo'), ['zh-Hans']);
        $this->generate();

        $code = ["localized(await routes('about'))().url"];

        foreach (['nl-BE' => '/be/over-ons', 'nl_BE' => '/be/over-ons', 'zh-Hans' => '/zh/about', 'en' => '/about'] as $lang => $url) {
            $this->assertSame([$url], $this->visit($lang, $code), $lang);
        }

        $this->checkTypes(<<<'TS'
            import about from './routes/about'
            import promo from './routes/promo'
            import { localized } from './wayfinder/localized'

            localized(promo)()
            localized(about)().url
            localized(about, 'zh-Hans')()
            // @ts-expect-error
            localized(about)(1, 2)
            // @ts-expect-error
            localized(about, 'zh')
            TS);
    }

    public function test_domains(): void
    {
        config(['localization.locales' => [
            'en' => ['domain' => 'example.com', 'prefix' => null],
            'fr' => ['domain' => 'example.com', 'prefix' => 'fr'],
            'nl' => ['domain' => 'example.nl', 'prefix' => null],
        ]]);

        $this->registerRoutes();

        $code = ["localized(await routes('posts')).show('x').url"];
        $this->assertSame(['//example.com/posts/x'], $this->visit('en', $code));
        $this->assertSame(['//example.com/fr/posts/x'], $this->visit('fr', $code));
        $this->assertSame(['//example.nl/berichten/x'], $this->visit('nl', $code));
    }

    public function test_types(): void
    {
        $this->registerRoutes();

        $this->checkTypes(File::get(__DIR__.'/../Fixtures/wayfinder.ts'));
    }

    private function checkTypes(string $code): void
    {
        $tsc = $this->find('tsc', 'This test needs TypeScript: npm install --global typescript');
        $file = "{$this->path}/test.ts";
        File::put($file, str_replace('./generated/', './', $code));

        $process = new Process([
            $tsc, $file, '--noEmit', '--strict', '--noUncheckedIndexedAccess',
            '--target', 'es2022', '--module', 'esnext', '--moduleResolution', 'bundler', '--lib', 'es2022,dom,dom.iterable',
        ]);
        $process->run();

        $this->assertSame('', $process->getOutput());
        $this->assertTrue($process->isSuccessful());
    }

    public function test_the_helper_is_written_after_every_successful_run(): void
    {
        $this->registerRoutes();
        $file = "{$this->path}/wayfinder/localized.ts";
        $this->assertStringContainsString('const locales = ["en","nl","fr"] as const', File::get($file));

        // The same content isn't written again.
        touch($file, 1000);
        $this->generate();
        clearstatcache();
        $this->assertSame(1000, filemtime($file));

        config(['localization.locales' => ['en' => ['prefix' => null], 'de' => ['prefix' => 'de']]]);
        $this->generate();
        $this->assertStringContainsString('const locales = ["en","de"] as const', File::get($file));
    }

    public function test_the_helper_is_not_written_after_other_commands_or_errors(): void
    {
        $file = resource_path('js/wayfinder/localized.ts');
        $this->assertFileDoesNotExist($file);

        event(new CommandFinished('wayfinder:generate', new ArrayInput([]), new NullOutput, 1));
        event(new CommandFinished('route:list', new ArrayInput([]), new NullOutput, 0));

        $this->assertFileDoesNotExist($file);
    }
}
