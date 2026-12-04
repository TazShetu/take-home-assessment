<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrantAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_grants_admin_by_email_in_any_case()
    {
        $user = User::factory()->create(['email' => 'reviewer@example.com']);

        $this->artisan('app:grant-admin', ['email' => ' Reviewer@Example.com '])
            ->expectsOutputToContain('reviewer@example.com is now an admin')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->is_admin);
    }

    public function test_unknown_email_fails_and_changes_nothing()
    {
        $user = User::factory()->create(['email' => 'reviewer@example.com']);

        $this->artisan('app:grant-admin', ['email' => 'nobody@example.com'])
            ->expectsOutputToContain('No user is registered with the email nobody@example.com.')
            ->assertFailed();

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_an_existing_admin_stays_admin()
    {
        User::factory()->admin()->create(['email' => 'reviewer@example.com']);

        $this->artisan('app:grant-admin', ['email' => 'reviewer@example.com'])
            ->expectsOutputToContain('already an admin')
            ->assertSuccessful();
    }

    public function test_registration_cannot_make_an_admin()
    {
        $this->post(route('register.store'), [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'is_admin' => '1',
        ]);

        $this->assertFalse(User::where('email', 'mallory@example.com')->sole()->is_admin);
    }
}
