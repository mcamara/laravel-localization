<?php

namespace Mcamara\Localization\View;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Mcamara\Localization\Localization;

/**
 * Tells search engines in which languages the current page exists.
 */
class Hreflang extends Component
{
    public function __construct(private Localization $localization) {}

    public function render(): HtmlString
    {
        $urls = $this->localization->alternates();

        // The tags are only useful when there is a choice.
        if (count($urls) < 2) {
            return new HtmlString;
        }

        $tags = [];

        foreach ($urls as $locale => $url) {
            $tags[] = $this->tag(str_replace('_', '-', $locale), $url);
        }

        if ($default = $urls[$this->localization->defaultLocale()] ?? null) {
            $tags[] = $this->tag('x-default', $default);
        }

        return new HtmlString(implode("\n", $tags));
    }

    private function tag(string $language, string $url): string
    {
        return sprintf('<link rel="alternate" hreflang="%s" href="%s">', e($language), e($url));
    }
}
