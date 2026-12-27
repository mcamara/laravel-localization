<?php

namespace Mcamara\Localization\Exceptions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Routing\Route;
use Mcamara\Localization\Contracts\LocalizedUrlRoutable;

/**
 * The model doesn't exist in the locale of the route.
 */
class MissingLocalizedRouteKey extends UrlGenerationException
{
    public static function make(Route $route, LocalizedUrlRoutable $model, string $locale): self
    {
        $key = $model instanceof Model ? " with key [{$model->getKey()}]" : '';

        return new self(sprintf(
            'Cannot link to route [%s]: %s%s has no route key for locale [%s].', $route->getName(), $model::class, $key, $locale
        ));
    }
}
