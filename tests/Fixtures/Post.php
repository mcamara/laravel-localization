<?php

namespace Mcamara\Localization\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;

class Post extends Model implements LocalizedUrlRoutable
{
    protected $guarded = [];

    protected $casts = ['slugs' => 'array'];

    public function getRouteKey(): mixed
    {
        return $this->slugs[app()->getLocale()] ?? null;
    }

    /** Written as in version 2, without types. */
    public function getLocalizedRouteKey($locale)
    {
        return $this->slugs[$locale] ?? null;
    }

    /** Shows which locale and column were used, without a database. */
    public function resolveRouteBinding($value, $field = null): self
    {
        return new self(['title' => app()->getLocale().':'.($field ?? 'slug')."={$value}"]);
    }
}
