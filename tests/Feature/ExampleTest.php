<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_start_page_leads_to_the_overview()
    {
        $response = $this->get(route('home'));

        $response->assertRedirect(route('dashboard'));
    }
}
