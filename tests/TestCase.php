<?php

namespace Mcamara\Localization\Tests;

use Illuminate\Support\Facades\File;
use Mcamara\Localization\LocalizationServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [LocalizationServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app->useLangPath(__DIR__.'/lang');

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('app.locale', 'en');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('localization.locales', [
            'en' => ['name' => 'English', 'prefix' => null],
            'nl' => ['name' => 'Dutch', 'prefix' => 'nl'],
            'fr' => ['name' => 'French', 'prefix' => 'fr'],
        ]);
    }

    /** For tests that must give the same result with and without `route:cache`. */
    public static function cached(): array
    {
        return ['uncached' => [false], 'cached' => [true]];
    }

    /** What Laravel does once all routes are registered, and optionally what `route:cache` writes and loads. */
    protected function routesAreReady(bool $cached = false): void
    {
        $router = $this->app['router'];
        $routes = $router->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();

        if ($cached) {
            foreach ($routes as $route) {
                $route->prepareForSerialization();
            }

            $router->setCompiledRoutes(eval('return '.var_export($routes->compile(), true).';'));
        }
    }

    /**
     * Replaces the files in tests/lang.
     *
     * @param  array<string, array<string, string>>  $paths  locale => route name => path
     */
    protected function translate(array $paths): void
    {
        $directory = sys_get_temp_dir().'/localization-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));

        foreach ($paths as $locale => $translations) {
            File::makeDirectory("{$directory}/{$locale}", recursive: true);
            File::put("{$directory}/{$locale}/routes.php", '<?php return '.var_export($translations, true).';');
        }

        $this->app->useLangPath($directory);
    }

    /** @param array<string, string|int> $pages URL => content, or a status code */
    protected function assertPages(array $pages): void
    {
        foreach ($pages as $url => $expected) {
            $response = $this->get($url);

            is_int($expected)
                ? $this->assertSame($expected, $response->getStatusCode(), $url)
                : $this->assertSame($expected, $response->getContent(), $url);
        }
    }
}
