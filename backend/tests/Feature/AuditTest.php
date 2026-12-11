<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Tests\TestCase;

class AuditTest extends TestCase
{
    public function test_changes_record_who_and_what(): void
    {
        $id = $this->actingAs($this->employee)->postJson('/api/v1/expenses', $this->payload())->json('data.id');
        $this->putJson("/api/v1/expenses/$id", $this->payload(['amount' => '55.00']));
        $log = AuditLog::where(['action' => 'expense.updated', 'subject_id' => $id])->sole();
        $this->assertSame($this->employee->id, $log->user_id);
        $this->assertEquals(['40.00', '55.00'], [$log->old_values['amount'], $log->new_values['amount']]);
    }

    public function test_the_whole_lifecycle_is_audited(): void
    {
        $this->pay($this->approved(), '40.00')->assertCreated();
        foreach (['expense_report.updated', 'reimbursement.created'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'user_id' => $this->finance->id]);
        }
        $this->actingAs($this->admin)->getJson('/api/v1/audit-logs?search=reimbursement')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_passwords_never_reach_the_log(): void
    {
        $this->employee->update(['password' => 'brand-new-secret']);
        $this->assertStringNotContainsString('password', AuditLog::all()->toJson());
    }

    public function test_the_log_cannot_be_altered(): void
    {
        $this->expense();
        $this->expectExceptionMessage('append-only');
        \DB::table('audit_logs')->delete();
    }
}
