<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Department;
use App\Models\ExpenseCategory;

class MetaController extends Controller
{
    public function __invoke()
    {
        return ['data' => [
            'base_currency' => config('expenses.base_currency'),
            'currencies' => Currency::orderBy('code')->get(['code', 'name']),
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('id')->get(['id', 'name', 'receipt_required_above']),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'upload' => ['max_bytes' => config('expenses.receipts.max_kb') * 1024, 'types' => array_keys(config('expenses.receipts.mimes'))],
            'ai_extraction' => filled(config('services.openai.key')),
        ]];
    }
}
