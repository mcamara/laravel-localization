<?php

namespace Mcamara\Localization\Tests\Fixtures;

/** `$article->slug` is the slug in the current locale or else in English, as with Spatie's packages. */
class Article extends Post
{
    public function getSlugAttribute(): string
    {
        return $this->slugs[app()->getLocale()] ?? $this->slugs['en'] ?? '';
    }
}
