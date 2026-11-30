<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_one_login()
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Owner')
            ->expectsQuestion('Email', 'owner@example.com')
            ->expectsQuestion('Password', 'a-long-test-password')
            ->expectsQuestion('Password again', 'a-long-test-password')
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame('owner@example.com', $user->email);
        $this->assertTrue(Hash::check('a-long-test-password', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_it_refuses_a_second_login()
    {
        User::factory()->create();

        $this->artisan('app:create-user')->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_it_refuses_passwords_that_do_not_match()
    {
        $this->artisan('app:create-user')
            ->expectsQuestion('Name', 'Owner')
            ->expectsQuestion('Email', 'owner@example.com')
            ->expectsQuestion('Password', 'a-long-test-password')
            ->expectsQuestion('Password again', 'something-else')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
