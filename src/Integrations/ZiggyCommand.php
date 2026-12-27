<?php

namespace Mcamara\Localization\Integrations;

use Mcamara\Localization\Localization;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Tighten\Ziggy\CommandRouteGenerator;

/**
 * Ziggy's `ziggy:generate`. A file has no current locale, so it has every route once: in the default locale, or in
 * another one if the page doesn't exist there. That way the TypeScript file knows every name.
 *
 * @internal
 */
class ZiggyCommand extends CommandRouteGenerator
{
    public function run(InputInterface $input, OutputInterface $output): int
    {
        [$routes, $elsewhere] = Ziggy::routes();

        $result = Ziggy::using(Ziggy::describe($routes + $elsewhere), fn () => parent::run($input, $output));

        if (count(app(Localization::class)->locales()) > 1 && ! $this->option('types-only')) {
            $this->warn('This file only has the links of one locale. Use @routes on a multilingual site, and --types-only for TypeScript.');
        }

        return $result;
    }
}
