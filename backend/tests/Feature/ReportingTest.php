<?php

namespace Tests\Feature;

use App\Jobs\ProcessReceipt;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    private string $range = 'from=2026-11-01&to=2026-11-30';

    public function test_figures_count_approved_spend_only(): void
    {
        $this->approved(null, [$this->expense(['amount' => '10.10']), $this->expense(['amount' => '20.20', 'category_id' => $this->category('fuel')->id])]);
        $paid = $this->approved();
        $this->pay($paid, '40.00')->assertCreated();
        $this->submitted();

        $r = $this->actingAs($this->finance)->getJson("/api/v1/financial-reports/monthly?$this->range")->assertOk()->json('data');
        $this->assertSame(['month' => '2026-11', 'expenses' => 3, 'paid' => '40.00', 'unpaid' => '30.30', 'total' => '70.30'], $r['rows'][0]);
        $this->assertSame('70.30', $r['totals']['total']);

        $this->assertCount(2, $this->getJson("/api/v1/financial-reports/category?$this->range")->json('data.rows'));
        $this->getJson("/api/v1/financial-reports/employee?$this->range")->assertJsonPath('data.rows.0.employee', $this->employee->name);
        $this->getJson("/api/v1/financial-reports/department?$this->range")->assertJsonPath('data.rows.0.people', 1);
        $this->getJson('/api/v1/financial-reports/reimbursement?from='.now()->toDateString().'&to='.now()->toDateString())->assertJsonPath('data.totals.total', '40.00');
        $this->getJson("/api/v1/financial-reports/nonsense?$this->range")->assertNotFound();
        $this->getJson('/api/v1/dashboard')->assertJsonPath('data.finance.total_approved', '70.30')->assertJsonPath('data.finance.outstanding', '30.30')->assertJsonPath('data.finance.reimbursed', '40.00');
    }

    public function test_managers_see_their_own_team_only(): void
    {
        $this->approved();
        $this->actingAs($this->manager)->getJson("/api/v1/financial-reports/monthly?$this->range")->assertJsonPath('data.totals.total', '40.00');
        $this->actingAs($this->user('manager'))->getJson("/api/v1/financial-reports/monthly?$this->range")->assertJsonCount(0, 'data.rows');
    }

    public function test_exports_are_real_files(): void
    {
        $this->employee->update(['name' => '=1+1']);
        $this->approved();
        $pdf = $this->actingAs($this->finance)->get("/api/v1/financial-reports/employee/export?format=pdf&$this->range")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $xlsx = $this->get("/api/v1/financial-reports/employee/export?format=xlsx&$this->range")->assertOk()->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($xlsx);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $flat = array_merge(...$rows);
        $this->assertContains('=1+1', $flat); // as text, not as a formula
        $this->assertContainsEquals(40, $flat);
        $this->assertContains('Total', $flat);
    }

    public function test_demo_data_is_consistent(): void
    {
        config(['app.demo_password' => 'demo-password']);
        \DB::statement('truncate users, departments, employees cascade');
        Queue::fake([ProcessReceipt::class]);
        $this->seed(DemoSeeder::class);

        foreach (['submitted', 'finance_review', 'approved', 'reimbursed', 'correction_requested', 'rejected'] as $status) {
            $this->assertDatabaseHas('expense_reports', ['status' => $status]);
        }
        $bad = \DB::select("select r.number from expense_reports r where r.status = 'reimbursed' and (select sum(approved_amount) from expense_report_items i where i.expense_report_id = r.id) <> (select sum(amount) from reimbursements p where p.expense_report_id = r.id)");
        $this->assertSame([], $bad);
        $this->assertDatabaseMissing('approvals', ['created_at' => null]);
        $this->assertSame(0, \DB::table('approvals')->where('created_at', '>', now()->addMinute())->count());
    }
}
