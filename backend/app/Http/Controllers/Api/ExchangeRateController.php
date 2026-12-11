<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExchangeRateController extends Controller
{
    public function index()
    {
        return ['data' => ExchangeRate::with('author')->orderByDesc('effective_on')->orderBy('currency')->limit(300)->get()
            ->map(fn ($r) => [...$r->only(['id', 'currency', 'rate']), 'effective_on' => $r->effective_on->toDateString(), 'author' => $r->author?->name])];
    }

    /** Rates are never edited: a new rate takes over from its own date, so past expenses keep theirs. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'currency' => ['required', 'exists:currencies,code', Rule::notIn([config('expenses.base_currency')])],
            'rate' => ['required', 'decimal:0,8', 'gt:0', 'max:999999999'],
            'effective_on' => ['required', 'date_format:Y-m-d', Rule::unique('exchange_rates')->where('currency', $request->input('currency'))],
        ], ['effective_on.unique' => 'There is already a rate for that currency and date.', 'currency.not_in' => 'The base currency always has a rate of 1.']);

        return response()->json(['data' => ExchangeRate::create([...$data, 'created_by' => $request->user()->id])], 201);
    }

    public function destroy(ExchangeRate $rate)
    {
        if (Expense::where('exchange_rate_id', $rate->id)->exists()) {
            throw new RuleViolation('This rate has been used on an expense and must be kept. Add a newer rate instead.');
        }
        $rate->delete();

        return response()->noContent();
    }
}
