<?php

namespace Mcamara\Localization\Detection;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * Runs the "detect" and "remember" lists of the config.
 *
 * @internal
 */
class VisitorLocale
{
    public function __construct(
        private Container $container,
        private Repository $config,
    ) {}

    /**
     * The given locales, with the ones the visitor prefers first.
     *
     * @param  list<string>  $locales
     * @return list<string>
     */
    public function sort(Request $request, array $locales, ?string $default): array
    {
        $preferred = [];

        foreach ($this->config->get('localization.detect', []) as $detector) {
            foreach ((array) $this->container->make($detector)->detect($request) as $language) {
                $preferred[] = $this->match($language, $locales);
            }
        }

        if (in_array($default, $locales, true)) {
            $preferred[] = $default;
        }

        return array_values(array_unique(array_filter([...$preferred, ...$locales])));
    }

    public function remember(Request $request, string $locale): void
    {
        // The browser loads a page in advance, for example when the mouse is on the language switcher.
        if ($request->prefetch()) {
            return;
        }

        foreach ($this->config->get('localization.remember', []) as $store) {
            $this->container->make($store)->remember($request, $locale);
        }
    }

    /**
     * `nl-BE` is `nl_BE` if that exists, otherwise `nl`, otherwise another kind of Dutch.
     */
    private function match(string $language, array $locales): ?string
    {
        $normalize = fn (string $locale) => strtolower(str_replace('-', '_', $locale));
        $base = fn (string $locale) => explode('_', $normalize($locale))[0];

        foreach ([[$normalize, $normalize], [$base, $normalize], [$base, $base]] as [$wanted, $available]) {
            foreach ($locales as $locale) {
                if ($wanted($language) === $available($locale)) {
                    return $locale;
                }
            }
        }

        return null;
    }
}
