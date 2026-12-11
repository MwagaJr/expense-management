<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Exceptions\RuleViolation;
use App\Models\Adjustment;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportItem;
use App\Models\Reimbursement;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Records payments made elsewhere, and authorised changes to approved amounts. Moves no money itself. */
class Payments
{
    public function __construct(private ReportWorkflow $workflow) {}

    public function reimburse(ExpenseReport $report, User $user, array $data): Reimbursement
    {
        return DB::transaction(function () use ($report, $user, $data) {
            $r = $this->lock($report->id, $user);
            $this->ensure($r->status === ReportStatus::Approved, 'Only a fully approved report can be reimbursed.');
            $this->ensure(! $this->pendingAdjustments($r)->exists(), 'Decide the pending adjustment before paying this report.');
            $this->ensure(Money::cmp($data['amount'], $r->outstanding()) <= 0, 'The payment is more than the outstanding amount.');

            $payment = $r->reimbursements()->create([...$data, 'recorded_by' => $user->id]);
            $this->workflow->settleIfPaid($r, $user, "Payment reference {$data['payment_reference']}");

            return $payment;
        });
    }

    public function requestAdjustment(ExpenseReportItem $item, User $user, string $amount, string $reason): Adjustment
    {
        return DB::transaction(function () use ($item, $user, $amount, $reason) {
            $r = $this->lock($item->expense_report_id, $user);
            $this->ensure($r->status === ReportStatus::Approved, 'Only an approved, unpaid report can be adjusted.');
            $this->ensure(Money::cmp($amount, $item->approved_amount) !== 0, 'The new amount is the same as the current one.');
            $this->ensure(! $item->adjustments()->where('status', 'pending')->exists(), 'This expense already has a pending adjustment.');

            return $item->adjustments()->create(['old_amount' => $item->approved_amount, 'new_amount' => $amount, 'reason' => $reason, 'requested_by' => $user->id]);
        });
    }

    public function decideAdjustment(Adjustment $adjustment, User $user, bool $approve): Adjustment
    {
        return DB::transaction(function () use ($adjustment, $user, $approve) {
            $r = $this->lock($adjustment->item->expense_report_id, $user);
            $adjustment->refresh();
            $this->ensure($adjustment->status === 'pending', 'This adjustment has already been decided.');
            abort_if($adjustment->requested_by === $user->id, 403, 'You cannot authorise your own adjustment.');

            $adjustment->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $user->id, 'decided_at' => now()]);
            if ($approve) {
                $this->ensure($r->status === ReportStatus::Approved, 'This report can no longer be adjusted.');
                $adjustment->item->update(['approved_amount' => $adjustment->new_amount]);
                $this->ensure(Money::cmp($r->outstanding(), '0') >= 0, 'This would make the total less than what has been paid.');
                $this->workflow->settleIfPaid($r, $user, 'Nothing left to pay after adjustment');
            }

            return $adjustment;
        });
    }

    private function pendingAdjustments(ExpenseReport $r)
    {
        return Adjustment::where('status', 'pending')->whereHas('item', fn ($q) => $q->where('expense_report_id', $r->id));
    }

    private function lock(int $id, User $user): ExpenseReport
    {
        $r = ExpenseReport::with('employee.user')->lockForUpdate()->findOrFail($id);
        abort_if($r->employee_id === $user->employee->id, 403, 'You cannot pay or adjust your own expenses.');

        return $r;
    }

    private function ensure(bool $condition, string $message): void
    {
        $condition || throw new RuleViolation($message);
    }
}
