<?php

namespace App\Services\Reporting;

use App\Models\Department;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The printable financial reports. Spend means expenses on approved or reimbursed reports, by the
 * date of the expense and in the base currency; the reimbursement report goes by payment date.
 */
class FinancialReports
{
    public const TYPES = [
        'monthly' => 'Monthly expense report', 'department' => 'Department expense report', 'employee' => 'Employee expense report',
        'category' => 'Category expense report', 'reimbursement' => 'Reimbursement report',
    ];

    /** @return array{type: string, title: string, subtitle: string, currency: string, columns: list<array>, rows: list<array>, totals: array} */
    public function build(string $type, string $from, string $to, ?int $departmentId, ?int $managerId): array
    {
        $spend = DB::table('expense_report_items as i')
            ->join('expense_reports as r', 'r.id', '=', 'i.expense_report_id')
            ->join('expenses as e', 'e.id', '=', 'i.expense_id')
            ->join('expense_categories as c', 'c.id', '=', 'e.category_id')
            ->whereIn('r.status', ['approved', 'reimbursed'])->whereBetween('e.expense_date', [$from, $to]);
        $payments = DB::table('reimbursements as p')->join('expense_reports as r', 'r.id', '=', 'p.expense_report_id')
            ->join('users as by', 'by.id', '=', 'p.recorded_by')->whereBetween('p.paid_on', [$from, $to]);

        $query = ($type === 'reimbursement' ? $payments : $spend)
            ->join('employees as m', 'm.id', '=', 'r.employee_id')->join('users as u', 'u.id', '=', 'm.user_id')->join('departments as d', 'd.id', '=', 'm.department_id')
            ->when($departmentId, fn ($q) => $q->where('m.department_id', $departmentId))
            ->when($managerId, fn ($q) => $q->where('r.approver_id', $managerId));

        $text = fn ($key, $label) => ['key' => $key, 'label' => $label, 'type' => 'text'];
        $money = fn ($key, $label) => ['key' => $key, 'label' => $label, 'type' => 'money'];
        $count = fn ($key, $label) => ['key' => $key, 'label' => $label, 'type' => 'count'];
        $spendColumns = [$count('expenses', 'Expenses'), $money('paid', 'In reimbursed reports'), $money('unpaid', 'Awaiting payment'), $money('total', 'Total')];

        [$columns, $rows] = match ($type) {
            'monthly' => [[$text('month', 'Month'), ...$spendColumns], $this->spend($query, ["to_char(e.expense_date, 'YYYY-MM')" => 'month'], 'month')],
            'department' => [[$text('department', 'Department'), $count('people', 'Employees'), ...$spendColumns], $this->spend($query->selectRaw('count(distinct m.id) as people'), ['d.name' => 'department'])],
            'employee' => [[$text('employee', 'Employee'), $text('number', 'Number'), $text('department', 'Department'), ...$spendColumns], $this->spend($query, ['u.name' => 'employee', 'm.employee_number' => 'number', 'd.name' => 'department'])],
            'category' => [[$text('category', 'Category'), ...$spendColumns], $this->spend($query, ['c.name' => 'category'])],
            'reimbursement' => [
                [$text('date', 'Paid on'), $text('reference', 'Reference'), $text('report', 'Report'), $text('employee', 'Employee'), $text('department', 'Department'), $text('method', 'Method'), $text('recorded_by', 'Recorded by'), $money('total', 'Amount')],
                $query->selectRaw("p.paid_on::text as date, p.payment_reference as reference, r.number as report, u.name as employee, d.name as department, replace(p.method, '_', ' ') as method, by.name as recorded_by, p.amount as total")
                    ->orderBy('p.paid_on')->orderBy('p.id')->get()->map(fn ($r) => (array) $r)->all(),
            ],
        };

        $totals = [];
        foreach ($columns as $c) {
            $values = array_column($rows, $c['key']);
            // People can appear under one department only, so counts add up; money adds exactly.
            $totals[$c['key']] = match ($c['type']) {
                'money' => Money::add(...array_map('strval', $values)),
                'count' => array_sum($values),
                default => null,
            };
        }

        $department = $departmentId ? Department::find($departmentId)?->name : null;

        return [
            'type' => $type, 'title' => self::TYPES[$type], 'currency' => config('expenses.base_currency'),
            'subtitle' => "$from to $to".($department ? " · $department" : '').($managerId ? ' · My team' : ''),
            'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
        ];
    }

    /** @param array<string, string> $by SQL expression => column name */
    private function spend(Builder $query, array $by, ?string $order = null): array
    {
        foreach ($by as $sql => $name) {
            $query->selectRaw("$sql as $name");
        }

        return $query->selectRaw("count(*) as expenses, coalesce(sum(i.approved_amount) filter (where r.status = 'reimbursed'), 0)::numeric(15,2) as paid,
                coalesce(sum(i.approved_amount) filter (where r.status = 'approved'), 0)::numeric(15,2) as unpaid, sum(i.approved_amount) as total")
            ->groupByRaw(implode(', ', array_keys($by)))
            ->when($order, fn ($q) => $q->orderBy($order), fn ($q) => $q->orderByDesc('total'))
            ->get()->map(fn ($r) => (array) $r)->all();
    }
}
