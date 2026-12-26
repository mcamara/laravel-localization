<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Support\Facades\Route;
use LogicException;
use Mcamara\Localization\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

/** With another name, the page would load with an empty model. */
class TranslatedPathParametersTest extends TestCase
{
    #[TestWith(['posts/{post}', 'berichten/{bericht}'])]
    #[TestWith(['posts/{post}', 'berichten'])]
    #[TestWith(['posts', 'berichten/{post}'])]
    #[TestWith(['posts/{post:slug}', 'berichten/{slug}'])]
    #[TestWith(['posts/{year}/{month}', 'berichten/{month}/{year}'])]
    public function test_a_translated_path_needs_the_same_parameters(string $path, string $translated): void
    {
        $this->translate(['nl' => ['posts.show' => $translated]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('#^The path \['.preg_quote($translated).'\] for the route \[posts.show\] in .+/nl/routes.php needs the same parameters as \[posts.*\], in the same order\.$#');

        Route::localized(fn () => Route::get($path, fn () => '')->name('posts.show'));
    }

    #[TestWith(['{category}/posts/{post}', 'in/{category}/berichten/{post}'])]
    #[TestWith(['posts/{post:slug}', 'berichten/{post}'])]
    #[TestWith(['posts/{post}', 'berichten/{post:slug}'])]
    #[TestWith(['posts/{page?}', 'berichten/{page?}'])]
    public function test_the_same_parameters_in_another_path_or_with_a_column(string $path, string $translated): void
    {
        $this->translate(['nl' => ['posts.show' => $translated]]);

        Route::localized(fn () => Route::get($path, fn () => '')->name('posts.show'));

        $this->assertNotNull(Route::getRoutes()->getByName('posts.show.nl'));
    }

    /** One domain per locale, one domain with prefixes, and a domain with its own parameter. */
    #[TestWith([['prefix' => null, 'domain' => 'site.com'], ['prefix' => null, 'domain' => 'site.nl'], null])]
    #[TestWith([['prefix' => 'en', 'domain' => 'site.be'], ['prefix' => 'nl', 'domain' => 'site.be'], null])]
    #[TestWith([['prefix' => null, 'domain' => '{shop}.com'], ['prefix' => null, 'domain' => '{shop}.nl'], null])]
    #[TestWith([['prefix' => null], ['prefix' => 'nl'], '{account}.site.com'])]
    public function test_domains(array $en, array $nl, ?string $domain): void
    {
        config(['localization.locales' => ['en' => $en, 'nl' => $nl]]);
        $this->translate(['nl' => ['posts.show' => 'berichten/{post}', 'messages.show' => 'berichten/{bericht}']]);
        $register = fn (string $name, string $path) => Route::localized(
            fn () => Route::domain($domain)->group(fn () => Route::get($path, fn () => '')->name($name))
        );

        $register('posts.show', 'posts/{post}');
        $this->assertContains('post', Route::getRoutes()->getByName('posts.show.nl')->parameterNames());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('needs the same parameters as [messages/{message}]');

        $register('messages.show', 'messages/{message}');
    }
}
