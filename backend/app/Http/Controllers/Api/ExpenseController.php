<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Models\ExpenseReport;
use App\Models\Receipt;
use App\Models\User;
use App\Services\ExchangeRates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function __construct(private ExchangeRates $rates) {}

    public function index(Request $request)
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:24'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'unreported' => ['nullable', 'boolean'], 'per_page' => ['nullable', 'integer', 'between:1,200'],
        ]);

        return ExpenseResource::collection(Expense::detailed()->where('employee_id', $request->user()->employee->id)
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereLike('merchant', "%$s%")->orWhereLike('description', "%$s%")->orWhereLike('receipt_number', "%$s%")))
            ->when($f['category_id'] ?? null, fn ($q, $c) => $q->where('category_id', $c))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('expense_date', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('expense_date', '<=', $d))
            ->when($f['unreported'] ?? false, fn ($q) => $q->doesntHave('item'))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereHas('item.report', fn ($q) => $q->where('status', $s))
                ->when($s === 'draft', fn ($q) => $q->orDoesntHave('item'))))
            ->orderByDesc('expense_date')->orderByDesc('id')->paginate($f['per_page'] ?? 25));
    }

    public function show(Request $request, Expense $expense)
    {
        abort_unless($expense->visibleTo($request->user()), 404);

        return $this->resource($expense);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        return DB::transaction(function () use ($request, $data) {
            $expense = Expense::create([...$this->priced($data), 'employee_id' => $request->user()->employee->id]);
            $this->attach($expense, $data['receipt_ids'] ?? [], $request->user());

            return $this->resource($expense)->response()->setStatusCode(201);
        });
    }

    public function update(Request $request, Expense $expense)
    {
        $this->ensureEditable($request->user(), $expense);
        $data = $this->validated($request, $expense);

        return DB::transaction(function () use ($request, $expense, $data) {
            $this->lockReport($expense);
            $expense->update($this->priced($data));
            $expense->item?->update(['approved_amount' => $expense->base_amount]);
            $this->attach($expense, $data['receipt_ids'] ?? [], $request->user());

            return $this->resource($expense);
        });
    }

    public function destroy(Request $request, Expense $expense)
    {
        $this->ensureEditable($request->user(), $expense);
        DB::transaction(function () use ($expense) {
            $this->lockReport($expense);
            $expense->item?->delete();
            $expense->receipts->each->delete();
            $expense->delete();
        });

        return response()->noContent();
    }

    private function validated(Request $request, ?Expense $expense = null): array
    {
        return $request->validate([
            'category_id' => ['required', Rule::exists('expense_categories', 'id')->where(fn ($q) => $q->where('is_active', true)
                ->when($expense, fn ($q) => $q->orWhere('id', $expense->category_id)))],
            'expense_date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:tomorrow'],
            'merchant' => ['required', 'string', 'max:255'],
            'receipt_number' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'tax_amount' => ['nullable', 'decimal:0,2', 'gte:0', 'lte:amount'],
            'currency' => ['required', 'exists:currencies,code'],
            'receipt_ids' => ['sometimes', 'array', 'max:5'],
            'receipt_ids.*' => ['integer', 'distinct'],
        ]);
    }

    private function priced(array $data): array
    {
        unset($data['receipt_ids']);

        return [...$data, ...$this->rates->convert((string) $data['amount'], $data['currency'], $data['expense_date'])];
    }

    /** Links the user's own receipts. Receipts dropped from the list on an edit are removed. */
    private function attach(Expense $expense, array $ids, User $user): void
    {
        if (request()->has('receipt_ids')) {
            $expense->receipts()->whereNotIn('id', $ids)->get()->each->delete();
        }
        foreach (Receipt::whereIn('id', $ids)->lockForUpdate()->get() as $receipt) {
            if ($receipt->expense_id === $expense->id) {
                continue;
            }
            abort_unless($receipt->uploaded_by === $user->id && $receipt->expense_id === null, 422, 'That receipt cannot be used here.');
            if (Receipt::where('sha256', $receipt->sha256)->whereNotNull('expense_id')->exists()) {
                throw new RuleViolation("“{$receipt->original_name}” has already been claimed on another expense.", 'duplicate_receipt');
            }
            $receipt->update(['expense_id' => $expense->id]);
        }
    }

    private function ensureEditable(User $user, Expense $expense): void
    {
        abort_unless($expense->employee_id === $user->employee->id, 404);
        if (! $expense->editable()) {
            throw new RuleViolation('This expense is on a submitted report and can no longer be changed.', 'locked');
        }
    }

    /** Stops a report being submitted halfway through an edit. */
    private function lockReport(Expense $expense): void
    {
        $report = $expense->item ? ExpenseReport::lockForUpdate()->find($expense->item->expense_report_id) : null;
        if ($report && ! $report->status->editable()) {
            throw new RuleViolation('This expense is on a submitted report and can no longer be changed.', 'locked');
        }
    }

    private function resource(Expense $expense): ExpenseResource
    {
        return new ExpenseResource(Expense::detailed()->find($expense->id));
    }
}
