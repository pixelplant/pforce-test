<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        config([
            'services.pixelforge.api_key' => 'pf_test',
            'services.pixelforge.webhook_secret' => TEST_WEBHOOK_SECRET,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            '*/v1/pricing' => Http::response(pixelforgePricing()),
        ]);
    })
    ->in('Feature');

// Shared fixtures and webhook-signing helpers live in tests/Helpers.php (autoloaded).
