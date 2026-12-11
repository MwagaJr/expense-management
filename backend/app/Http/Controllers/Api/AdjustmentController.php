<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Adjustment;
use App\Models\ExpenseReportItem;
use App\Models\User;
use App\Services\Payments;
use Illuminate\Http\Request;

class AdjustmentController extends Controller
{
    public function index(Request $request)
    {
        return Adjustment::with(['requester', 'decider', 'item.expense', 'item.report.employee.user'])->orderByRaw("status = 'pending' desc")->latest('id')->paginate(25)
            ->through(fn ($a) => [...self::shape($a, $request->user()), 'employee' => $a->item->report->employee->user->name, 'report' => $a->item->report->only(['id', 'number'])]);
    }

    public function store(Request $request, ExpenseReportItem $item, Payments $payments)
    {
        $data = $request->validate(['new_amount' => ['required', 'decimal:0,2', 'gte:0', 'max:9999999999'], 'reason' => ['required', 'string', 'max:1000']]);
        $a = $payments->requestAdjustment($item, $request->user(), (string) $data['new_amount'], $data['reason']);

        return response()->json(['data' => self::shape($a->load(['requester', 'decider', 'item.expense', 'item.report'])->refresh(), $request->user())], 201);
    }

    public function decide(Request $request, Adjustment $adjustment, Payments $payments)
    {
        $approve = $request->validate(['approve' => ['required', 'boolean']])['approve'];

        return ['data' => self::shape($payments->decideAdjustment($adjustment, $request->user(), $approve)->load(['requester', 'decider', 'item.expense', 'item.report']), $request->user())];
    }

    public static function shape(Adjustment $a, User $user): array
    {
        return [
            'id' => $a->id, 'item_id' => $a->expense_report_item_id, 'merchant' => $a->item->expense->merchant,
            ...$a->only(['old_amount', 'new_amount', 'reason', 'status', 'created_at', 'decided_at']),
            'requested_by' => $a->requester->name, 'decided_by' => $a->decider?->name,
            'can_decide' => $a->status === 'pending' && $user->can('adjustments.authorize') && $a->requested_by !== $user->id,
        ];
    }
}
