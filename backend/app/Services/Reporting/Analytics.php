<?php

namespace App\Services\Reporting;

use App\Enums\ReportStatus;
use App\Models\Adjustment;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\ExpenseReport;
use App\Models\Reimbursement;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Dashboard figures. Every amount is in the base currency. */
class Analytics
{
    public function employee(User $user): array
    {
        $id = $user->employee->id;
        $mine = fn () => $this->items()->where('r.employee_id', $id);

        return [
            'total_expenses' => Money::add((string) (DB::table('expenses')->where('employee_id', $id)->sum('base_amount') ?: '0')),
            'expense_count' => DB::table('expenses')->where('employee_id', $id)->count(),
            'pending_reports' => ExpenseReport::where('employee_id', $id)->whereIn('status', ReportStatus::pending())->count(),
            'needs_correction' => ExpenseReport::where('employee_id', $id)->where('status', 'correction_requested')->count(),
            'unreported' => DB::table('expenses')->where('employee_id', $id)->whereNotExists(fn ($q) => $q->from('expense_report_items as i')->whereColumn('i.expense_id', 'expenses.id'))->count(),
            'approved' => $this->sum($mine()->whereIn('r.status', ReportStatus::settled())),
            'reimbursed' => Money::add((string) (Reimbursement::whereHas('report', fn ($q) => $q->where('employee_id', $id))->sum('amount') ?: '0')),
            'monthly' => $this->months(DB::table('expenses as e')->where('e.employee_id', $id), 'e.base_amount'),
            'by_category' => $this->grouped(DB::table('expenses as e')->join('expense_categories as c', 'c.id', '=', 'e.category_id')->where('e.employee_id', $id)->where('e.expense_date', '>=', $this->yearAgo()), 'c.name', 'e.base_amount'),
        ];
    }

    public function manager(User $user): array
    {
        $id = $user->employee->id;
        $routed = fn (array $statuses) => ExpenseReport::where('approver_id', $id)->whereIn('status', $statuses)->count();
        $team = fn () => $this->approved()->where('r.approver_id', $id);

        return [
            'awaiting' => ExpenseReport::awaiting($user)->count(),
            'approved' => DB::table('approvals')->where(['actor_id' => $user->id, 'stage' => 'manager', 'action' => 'approved'])->distinct()->count('expense_report_id'),
            'rejected' => $routed(['rejected']),
            'team_size' => Employee::where('manager_id', $id)->count(),
            'team_spend' => $this->sum($team()->where('e.expense_date', '>=', $this->yearAgo())),
            'monthly' => $this->months($team(), 'i.approved_amount'),
            'by_employee' => $this->grouped($team()->where('e.expense_date', '>=', $this->yearAgo()), 'u.name', 'i.approved_amount'),
            'by_category' => $this->grouped($team()->where('e.expense_date', '>=', $this->yearAgo()), 'c.name', 'i.approved_amount'),
        ];
    }

    public function finance(): array
    {
        $approved = $this->sum($this->approved());
        $paid = Money::add((string) (Reimbursement::sum('amount') ?: '0'));

        return [
            'total_approved' => $approved, 'reimbursed' => $paid, 'outstanding' => Money::sub($approved, $paid),
            'outstanding_reports' => ExpenseReport::where('status', 'approved')->count(),
            'awaiting' => ExpenseReport::where('status', 'finance_review')->count(),
            'month_spend' => $this->sum($this->approved()->where('e.expense_date', '>=', now()->startOfMonth()->toDateString())),
            'monthly' => $this->months($this->approved(), 'i.approved_amount'),
            'by_department' => $this->grouped($this->recent(), 'd.name', 'i.approved_amount'),
            'by_category' => $this->grouped($this->recent(), 'c.name', 'i.approved_amount'),
        ];
    }

    public function admin(): array
    {
        return [
            'employees' => Employee::whereHas('user', fn ($q) => $q->where('is_active', true))->count(),
            'departments' => DB::table('departments')->count(),
            'categories' => ExpenseCategory::where('is_active', true)->count(),
            'expenses' => DB::table('expenses')->count(),
            'total_expenses' => Money::add((string) (DB::table('expenses')->sum('base_amount') ?: '0')),
            'pending_adjustments' => Adjustment::where('status', 'pending')->count(),
            'monthly' => $this->months($this->approved(), 'i.approved_amount'),
            'by_department' => $this->grouped($this->recent(), 'd.name', 'i.approved_amount'),
            'by_category' => $this->grouped($this->recent(), 'c.name', 'i.approved_amount'),
            'by_status' => DB::table('expense_reports')->selectRaw('status as label, count(*) as value')->groupBy('status')->orderByDesc('value')->get(),
        ];
    }

    private function items(): Builder
    {
        return DB::table('expense_report_items as i')
            ->join('expense_reports as r', 'r.id', '=', 'i.expense_report_id')
            ->join('expenses as e', 'e.id', '=', 'i.expense_id')
            ->join('expense_categories as c', 'c.id', '=', 'e.category_id')
            ->join('employees as m', 'm.id', '=', 'r.employee_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('departments as d', 'd.id', '=', 'm.department_id');
    }

    private function approved(): Builder
    {
        return $this->items()->whereIn('r.status', ReportStatus::settled());
    }

    private function recent(): Builder
    {
        return $this->approved()->where('e.expense_date', '>=', $this->yearAgo());
    }

    private function sum(Builder $query): string
    {
        return Money::add((string) ($query->sum('i.approved_amount') ?: '0'));
    }

    private function grouped(Builder $query, string $label, string $amount): array
    {
        return $query->selectRaw("$label as label, sum($amount) as value")->groupBy('label')->orderByDesc('value')->limit(8)->get()->all();
    }

    /** The last twelve months, including the empty ones. */
    private function months(Builder $query, string $amount): array
    {
        $found = $query->where('e.expense_date', '>=', $this->yearAgo())
            ->selectRaw("to_char(e.expense_date, 'YYYY-MM') as month, sum($amount) as value")->groupBy('month')->pluck('value', 'month');

        return array_map(function ($ago) use ($found) {
            $month = now()->startOfMonth()->subMonths($ago)->format('Y-m');

            return ['label' => $month, 'value' => $found[$month] ?? '0.00'];
        }, range(11, 0));
    }

    private function yearAgo(): string
    {
        return now()->startOfMonth()->subMonths(11)->toDateString();
    }
}
