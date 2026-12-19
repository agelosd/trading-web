<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Behind Tailscale's HTTPS the app is reached on an https address while the requests arrive as http.
 */
class HttpsAddressTest extends TestCase
{
    protected function tearDown(): void
    {
        URL::forceScheme(null);

        parent::tearDown();
    }

    public function test_links_use_https_when_the_app_address_does()
    {
        config()->set('app.url', 'https://msi.example.ts.net');
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', route('login'));
    }

    public function test_links_stay_http_on_a_plain_local_address()
    {
        config()->set('app.url', 'http://localhost:8000');
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('http://', route('login'));
    }
}
