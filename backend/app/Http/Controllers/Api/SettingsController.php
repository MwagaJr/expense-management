<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\SpendingLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index()
    {
        return ['data' => [
            'categories' => ExpenseCategory::orderBy('id')->get(),
            'departments' => Department::withCount('employees')->orderBy('name')->get(),
            'limits' => SpendingLimit::with(['category:id,name', 'department:id,name'])->orderBy('id')->get(),
        ]];
    }

    public function storeCategory(Request $request)
    {
        $data = $this->categoryData($request);
        $code = Str::limit(Str::slug($data['name'], '_'), 26, '');
        $code = ExpenseCategory::where('code', $code)->exists() ? $code.random_int(100, 999) : $code;

        return response()->json(['data' => ExpenseCategory::create([...$data, 'code' => $code])], 201);
    }

    public function updateCategory(Request $request, ExpenseCategory $category)
    {
        $category->update($this->categoryData($request, $category));

        return ['data' => $category];
    }

    public function storeDepartment(Request $request)
    {
        return response()->json(['data' => Department::create($this->departmentData($request))], 201);
    }

    public function updateDepartment(Request $request, Department $department)
    {
        $department->update($this->departmentData($request, $department));

        return ['data' => $department];
    }

    public function storeLimit(Request $request)
    {
        return response()->json(['data' => SpendingLimit::create($this->limitData($request))], 201);
    }

    public function updateLimit(Request $request, SpendingLimit $limit)
    {
        $limit->update($this->limitData($request, $limit));

        return ['data' => $limit];
    }

    public function destroyLimit(SpendingLimit $limit)
    {
        $limit->delete();

        return response()->noContent();
    }

    private function categoryData(Request $request, ?ExpenseCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories')->ignore($category)], 'description' => ['nullable', 'string', 'max:255'],
            'receipt_required_above' => ['nullable', 'decimal:0,2', 'gte:0'], 'is_active' => ['boolean'],
        ]);
    }

    private function departmentData(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments')->ignore($department)],
            'code' => ['required', 'alpha_num', 'max:10', Rule::unique('departments')->ignore($department)],
        ]);
    }

    private function limitData(Request $request, ?SpendingLimit $limit = null): array
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'exists:expense_categories,id'], 'department_id' => ['nullable', 'exists:departments,id'],
            'period' => ['required', Rule::in(['expense', 'monthly'])], 'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'enforcement' => ['required', Rule::in(['warn', 'block'])], 'is_active' => ['boolean'],
        ]);
        $data += ['category_id' => null, 'department_id' => null];
        $clash = SpendingLimit::where('category_id', $data['category_id'])->where('department_id', $data['department_id'])->where('period', $data['period'])
            ->when($limit, fn ($q) => $q->whereKeyNot($limit->id))->exists();
        abort_if($clash, 422, 'There is already a limit for that category, department and period.');

        return $data;
    }
}
