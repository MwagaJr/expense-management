<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseReport;
use App\Models\SpendingLimit;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Compares a report with company policy. Warnings are shown to approvers; blocks stop submission. */
class PolicyChecker
{
    /** @return list<array{code: string, severity: string, message: string, expense_id: ?int}> */
    public function check(ExpenseReport $report): array
    {
        $report->loadMissing(['employee', 'items.expense.category', 'items.expense.receipts']);
        $expenses = $report->items->pluck('expense');
        $flags = [];

        foreach ($expenses as $e) {
            $above = $e->category->receipt_required_above;
            if ($above !== null && Money::cmp($e->base_amount, $above) > 0 && $e->receipts->isEmpty()) {
                $flags[] = $this->flag('receipt_missing', 'warn', "$e->merchant: no receipt. {$e->category->name} needs one above ".$this->money($above).'.', $e);
            }
            if (! $e->expense_date->between($report->period_start, $report->period_end)) {
                $flags[] = $this->flag('outside_period', 'warn', "$e->merchant: dated {$e->expense_date->toDateString()}, outside the report period.", $e);
            }
            if ($twin = $this->duplicateOf($e)) {
                $flags[] = $this->flag('possible_duplicate', 'warn', "$e->merchant: same date, merchant and amount as another expense".($twin->item ? " on {$twin->item->report->number}" : '').'.', $e);
            }
        }

        $limits = SpendingLimit::with('category')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $report->employee->department_id))->get();

        return [...$flags, ...$limits->flatMap(fn ($l) => $this->overLimit($l, $expenses, $report))->values()->all()];
    }

    private function duplicateOf(Expense $e): ?Expense
    {
        return Expense::with('item.report')->where('employee_id', $e->employee_id)->where('id', '<>', $e->id)
            ->where('expense_date', $e->expense_date->toDateString())->where('amount', $e->amount)->where('currency', $e->currency)
            ->whereRaw('lower(merchant) = lower(?)', [$e->merchant])
            ->whereDoesntHave('item.report', fn ($q) => $q->where('status', 'rejected'))->first();
    }

    private function overLimit(SpendingLimit $limit, Collection $expenses, ExpenseReport $report): array
    {
        $covered = $expenses->when($limit->category_id, fn ($c) => $c->where('category_id', $limit->category_id));
        $label = $limit->category?->name ?? 'all categories';

        if ($limit->period === 'expense') {
            return $covered->filter(fn ($e) => Money::cmp($e->base_amount, $limit->amount) > 0)
                ->map(fn ($e) => $this->flag('limit_exceeded', $limit->enforcement, "$e->merchant: ".$this->money($e->base_amount).' is over the '.$this->money($limit->amount)." limit per expense for $label.", $e))
                ->values()->all();
        }

        $flags = [];
        foreach ($covered->groupBy(fn ($e) => $e->expense_date->format('Y-m')) as $month => $inMonth) {
            $first = $inMonth->first()->expense_date;
            $earlier = Expense::where('employee_id', $report->employee_id)
                ->when($limit->category_id, fn (Builder $q) => $q->where('category_id', $limit->category_id))
                ->whereBetween('expense_date', [$first->copy()->startOfMonth()->toDateString(), $first->copy()->endOfMonth()->toDateString()])
                ->whereHas('item.report', fn ($q) => $q->where('id', '<>', $report->id)->whereNotIn('status', ['draft', 'correction_requested', 'rejected']))
                ->sum('base_amount');
            $spent = Money::add((string) ($earlier ?: '0'), ...$inMonth->pluck('base_amount')->all());
            if (Money::cmp($spent, $limit->amount) > 0) {
                $flags[] = $this->flag('limit_exceeded', $limit->enforcement, "$month: ".$this->money($spent).' is over the '.$this->money($limit->amount)." monthly limit for $label.");
            }
        }

        return $flags;
    }

    private function flag(string $code, string $severity, string $message, ?Expense $e = null): array
    {
        return ['code' => $code, 'severity' => $severity, 'message' => $message, 'expense_id' => $e?->id];
    }

    private function money(string $amount): string
    {
        return config('expenses.base_currency').' '.number_format((float) $amount, 2);
    }
}
