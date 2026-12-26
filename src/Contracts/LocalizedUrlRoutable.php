<?php

namespace Mcamara\Localization\Contracts;

/**
 * For models, or any other class, with a different slug per locale.
 */
interface LocalizedUrlRoutable
{
    /**
     * The value for the URL in the given locale, or null if the model doesn't exist in that locale.
     * No return type, so that models written for version 2 still fit.
     *
     * @return mixed
     */
    public function getLocalizedRouteKey(string $locale);
}
