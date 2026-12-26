<?php

namespace Mcamara\Localization\Tests\Fixtures;

use Livewire\Attributes\Layout;
use Livewire\Component;
use Mcamara\Localization\Facades\Localization;

/** Shows everything that depends on the locale. */
#[Layout('layout')]
class PostComponent extends Component
{
    public string $name = '';

    public function save(): void
    {
        $this->validate(['name' => 'required'], ['required' => 'Required in '.app()->getLocale()]);
    }

    public function leave(): void
    {
        $this->redirectRoute('about');
    }

    public function render(): string
    {
        $result = json_encode([
            'locale' => app()->getLocale(),
            'default' => Localization::defaultLocale(),
            'about' => route('about', absolute: false),
            'alternates' => Localization::alternates(),
        ], JSON_UNESCAPED_SLASHES);

        return "<div><script>{$result}</script> @error('name') <b>{{ \$message }}</b> @enderror</div>";
    }
}
