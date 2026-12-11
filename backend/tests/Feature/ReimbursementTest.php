<?php

namespace Tests\Feature;

use App\Models\Adjustment;
use App\Models\Reimbursement;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class ReimbursementTest extends TestCase
{
    public function test_payment_happens_only_after_final_approval(): void
    {
        foreach ([$this->submitted(), $this->inFinance()] as $report) {
            $this->pay($report, '40.00')->assertConflict();
        }
        $this->assertSame(0, Reimbursement::count());
    }

    public function test_the_database_itself_refuses_early_or_excess_payment(): void
    {
        $insert = fn ($id, $amount) => \DB::transaction(fn () => \DB::table('reimbursements')->insert(['expense_report_id' => $id, 'amount' => $amount, 'method' => 'cash', 'payment_reference' => uniqid(), 'paid_on' => '2026-12-01', 'recorded_by' => $this->finance->id]));
        foreach ([[$this->inFinance()->id, 1, 'only approved'], [$this->approved()->id, 41, 'exceeds']] as [$id, $amount, $message]) {
            try {
                $insert($id, $amount);
                $this->fail('accepted');
            } catch (QueryException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_partial_payments_add_up_to_reimbursed(): void
    {
        $report = $this->approved();
        $this->pay($report, '40.01')->assertConflict();
        $this->pay($report, '15.00', 'A')->assertCreated();
        $this->actingAs($this->employee)->getJson("/api/v1/reports/$report->id")->assertJsonPath('data.status', 'approved')->assertJsonPath('data.outstanding', '25.00');
        $this->pay($report, '25.00', 'B')->assertCreated();
        $this->assertSame('reimbursed', $report->refresh()->status->value);
        $this->pay($report, '1.00', 'C')->assertConflict();
    }

    public function test_a_payment_reference_is_used_once(): void
    {
        $report = $this->approved();
        $this->pay($report, '10.00', 'SAME')->assertCreated();
        $this->pay($report, '10.00', 'SAME')->assertJsonValidationErrors('payment_reference');
    }

    public function test_only_finance_pays_and_never_themselves(): void
    {
        $report = $this->approved();
        foreach ([$this->employee, $this->manager, $this->admin] as $user) {
            $this->pay($report, '40.00', 'X', $user)->assertForbidden();
        }
        $other = $this->user('finance');
        $own = $this->inFinance($this->finance);
        $this->act($other, $own, 'approve')->assertOk();
        $this->pay($own, '40.00', 'Y')->assertForbidden();
        $this->pay($own, '40.00', 'Y', $other)->assertCreated();
    }

    public function test_an_approved_amount_changes_only_through_an_authorised_adjustment(): void
    {
        $report = $this->approved();
        $item = $report->items()->first();
        $ask = fn ($user, $amount) => $this->actingAs($user)->postJson("/api/v1/report-items/$item->id/adjustments", ['new_amount' => $amount, 'reason' => 'Tip not allowed']);

        $ask($this->employee, '30.00')->assertForbidden();
        $id = $ask($this->finance, '30.00')->assertCreated()->json('data.id');
        $ask($this->finance, '20.00')->assertConflict();
        $this->pay($report, '10.00')->assertConflict(); // not while undecided
        $this->actingAs($this->finance)->postJson("/api/v1/adjustments/$id/decide", ['approve' => true])->assertForbidden();
        $this->assertSame('40.00', $item->refresh()->approved_amount);

        $this->actingAs($this->admin)->postJson("/api/v1/adjustments/$id/decide", ['approve' => true])->assertOk();
        $this->assertSame('30.00', $item->refresh()->approved_amount);
        $this->postJson("/api/v1/adjustments/$id/decide", ['approve' => true])->assertConflict();
        $this->pay($report, '30.00')->assertCreated();
        $this->assertSame('reimbursed', $report->refresh()->status->value);
    }

    public function test_an_adjustment_cannot_go_below_what_was_paid(): void
    {
        $report = $this->approved();
        $this->pay($report, '35.00')->assertCreated();
        $a = Adjustment::create(['expense_report_item_id' => $report->items()->first()->id, 'old_amount' => '40.00', 'new_amount' => '30.00', 'reason' => 'x', 'requested_by' => $this->finance->id]);
        $this->actingAs($this->admin)->postJson("/api/v1/adjustments/$a->id/decide", ['approve' => true])->assertConflict();
        $this->assertSame('pending', $a->refresh()->status);
    }
}
