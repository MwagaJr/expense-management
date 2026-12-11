<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    #[DataProvider('endpoints')]
    public function test_each_role_reaches_only_its_own_endpoints(string $path, array $allowed): void
    {
        foreach (['employee', 'manager', 'finance', 'admin'] as $role) {
            $status = $this->actingAs($this->$role)->getJson("/api/v1/$path")->getStatusCode();
            $this->assertSame(in_array($role, $allowed, true) ? 200 : 403, $status, "$role on $path");
        }
    }

    public static function endpoints(): array
    {
        $range = 'from=2026-01-01&to=2026-12-31';

        return [
            ['dashboard', ['employee', 'manager', 'finance', 'admin']], ['users', ['admin']], ['settings', ['admin']], ['audit-logs', ['admin']],
            ['reimbursements', ['finance']], ['adjustments', ['finance', 'admin']],
            ["financial-reports/monthly?$range", ['manager', 'finance', 'admin']], ["financial-reports/monthly/export?format=xlsx&$range", ['manager', 'finance', 'admin']],
        ];
    }

    public function test_writes_are_guarded_too(): void
    {
        foreach ([$this->employee, $this->manager] as $user) {
            $this->actingAs($user);
            $this->postJson('/api/v1/exchange-rates', [])->assertForbidden();
            $this->postJson('/api/v1/users', [])->assertForbidden();
            $this->postJson('/api/v1/settings/categories', [])->assertForbidden();
            $this->postJson('/api/v1/settings/limits', [])->assertForbidden();
        }
    }

    public function test_reports_are_visible_to_the_right_people(): void
    {
        $report = $this->submitted();
        foreach ([$this->employee, $this->manager, $this->finance, $this->admin] as $user) {
            $this->actingAs($user)->getJson("/api/v1/reports/$report->id")->assertOk();
        }
        foreach ([$this->user('employee', $this->manager), $this->user('manager')] as $stranger) {
            $this->actingAs($stranger)->getJson("/api/v1/reports/$report->id")->assertNotFound();
        }
    }

    public function test_admin_creates_a_user_and_cannot_lock_themselves_out(): void
    {
        $body = ['name' => 'New Person', 'email' => 'new@example.com', 'password' => 'long-password', 'role' => 'employee', 'employee_number' => 'N1', 'department_id' => $this->admin->employee->department_id, 'manager_id' => $this->manager->employee->id];
        $this->actingAs($this->admin)->postJson('/api/v1/users', $body)->assertCreated()->assertJsonPath('data.role', 'employee');
        $this->postJson('/api/v1/users', [...$body, 'email' => 'b@example.com', 'employee_number' => 'N2', 'manager_id' => $this->employee->employee->id])->assertJsonValidationErrors('manager_id');
        $self = ['name' => 'A', 'email' => $this->admin->email, 'role' => 'employee', 'employee_number' => $this->admin->employee->employee_number, 'department_id' => $this->admin->employee->department_id];
        $this->patchJson("/api/v1/users/{$this->admin->id}", $self)->assertJsonValidationErrors('role');
    }

    public function test_a_manager_with_a_team_cannot_be_removed_and_reassignment_moves_reports(): void
    {
        $report = $this->submitted();
        $other = $this->user('manager');
        $body = fn ($u, $extra) => ['name' => $u->name, 'email' => $u->email, 'role' => $u->roles->first()->name, 'employee_number' => $u->employee->employee_number, 'department_id' => $u->employee->department_id, 'manager_id' => $u->employee->manager_id, ...$extra];
        $this->actingAs($this->admin)->patchJson("/api/v1/users/{$this->manager->id}", $body($this->manager, ['is_active' => false]))->assertJsonValidationErrors('role');
        $this->patchJson("/api/v1/users/{$this->employee->id}", $body($this->employee, ['manager_id' => $other->employee->id]))->assertOk();
        $this->act($other, $report, 'approve')->assertOk();
    }
}
