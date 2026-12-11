<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Exceptions\RuleViolation;
use App\Models\ExpenseReport;
use App\Models\User;
use App\Notifications\ReportNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The only code that changes a report's status:
 * Draft → Submitted → Manager review → Finance review → Approved → Reimbursed.
 *
 * Each step locks the report row first, so two people (or a double click) cannot both act on it.
 */
class ReportWorkflow
{
    public function __construct(private PolicyChecker $policy, private ExchangeRates $rates) {}

    public function submit(ExpenseReport $report, User $user, bool $acknowledged): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user, $acknowledged) {
            $this->ensure($r->employee_id === $user->employee->id, 'Only the owner can submit this report.');
            $this->ensure($r->status->editable(), 'This report has already been submitted.');
            $this->ensure($r->items()->exists(), 'Add at least one expense before submitting.');

            $approver = $user->employee->manager()->with('user')->first();
            $this->ensure($approver?->user->is_active && $approver->user->can('reports.approve'),
                'You have no manager who can approve this. Ask an administrator to assign one.');

            // Freeze the amounts at the exchange rates in force on each expense date.
            foreach ($r->items()->with('expense')->get() as $item) {
                $item->expense->update($this->rates->convert($item->expense->amount, $item->expense->currency, $item->expense->expense_date->toDateString()));
                $item->update(['approved_amount' => $item->expense->base_amount]);
            }

            $flags = $this->policy->check($r->unsetRelations());
            if ($blocked = array_values(array_filter($flags, fn ($f) => $f['severity'] === 'block'))) {
                throw new RuleViolation('This report breaks a spending limit and cannot be submitted.', 'policy_blocked', $blocked);
            }
            if ($flags !== [] && ! $acknowledged) {
                throw new RuleViolation('Check these warnings before submitting.', 'policy_warnings', $flags);
            }

            $r->fill(['round' => $r->round + 1, 'approver_id' => $approver->id, 'policy_flags' => $flags, 'submitted_at' => now()]);
            $this->move($r, $user, 'employee', 'submitted', ReportStatus::Submitted);
            $approver->user->notify(new ReportNotification($r, 'Report to review', "$user->name submitted $r->number, “{$r->title}”."));
        });
    }

    /** Takes a submitted report back, until the manager starts reviewing it. */
    public function recall(ExpenseReport $report, User $user): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user) {
            $this->ensure($r->employee_id === $user->employee->id, 'Only the owner can recall this report.');
            $this->ensure($r->status === ReportStatus::Submitted, 'A report can only be recalled before its review starts.');
            $this->move($r, $user, 'employee', 'recalled', ReportStatus::Draft);
        });
    }

    public function startReview(ExpenseReport $report, User $user): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user) {
            $this->ensure($r->status === ReportStatus::Submitted, 'This report is not waiting for a manager to start.');
            $this->ensureMayDecide($r, $user);
            $this->move($r, $user, 'manager', 'review_started', ReportStatus::ManagerReview);
        });
    }

    public function approve(ExpenseReport $report, User $user, ?string $comment): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user, $comment) {
            $stage = $this->enterStage($r, $user);
            if ($stage === 'manager') {
                $this->move($r, $user, $stage, 'approved', ReportStatus::FinanceReview, $comment);
                $this->notifyOwner($r, 'Approved by your manager', "$r->number is now with Finance.");
                Notification::send(
                    User::permission('reports.finance-review')->where('is_active', true)->whereNotIn('id', [$user->id, $r->employee->user_id])->get(),
                    new ReportNotification($r, 'Report to review', "$r->number, “{$r->title}”, is ready for Finance."));
            } else {
                $r->approved_at = now();
                $this->move($r, $user, $stage, 'approved', ReportStatus::Approved, $comment);
                $this->notifyOwner($r, 'Report approved', "$r->number is approved and waiting for payment.");
            }
        });
    }

    public function reject(ExpenseReport $report, User $user, string $comment): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user, $comment) {
            $this->move($r, $user, $this->enterStage($r, $user), 'rejected', ReportStatus::Rejected, $comment);
            $this->notifyOwner($r, 'Report rejected', "$user->name rejected $r->number: $comment");
        });
    }

    public function requestCorrection(ExpenseReport $report, User $user, string $comment): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user, $comment) {
            $this->move($r, $user, $this->enterStage($r, $user), 'correction_requested', ReportStatus::CorrectionRequested, $comment);
            $this->notifyOwner($r, 'Correction requested', "$user->name returned $r->number: $comment");
        });
    }

    public function comment(ExpenseReport $report, User $user, string $comment): ExpenseReport
    {
        return $this->locked($report, function (ExpenseReport $r) use ($user, $comment) {
            $stage = match (true) {
                $r->employee_id === $user->employee->id => 'employee',
                $user->can('reports.view-all') => 'finance',
                default => 'manager',
            };
            $this->record($r, $user, $stage, 'commented', $r->status, $comment);
            $to = $stage === 'employee' ? $r->approver?->user : $r->employee->user;
            $to?->notify(new ReportNotification($r, 'New comment', "$user->name on $r->number: ".str($comment)->limit(120)));
        });
    }

    /** Closes an approved report once nothing is left to pay. The caller must hold the row lock. */
    public function settleIfPaid(ExpenseReport $r, User $user, ?string $comment = null): void
    {
        if ($r->status === ReportStatus::Approved && bccomp($r->outstanding(), '0', 2) === 0) {
            $this->move($r, $user, 'finance', 'reimbursed', ReportStatus::Reimbursed, $comment);
            $this->notifyOwner($r, 'Report reimbursed', "$r->number has been paid in full.");
        }
    }

    public function mayDecide(ExpenseReport $r, User $user): bool
    {
        return ExpenseReport::awaiting($user)->whereKey($r->id)->exists();
    }

    /** Checks authority and returns the stage, first marking the manager's review as started. */
    private function enterStage(ExpenseReport $r, User $user): string
    {
        $this->ensure($r->status->awaitingManager() || $r->status === ReportStatus::FinanceReview, 'This report is not awaiting a decision.');
        $this->ensureMayDecide($r, $user);
        if ($r->status === ReportStatus::Submitted) {
            $this->move($r, $user, 'manager', 'review_started', ReportStatus::ManagerReview);
        }

        return $r->status === ReportStatus::FinanceReview ? 'finance' : 'manager';
    }

    private function ensureMayDecide(ExpenseReport $r, User $user): void
    {
        abort_if($r->employee_id === $user->employee->id, 403, 'You cannot approve your own expenses.');
        abort_unless($this->mayDecide($r, $user), 403, 'This report is not yours to decide.');
    }

    private function move(ExpenseReport $r, User $user, string $stage, string $action, ReportStatus $to, ?string $comment = null): void
    {
        $from = $r->status;
        $r->status = $to;
        $r->save();
        $this->record($r, $user, $stage, $action, $from, $comment);
    }

    private function record(ExpenseReport $r, User $user, string $stage, string $action, ReportStatus $from, ?string $comment): void
    {
        $r->approvals()->create([
            'actor_id' => $user->id, 'round' => $r->round, 'stage' => $stage, 'action' => $action,
            'from_status' => $from->value, 'to_status' => $r->status->value, 'comment' => $comment, 'created_at' => now(),
        ]);
    }

    private function notifyOwner(ExpenseReport $r, string $title, string $body): void
    {
        $r->loadMissing('employee.user')->employee->user->notify(new ReportNotification($r, $title, str($body)->limit(200)));
    }

    private function locked(ExpenseReport $report, callable $step): ExpenseReport
    {
        return DB::transaction(function () use ($report, $step) {
            $locked = ExpenseReport::with(['employee.user', 'approver.user'])->lockForUpdate()->findOrFail($report->id);
            $step($locked);

            return $locked;
        });
    }

    private function ensure(bool $condition, string $message): void
    {
        $condition || throw new RuleViolation($message);
    }
}
