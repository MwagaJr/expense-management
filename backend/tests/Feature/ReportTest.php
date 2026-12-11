<?php

namespace Tests\Feature;

use App\Models\SpendingLimit;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private function body(array $ids): array
    {
        return ['title' => 'Trip', 'description' => 'Client trip', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'expense_ids' => $ids];
    }

    public function test_expenses_are_grouped_and_totalled(): void
    {
        [$a, $b] = [$this->expense(['amount' => '10.10']), $this->expense(['amount' => '20.20'])];
        $id = $this->actingAs($this->employee)->postJson('/api/v1/reports', $this->body([$a->id, $b->id]))->assertCreated()->assertJsonPath('data.total', '30.30')->json('data.id');
        $this->putJson("/api/v1/reports/$id", $this->body([$b->id]))->assertOk()->assertJsonPath('data.total', '20.20');
        $this->deleteJson("/api/v1/reports/$id")->assertNoContent();
        $this->assertModelExists($b);
    }

    public function test_an_expense_can_be_claimed_only_once(): void
    {
        $e = $this->expense();
        $this->draft(null, [$e]);
        $this->actingAs($this->employee)->postJson('/api/v1/reports', $this->body([$e->id]))->assertConflict();
    }

    public function test_somebody_elses_expense_cannot_be_claimed(): void
    {
        $e = $this->expense([], $this->finance);
        $this->actingAs($this->employee)->postJson('/api/v1/reports', $this->body([$e->id]))->assertConflict();
    }

    public function test_a_report_is_submitted_once_and_reaches_the_manager(): void
    {
        $report = $this->draft();
        $this->act($this->employee, $report, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->act($this->employee, $report, 'submit')->assertConflict();
        $this->assertSame(1, $this->manager->notifications()->count());
        $this->actingAs($this->manager)->getJson('/api/v1/reports?scope=awaiting')->assertJsonCount(1, 'data');
    }

    public function test_an_empty_report_or_one_without_a_manager_cannot_be_submitted(): void
    {
        $this->act($this->employee, $this->draft(null, []), 'submit')->assertConflict();
        $this->act($this->manager, $this->draft($this->manager), 'submit')->assertConflict();
    }

    public function test_a_submitted_report_cannot_be_edited_or_deleted_but_can_be_recalled(): void
    {
        $report = $this->submitted();
        $this->actingAs($this->employee)->putJson("/api/v1/reports/$report->id", $this->body([]))->assertConflict();
        $this->deleteJson("/api/v1/reports/$report->id")->assertConflict();
        $this->act($this->employee, $report, 'recall')->assertOk()->assertJsonPath('data.status', 'draft');
        $this->actingAs($this->manager)->getJson("/api/v1/reports/$report->id")->assertNotFound();
        // Already part of the record, so it can be edited but not erased.
        $this->actingAs($this->employee)->deleteJson("/api/v1/reports/$report->id")->assertConflict();

        $this->act($this->employee, $report, 'submit')->assertOk();
        $this->act($this->manager, $report, 'start-review')->assertOk()->assertJsonPath('data.status', 'manager_review');
        $this->act($this->employee, $report, 'recall')->assertConflict();
    }

    public function test_likely_duplicates_must_be_acknowledged(): void
    {
        $this->submitted(null, [$this->expense(['merchant' => 'City Cab', 'amount' => '12.00'])]);
        $again = $this->draft(null, [$this->expense(['merchant' => 'CITY CAB', 'amount' => '12.00'])]);
        $this->act($this->employee, $again, 'submit')->assertConflict()->assertJsonPath('code', 'policy_warnings')->assertJsonPath('details.0.code', 'possible_duplicate');
        $this->act($this->employee, $again, 'submit', ['acknowledge_warnings' => true])->assertOk()->assertJsonPath('data.flags.0.code', 'possible_duplicate');
    }

    public function test_missing_receipts_and_dates_outside_the_period_are_flagged(): void
    {
        $this->category()->update(['receipt_required_above' => '30']);
        $report = $this->draft(null, [$this->expense(['expense_date' => '2026-10-01'])]);
        $codes = array_column($this->act($this->employee, $report, 'submit')->json('details'), 'code');
        $this->assertEqualsCanonicalizing(['receipt_missing', 'outside_period'], $codes);
    }

    public function test_a_blocking_limit_stops_submission_and_a_warning_limit_does_not(): void
    {
        $limit = SpendingLimit::create(['category_id' => $this->category()->id, 'period' => 'expense', 'amount' => '39.99', 'enforcement' => 'block']);
        $report = $this->draft();
        $this->act($this->employee, $report, 'submit', ['acknowledge_warnings' => true])->assertConflict()->assertJsonPath('code', 'policy_blocked');
        $limit->update(['enforcement' => 'warn']);
        $this->act($this->employee, $report, 'submit', ['acknowledge_warnings' => true])->assertOk();
    }

    public function test_a_monthly_limit_counts_earlier_reports_but_not_rejected_ones(): void
    {
        SpendingLimit::create(['period' => 'monthly', 'amount' => '70', 'enforcement' => 'block']);
        $first = $this->submitted();
        $second = $this->draft();
        $this->act($this->employee, $second, 'submit')->assertConflict()->assertJsonPath('code', 'policy_blocked');
        $this->act($this->manager, $first, 'reject', ['comment' => 'No'])->assertOk();
        $this->act($this->employee, $second, 'submit')->assertOk();
    }
}
