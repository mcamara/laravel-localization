<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Contracts\Cookie\QueueingFactory;
use Illuminate\Http\Request;
use Mcamara\Localization\Contracts\RemembersLocale;

/**
 * The cookie is not encrypted, so that JavaScript servers and caches can read it too.
 */
class CookieStore implements RemembersLocale
{
    public const NAME = 'locale';

    public function __construct(private QueueingFactory $cookies) {}

    public function remember(Request $request, string $locale): void
    {
        if ($request->cookie(self::NAME) !== $locale) {
            $this->cookies->queue($this->cookies->forever(self::NAME, $locale));
        }
    }
}
