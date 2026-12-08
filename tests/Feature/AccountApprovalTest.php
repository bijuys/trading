<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_creates_pending_account_that_cannot_log_in(): void
    {
        $this->post('/register', [
            'name' => 'Ravi Kumar', 'email' => 'ravi@example.com',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'phone' => '9876543210', 'address' => '12 MG Road', 'city' => 'Pune',
            'postal_code' => '411001', 'state' => 'Maharashtra', 'country' => 'India', 'terms' => '1',
        ])->assertRedirect('/register/pending');

        $this->assertDatabaseHas('users', ['email' => 'ravi@example.com', 'status' => 'pending']);

        $this->post('/login', ['email' => 'ravi@example.com', 'password' => 'Secret@123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_can_approve_and_user_reaches_dashboard(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->patch("/admin/users/{$user->id}/status", ['status' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $user->fresh()->status);

        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
        $this->actingAs($user->fresh())->get('/admin')->assertForbidden();
    }
}
