<?php

namespace Tests;

use App\Models\Department;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseReport;
use App\Models\User;
use App\Services\ExchangeRates;
use Database\Seeders\ReferenceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected User $employee;

    protected User $finance;

    protected User $admin;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('receipts');
        // Any HTTP call a test did not fake is an error, so tests can never reach OpenAI.
        Http::preventStrayRequests();
        $this->seed([RoleSeeder::class, ReferenceSeeder::class]);
        ExpenseCategory::query()->update(['receipt_required_above' => null]);

        $this->manager = $this->user('manager');
        $this->employee = $this->user('employee', $this->manager);
        $this->finance = $this->user('finance', $this->manager);
        $this->admin = $this->user('admin', $this->manager);
    }

    protected function user(string $role, ?User $manager = null): User
    {
        $user = User::factory()->create()->assignRole($role);
        $department = Department::firstOrCreate(['code' => 'OPS'], ['name' => 'Operations']);
        $user->employee()->create(['employee_number' => 'T'.++$this->number, 'department_id' => $department->id, 'manager_id' => $manager?->employee->id]);

        return $user->load('employee');
    }

    protected function category(string $code = 'meals'): ExpenseCategory
    {
        return ExpenseCategory::firstWhere('code', $code);
    }

    protected function rate(string $currency, string $rate, string $from = '2026-01-01'): ExchangeRate
    {
        return ExchangeRate::create(['currency' => $currency, 'rate' => $rate, 'effective_on' => $from]);
    }

    protected function payload(array $overrides = []): array
    {
        return [...['category_id' => $this->category()->id, 'expense_date' => '2026-11-10', 'merchant' => 'Test Bistro', 'amount' => '40.00', 'currency' => 'USD'], ...$overrides];
    }

    protected function expense(array $overrides = [], ?User $owner = null): Expense
    {
        $data = $this->payload(['merchant' => 'Merchant '.++$this->number, ...$overrides]);

        return Expense::create([...$data, 'employee_id' => ($owner ?? $this->employee)->employee->id, ...app(ExchangeRates::class)->convert($data['amount'], $data['currency'], $data['expense_date'])]);
    }

    /** @param list<Expense>|null $expenses */
    protected function draft(?User $owner = null, ?array $expenses = null): ExpenseReport
    {
        $owner ??= $this->employee;
        $expenses ??= [$this->expense([], $owner)];
        $report = ExpenseReport::create(['employee_id' => $owner->employee->id, 'title' => 'November', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'draft']);
        foreach ($expenses as $e) {
            $report->items()->create(['expense_id' => $e->id, 'approved_amount' => $e->base_amount]);
        }

        return $report->refresh();
    }

    protected function act(User $user, ExpenseReport $report, string $action, array $body = []): TestResponse
    {
        return $this->actingAs($user)->postJson("/api/v1/reports/{$report->id}/$action", $body);
    }

    protected function submitted(?User $owner = null, ?array $expenses = null): ExpenseReport
    {
        $owner ??= $this->employee;
        $report = $this->draft($owner, $expenses);
        $this->act($owner, $report, 'submit')->assertOk();

        return $report->refresh();
    }

    protected function inFinance(?User $owner = null, ?array $expenses = null): ExpenseReport
    {
        $report = $this->submitted($owner, $expenses);
        $this->act($this->manager, $report, 'approve')->assertOk();

        return $report->refresh();
    }

    protected function approved(?User $owner = null, ?array $expenses = null): ExpenseReport
    {
        $report = $this->inFinance($owner, $expenses);
        $this->act($this->finance, $report, 'approve')->assertOk();

        return $report->refresh();
    }

    protected function pay(ExpenseReport $report, string $amount, string $reference = 'PAY-1', ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->finance)->postJson("/api/v1/reports/{$report->id}/reimbursements",
            ['amount' => $amount, 'method' => 'bank_transfer', 'payment_reference' => $reference, 'paid_on' => now()->toDateString()]);
    }

    protected function sample(string $name): UploadedFile
    {
        return new UploadedFile(base_path("tests/Support/$name.png"), "$name.png", null, null, true);
    }

    /** The body shape of a successful OpenAI Responses API call. */
    protected function aiResponse(array $data): array
    {
        return [
            'id' => 'resp_test', 'status' => 'completed', 'model' => 'test-model',
            'output' => [['type' => 'reasoning', 'summary' => []], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($data)]]]],
            'usage' => ['input_tokens' => 400, 'output_tokens' => 200],
        ];
    }
}
