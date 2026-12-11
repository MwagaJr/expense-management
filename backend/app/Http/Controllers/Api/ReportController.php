<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReportStatus;
use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExpenseResource;
use App\Http\Resources\ReportResource;
use App\Models\Adjustment;
use App\Models\Expense;
use App\Models\ExpenseReport;
use App\Services\ReportWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'scope' => ['nullable', Rule::in(['mine', 'awaiting', 'all'])], 'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ReportStatus::class)], 'department_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $user = $request->user();
        $scope = $f['scope'] ?? 'mine';

        return ReportResource::collection(ExpenseReport::with(ReportResource::WITH)->withTotals()->visibleTo($user)
            ->when($scope === 'mine', fn ($q) => $q->where('employee_id', $user->employee->id))
            ->when($scope === 'awaiting', fn ($q) => $q->awaiting($user))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['department_id'] ?? null, fn ($q, $d) => $q->whereHas('employee', fn ($q) => $q->where('department_id', $d)))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('period_end', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('period_start', '<=', $d))
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereLike('title', "%$s%")->orWhereLike('number', "%$s%")
                ->orWhereHas('employee.user', fn ($q) => $q->whereLike('name', "%$s%"))))
            ->orderByDesc(DB::raw('coalesce(submitted_at, created_at)'))->orderByDesc('id')->paginate($f['per_page'] ?? 25));
    }

    public function show(Request $request, ExpenseReport $report)
    {
        return $this->detail($request, $report);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $report = DB::transaction(function () use ($request, $data) {
            $report = ExpenseReport::create([...collect($data)->except('expense_ids'), 'employee_id' => $request->user()->employee->id, 'status' => 'draft']);
            $this->sync($report, $data['expense_ids']);

            return $report;
        });

        return $this->detail($request, $report)->response()->setStatusCode(201);
    }

    public function update(Request $request, ExpenseReport $report)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $report, $data) {
            $locked = $this->editable($request, $report);
            $locked->update(collect($data)->except('expense_ids')->all());
            $this->sync($locked, $data['expense_ids']);
        });

        return $this->detail($request, $report);
    }

    public function destroy(Request $request, ExpenseReport $report)
    {
        DB::transaction(function () use ($request, $report) {
            $locked = $this->editable($request, $report);
            if ($locked->approvals()->exists()) {
                throw new RuleViolation('A report that has been submitted is part of the record and cannot be deleted.');
            }
            $locked->delete();
        });

        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'expense_ids' => ['present', 'array', 'max:200'], 'expense_ids.*' => ['integer', 'distinct'],
        ]);
    }

    private function editable(Request $request, ExpenseReport $report): ExpenseReport
    {
        abort_unless($report->employee_id === $request->user()->employee->id, 404);
        $locked = ExpenseReport::lockForUpdate()->findOrFail($report->id);
        if (! $locked->status->editable()) {
            throw new RuleViolation('This report has been submitted and can no longer be changed.', 'locked');
        }

        return $locked;
    }

    private function sync(ExpenseReport $report, array $ids): void
    {
        $report->items()->whereNotIn('expense_id', $ids)->delete();
        $current = $report->items()->pluck('expense_id');
        $adding = Expense::whereIn('id', $ids)->whereNotIn('id', $current)->lockForUpdate()->get();

        $usable = $adding->every(fn ($e) => $e->employee_id === $report->employee_id && ! $e->item()->exists());
        if (! $usable || $current->count() + $adding->count() !== count($ids)) {
            throw new RuleViolation('Some of these expenses are no longer available or are already on another report.');
        }
        foreach ($adding as $e) {
            $report->items()->create(['expense_id' => $e->id, 'approved_amount' => $e->base_amount]);
        }
    }

    private function detail(Request $request, ExpenseReport $report): ReportResource
    {
        $user = $request->user();
        $r = ExpenseReport::with([...ReportResource::WITH, 'approvals.actor', 'reimbursements.recorder'])->withTotals()->visibleTo($user)->find($report->id) ?? abort(404);
        $expenses = Expense::detailed()->whereHas('item', fn ($q) => $q->where('expense_report_id', $r->id))->orderBy('expense_date')->orderBy('id')->get();
        $adjustments = Adjustment::with(['requester', 'decider', 'item.expense'])->whereHas('item', fn ($q) => $q->where('expense_report_id', $r->id))->latest('id')->get();

        $owner = $r->employee_id === $user->employee->id;
        $decides = app(ReportWorkflow::class)->mayDecide($r, $user);
        $pays = ! $owner && $r->status === ReportStatus::Approved;

        return (new ReportResource($r))->additional(['detail' => [
            'expenses' => ExpenseResource::collection($expenses),
            'history' => $r->approvals->sortBy('id')->values()->map(fn ($a) => ['id' => $a->id, 'actor' => $a->actor->name, ...$a->only(['stage', 'action', 'from_status', 'to_status', 'comment', 'round', 'created_at'])]),
            'reimbursements' => $r->reimbursements->map(fn ($p) => ReimbursementController::shape($p)),
            'adjustments' => $adjustments->map(fn ($a) => AdjustmentController::shape($a, $user)),
            'can' => [
                'edit' => $owner && $r->status->editable(),
                'delete' => $owner && $r->status->editable() && $r->approvals->isEmpty(),
                'submit' => $owner && $r->status->editable(),
                'recall' => $owner && $r->status === ReportStatus::Submitted,
                'start_review' => $decides && $r->status === ReportStatus::Submitted,
                'decide' => $decides,
                'comment' => $r->status !== ReportStatus::Draft,
                'reimburse' => $pays && $user->can('reimbursements.manage'),
                'adjust' => $pays && $user->can('adjustments.request'),
            ],
        ]]);
    }
}
