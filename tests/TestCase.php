<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests check the page data, not the rendered HTML; without this a running `composer dev` is asked to render.
        config()->set('inertia.ssr.enabled', false);

        // No test may reach a real engine: every engine answer must be faked.
        Http::preventStrayRequests();

        // Nor the engine's real database: tests that need one create a throwaway database (ThrowawayTradeDatabase).
        config()->set('database.connections.trade.host', '127.0.0.1');
        config()->set('database.connections.trade.port', '1');
        config()->set('database.connections.trade.database', 'no_trade_database_in_tests');
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
