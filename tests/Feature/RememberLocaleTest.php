<?php

namespace Mcamara\Localization\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Mcamara\Localization\Detection\SessionStore;
use Mcamara\Localization\Tests\Fixtures\PageController;
use Mcamara\Localization\Tests\TestCase;

class RememberLocaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function () {
            Route::localized(fn () => Route::get('about', [PageController::class, 'index'])->name('about'));
            Route::get('plain', [PageController::class, 'plain'])->name('plain');
        });
        Route::localized(fn () => Route::get('stateless', [PageController::class, 'index'])->name('stateless'));
        $this->routesAreReady();
    }

    public function test_the_locale_of_the_page_is_saved(): void
    {
        $response = $this->get('/nl/over-ons')->assertSessionHas('locale', 'nl');

        // Not encrypted, and valid for a long time.
        $cookie = $response->getCookie('locale', decrypt: false);
        $this->assertSame('nl', $cookie->getValue());
        $this->assertGreaterThan(now()->addDays(300)->timestamp, $cookie->getExpiresTime());
    }

    public function test_nothing_is_written_if_it_did_not_change(): void
    {
        $this->withUnencryptedCookie('locale', 'nl')->get('/nl/over-ons')->assertCookieMissing('locale');
        $this->get('/plain')->assertCookieMissing('locale');
    }

    public function test_pages_loaded_in_advance_do_not_change_it(): void
    {
        foreach (['Purpose', 'Sec-Purpose'] as $header) {
            $this->get('/nl/over-ons', [$header => 'prefetch'])->assertOk()->assertCookieMissing('locale')->assertSessionMissing('locale');
        }
    }

    public function test_a_route_without_a_session_works(): void
    {
        $this->assertPages(['/nl/stateless' => 'stateless nl']);
    }

    public function test_the_list_can_be_changed(): void
    {
        config(['localization.remember' => [SessionStore::class]]);
        $this->get('/nl/over-ons')->assertSessionHas('locale', 'nl')->assertCookieMissing('locale');

        $this->flushSession();
        config(['localization.remember' => []]);
        $this->get('/nl/over-ons')->assertSessionMissing('locale')->assertCookieMissing('locale');
    }
}
