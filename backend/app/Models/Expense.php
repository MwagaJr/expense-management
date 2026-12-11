<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = [
        'expense_date' => 'date:Y-m-d', 'amount' => 'decimal:2', 'tax_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:8', 'base_amount' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

    public function receipts()
    {
        return $this->hasMany(Receipt::class);
    }

    public function item()
    {
        return $this->hasOne(ExpenseReportItem::class);
    }

    /** Loads everything the API resource needs. */
    public function scopeDetailed(Builder $query): void
    {
        $query->with(['category', 'item.report', 'receipts', 'employee.user']);
    }

    /** An expense that is on no report yet is a draft. */
    public function status(): string
    {
        return $this->item?->report->status->value ?? 'draft';
    }

    public function editable(): bool
    {
        return $this->item === null || $this->item->report->status->editable();
    }

    public function visibleTo(User $user): bool
    {
        return $this->employee_id === $user->employee?->id
            || ($this->item && ExpenseReport::visibleTo($user)->whereKey($this->item->expense_report_id)->exists());
    }
}
