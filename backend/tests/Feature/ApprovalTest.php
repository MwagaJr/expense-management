<?php

namespace Tests\Feature;

use App\Models\Approval;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    public function test_the_full_path_is_recorded(): void
    {
        $report = $this->approved();
        $this->assertSame('approved', $report->status->value);
        $this->pay($report, '40.00')->assertCreated();
        $this->assertSame(
            ['submitted:submitted', 'review_started:manager_review', 'approved:finance_review', 'approved:approved', 'reimbursed:reimbursed'],
            Approval::orderBy('id')->get()->map(fn ($a) => "$a->action:$a->to_status")->all());
        $this->assertSame([$this->employee->id, $this->manager->id, $this->manager->id, $this->finance->id, $this->finance->id], Approval::orderBy('id')->pluck('actor_id')->all());
    }

    public function test_nobody_approves_their_own_expenses(): void
    {
        $boss = $this->user('manager');
        $this->manager->employee->update(['manager_id' => $boss->employee->id]);
        $own = $this->submitted($this->manager->fresh()->load('employee'));
        $this->act($this->manager, $own, 'approve')->assertForbidden();

        // Finance officers cannot finance-review their own report either.
        $theirs = $this->inFinance($this->finance);
        $this->act($this->finance, $theirs, 'approve')->assertForbidden();
        $this->act($this->user('finance'), $theirs, 'approve')->assertOk();
    }

    public function test_only_the_right_person_decides_at_each_stage(): void
    {
        $report = $this->submitted();
        $this->act($this->user('manager'), $report, 'approve')->assertNotFound();
        $this->act($this->employee, $report, 'approve')->assertForbidden();
        $this->act($this->finance, $report, 'approve')->assertForbidden();
        $this->act($this->admin, $report, 'approve')->assertForbidden();
        $this->act($this->manager, $report, 'approve')->assertOk()->assertJsonPath('data.status', 'finance_review');
        $this->act($this->manager, $report, 'approve')->assertForbidden();
        $this->act($this->admin, $report, 'approve')->assertForbidden();
        $this->act($this->finance, $report, 'approve')->assertOk()->assertJsonPath('data.status', 'approved');
        $this->act($this->finance, $report, 'approve')->assertConflict();
    }

    public function test_one_person_cannot_approve_both_stages(): void
    {
        $report = $this->inFinance();
        // The approving manager moves to Finance before the report gets there.
        $this->manager->syncRoles(['finance']);
        $this->act($this->manager->fresh()->load('employee'), $report, 'approve')->assertForbidden();
    }

    public function test_rejection_needs_a_reason_and_is_final(): void
    {
        $report = $this->submitted();
        $this->act($this->manager, $report, 'reject')->assertJsonValidationErrors('comment');
        $this->act($this->manager, $report, 'reject', ['comment' => 'Not a business trip'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->act($this->employee, $report, 'submit')->assertConflict();
        $this->assertSame('Report rejected', $this->employee->notifications()->first()->data['title']);
    }

    public function test_a_correction_reopens_editing_and_restarts_approval(): void
    {
        $e = $this->expense();
        $report = $this->inFinance(null, [$e]);
        $this->act($this->finance, $report, 'request-correction', ['comment' => 'Wrong amount'])->assertOk()->assertJsonPath('data.status', 'correction_requested');

        $this->actingAs($this->employee)->putJson("/api/v1/expenses/$e->id", $this->payload(['amount' => '35.00']))->assertOk();
        $this->act($this->employee, $report, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.total', '35.00');
        $this->assertSame(2, $report->refresh()->round);
        $this->act($this->finance, $report, 'approve')->assertForbidden();
        $this->act($this->manager, $report, 'approve')->assertOk();
    }

    public function test_comments_do_not_change_the_status(): void
    {
        $report = $this->submitted();
        $this->act($this->manager, $report, 'comments', ['comment' => 'Which client?'])->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('detail.history.1.comment', 'Which client?');
        $this->act($this->user('manager'), $report, 'comments', ['comment' => 'Hi'])->assertNotFound();
    }

    public function test_the_approval_history_cannot_be_rewritten(): void
    {
        $this->submitted();
        $this->expectExceptionMessage('append-only');
        \DB::update("update approvals set comment = 'changed'");
    }
}
