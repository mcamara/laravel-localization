<?php

namespace Mcamara\Localization\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/** Found by its slug, without a database. */
class Page extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function resolveRouteBinding($value, $field = null): self
    {
        return new self;
    }
}
