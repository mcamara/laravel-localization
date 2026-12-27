<?php

namespace Mcamara\Localization\Tests\Fixtures;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements HasLocalePreference
{
    protected $guarded = [];

    public function preferredLocale(): ?string
    {
        return $this->locale;
    }
}
