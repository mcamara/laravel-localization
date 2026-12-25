<?php

namespace Mcamara\Localization\Tests;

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
