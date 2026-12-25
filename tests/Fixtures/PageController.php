<?php

namespace Mcamara\Localization\Tests\Fixtures;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;

/** Every page shows its route name, the locale and one value. */
class PageController extends Controller
{
    public function index(): string
    {
        return $this->line();
    }

    public function plain(): string
    {
        return $this->line();
    }

    public function promo(): string
    {
        return $this->line();
    }

    public function show(string $id): string
    {
        return $this->line($id);
    }

    public function post(Post $post): string
    {
        return $this->line($post->title);
    }

    /** @return array<string, bool> */
    public function routeChecks(): array
    {
        $names = ['products', 'products.*', 'products.show'];

        return array_combine($names, array_map(fn (string $name) => Route::is($name) && request()->routeIs($name) && Route::currentRouteNamed($name), $names));
    }

    private function line(string $value = ''): string
    {
        return trim(request()->route()->getName().' '.app()->getLocale().' '.$value);
    }
}
