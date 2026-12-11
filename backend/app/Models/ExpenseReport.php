<?php

namespace App\Models;

use App\Enums\ReportStatus;
use App\Models\Concerns\Audited;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExpenseReport extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = [
        'status' => ReportStatus::class, 'period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d',
        'policy_flags' => 'array', 'submitted_at' => 'datetime', 'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(fn (self $r) => $r->updateQuietly(['number' => sprintf('ER-%05d', $r->id)]));
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approver_id');
    }

    public function items()
    {
        return $this->hasMany(ExpenseReportItem::class);
    }

    public function approvals()
    {
        return $this->hasMany(Approval::class);
    }

    public function reimbursements()
    {
        return $this->hasMany(Reimbursement::class);
    }

    public function scopeWithTotals(Builder $query): void
    {
        $query->withSum('items as total', 'approved_amount')->withSum('reimbursements as paid', 'amount')->withCount('items');
    }

    /** Own reports, plus submitted ones that are routed to this person or that their role may see. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('expense_reports.employee_id', $user->employee->id)
            ->orWhere(fn ($q) => $q->where('expense_reports.status', '<>', 'draft')
                ->when(! $user->can('reports.view-all'), fn ($q) => $q->where('expense_reports.approver_id', $user->employee->id))));
    }

    /** Reports this person can decide on right now. */
    public function scopeAwaiting(Builder $query, User $user): void
    {
        $query->where('expense_reports.employee_id', '<>', $user->employee->id)->where(function ($q) use ($user) {
            $q->whereRaw('false');
            if ($user->can('reports.approve')) {
                $q->orWhere(fn ($q) => $q->whereIn('expense_reports.status', ['submitted', 'manager_review'])->where('approver_id', $user->employee->id));
            }
            if ($user->can('reports.finance-review')) {
                $q->orWhere(fn ($q) => $q->where('expense_reports.status', 'finance_review')
                    ->whereDoesntHave('approvals', fn ($a) => $a->where(['stage' => 'manager', 'action' => 'approved', 'actor_id' => $user->id])->whereColumn('approvals.round', 'expense_reports.round')));
            }
        });
    }

    public function payable(): string
    {
        return Money::add((string) ($this->items()->sum('approved_amount') ?: '0'));
    }

    public function outstanding(): string
    {
        return Money::sub($this->payable(), (string) ($this->reimbursements()->sum('amount') ?: '0'));
    }
}
