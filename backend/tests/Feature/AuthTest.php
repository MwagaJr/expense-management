<?php

namespace Tests\Feature;

use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_sign_in_returns_role_and_permissions(): void
    {
        $this->withHeader('Referer', 'http://localhost')->postJson('/api/v1/login', ['email' => $this->manager->email, 'password' => 'password-123'])
            ->assertOk()->assertJsonPath('data.role', 'manager')->assertJsonFragment(['reports.approve']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $this->manager->id]);
    }

    public function test_wrong_password_is_refused_and_recorded(): void
    {
        $this->postJson('/api/v1/login', ['email' => $this->manager->email, 'password' => 'nope'])->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed', 'user_id' => $this->manager->id]);
    }

    public function test_guests_and_deactivated_users_are_kept_out(): void
    {
        $this->getJson('/api/v1/expenses')->assertUnauthorized();
        $this->employee->update(['is_active' => false]);
        $this->actingAs($this->employee)->getJson('/api/v1/expenses')->assertUnauthorized();
    }

    public function test_repeated_failures_are_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', ['email' => 'x@example.com', 'password' => 'nope']);
        }
        $this->postJson('/api/v1/login', ['email' => 'x@example.com', 'password' => 'nope'])->assertTooManyRequests();
    }
}
