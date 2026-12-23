<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_start_page_leads_to_the_overview()
    {
        $this->get(route('home'))->assertRedirect(route('dashboard'));
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        Http::fake(['*' => Http::failedConnection()]);
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_every_menu_page_needs_a_login_and_renders()
    {
        $pages = ['instances', 'positions', 'orders', 'history', 'history.fills'];
        Http::fake(['*' => Http::failedConnection()]);

        foreach ($pages as $page) {
            $this->get(route($page))->assertRedirect(route('login'));
        }

        $this->actingAs(User::factory()->create());

        foreach ($pages as $page) {
            $this->get(route($page))->assertOk();
        }
    }
}
