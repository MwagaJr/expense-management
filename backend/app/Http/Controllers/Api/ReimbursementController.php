<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpenseReport;
use App\Models\Reimbursement;
use App\Services\Payments;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReimbursementController extends Controller
{
    public const METHODS = ['bank_transfer', 'mobile_money', 'payroll', 'cheque', 'cash'];

    public function index(Request $request)
    {
        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        return Reimbursement::with(['report.employee.user', 'recorder'])
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('paid_on', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('paid_on', '<=', $d))
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereLike('payment_reference', "%$s%")
                ->orWhereHas('report', fn ($q) => $q->whereLike('number', "%$s%")->orWhereHas('employee.user', fn ($q) => $q->whereLike('name', "%$s%")))))
            ->orderByDesc('paid_on')->orderByDesc('id')->paginate(25)
            ->through(fn ($p) => [...self::shape($p), 'report' => ['id' => $p->report->id, 'number' => $p->report->number, 'title' => $p->report->title], 'employee' => $p->report->employee->user->name]);
    }

    public function store(Request $request, ExpenseReport $report, Payments $payments)
    {
        $payment = $payments->reimburse($report, $request->user(), $request->validate([
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'method' => ['required', Rule::in(self::METHODS)],
            'payment_reference' => ['required', 'string', 'max:100', 'unique:reimbursements'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after_or_equal:'.($report->approved_at?->toDateString() ?? '2000-01-01')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['payment_reference.unique' => 'That payment reference has already been recorded.', 'paid_on.after_or_equal' => 'The payment cannot be dated before the report was approved.']));

        return response()->json(['data' => self::shape($payment->load('recorder'))], 201);
    }

    public static function shape(Reimbursement $p): array
    {
        return ['id' => $p->id, 'amount' => $p->amount, 'method' => $p->method, 'payment_reference' => $p->payment_reference,
            'paid_on' => $p->paid_on->toDateString(), 'notes' => $p->notes, 'recorded_by' => $p->recorder->name];
    }
}
