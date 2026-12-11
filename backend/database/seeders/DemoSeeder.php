<?php

namespace Database\Seeders;

use App\Jobs\ProcessReceipt;
use App\Models\Department;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseReport;
use App\Models\Receipt;
use App\Models\SpendingLimit;
use App\Models\User;
use App\Services\ExchangeRates;
use App\Services\Payments;
use App\Services\ReportWorkflow;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * A year of invented activity. It goes through the real workflow with the clock turned back, so the
 * history, audit trail and totals are exactly what the application itself would have produced.
 */
class DemoSeeder extends Seeder
{
    private const MERCHANTS = [
        'transportation' => [['City Cab', 8, 35], ['Metro Rail', 4, 18], ['Airport Parking', 12, 45]],
        'accommodation' => [['Lakeview Hotel', 95, 240], ['Harbour Inn', 80, 190]],
        'meals' => [['The Corner Bistro', 14, 60], ['Spice Garden', 18, 72], ['Daily Grind Coffee', 5, 16]],
        'fuel' => [['Union Petrol', 30, 85], ['Highway Fuels', 28, 80]],
        'communication' => [['TeleConnect', 10, 40], ['Swift Courier', 12, 55]],
        'office_supplies' => [['Paper & Pen Co', 9, 65], ['Officeworld', 20, 130]],
        'travel' => [['Skyline Airways', 160, 520]],
        'other' => [['Conference Desk', 40, 150]],
    ];

    private CarbonImmutable $today;

    private array $categories;

    private int $payment = 1000;

    public function run(ReportWorkflow $workflow, Payments $payments): void
    {
        mt_srand(42);
        config(['queue.connections.seed' => ['driver' => 'sync'], 'queue.default' => 'sync']);
        $this->today = CarbonImmutable::now();
        Carbon::setTestNow($this->today->startOfMonth()->subMonths(13));

        $people = $this->people();
        $this->rates($people['finance']);
        $this->categories = ExpenseCategory::pluck('id', 'code')->all();
        ExpenseCategory::query()->update(['receipt_required_above' => null]);

        $claimants = array_diff_key($people, ['director' => 1]);
        for ($ago = 11; $ago >= 1; $ago--) {
            if ($ago === 1) {
                $this->policy();
            }
            $start = $this->today->startOfMonth()->subMonths($ago);
            foreach (array_values($claimants) as $n => $user) {
                // Not everybody travels every month; the regular demo employee always does.
                if ($user->email !== 'employee@example.com' && ($n + $ago) % 3 === 0) {
                    continue;
                }
                $ids = $this->expenses($user, $start, $start->endOfMonth(), mt_rand(2, 4), $ago === 1);
                $report = $this->report($user, $start, $start->endOfMonth(), $start->format('F').' expenses', $ids);
                $this->advance($report, $user, $people, $start->addMonth()->addHours(9), $ago, $n, $workflow, $payments);
            }
        }
        $this->current($people, $workflow);

        Carbon::setTestNow();
        Auth::forgetGuards();
        foreach ($people as $user) {
            $user->notifications()->where('created_at', '<', now()->subDays(14))->update(['read_at' => now()]);
        }
    }

    /** @return array<string, User> */
    private function people(): array
    {
        $departments = collect(['OPS' => 'Operations', 'SALES' => 'Sales', 'ENG' => 'Engineering', 'FIN' => 'Finance'])
            ->map(fn ($name, $code) => Department::create(compact('code', 'name')));
        $people = [];
        foreach ([
            ['director', 'Daniel Okoye', 'manager', 'OPS', null, 'Managing Director'],
            ['manager', 'Grace Mollel', 'manager', 'SALES', 'director', 'Sales Manager'],
            ['manager2', 'Peter Lindqvist', 'manager', 'ENG', 'director', 'Engineering Manager'],
            ['admin', 'Asha Mrema', 'admin', 'OPS', 'director', 'Systems Administrator'],
            ['finance', 'Farid Hassan', 'finance', 'FIN', 'director', 'Finance Officer'],
            ['finance2', 'Helen Wu', 'finance', 'FIN', 'director', 'Senior Accountant'],
            ['employee', 'John Mushi', 'employee', 'SALES', 'manager', 'Account Executive'],
            ['neema', 'Neema Kimaro', 'employee', 'SALES', 'manager', 'Account Executive'],
            ['carlos', 'Carlos Rivera', 'employee', 'SALES', 'manager', 'Field Representative'],
            ['priya', 'Priya Nair', 'employee', 'ENG', 'manager2', 'Software Engineer'],
            ['tom', 'Tom Becker', 'employee', 'ENG', 'manager2', 'Site Engineer'],
            ['zawadi', 'Zawadi Juma', 'employee', 'OPS', 'director', 'Logistics Coordinator'],
        ] as $n => [$key, $name, $role, $department, $manager, $title]) {
            $user = User::create(['name' => $name, 'email' => "$key@example.com", 'password' => config('app.demo_password')])->assignRole($role);
            $user->employee()->create([
                'employee_number' => sprintf('E%04d', $n + 1), 'department_id' => $departments[$department]->id,
                'manager_id' => $manager ? $people[$manager]->employee->id : null, 'job_title' => $title,
            ]);
            $people[$key] = $user->load('employee');
        }

        return $people;
    }

    /** Illustrative rates, not market data. */
    private function rates(User $author): void
    {
        foreach (['EUR' => 1.08, 'GBP' => 1.27, 'KES' => 0.0077, 'TZS' => 0.00038, 'ZAR' => 0.054] as $currency => $rate) {
            for ($ago = 12; $ago >= 0; $ago -= 3) {
                ExchangeRate::create(['currency' => $currency, 'rate' => number_format($rate * (1 + mt_rand(-300, 300) / 10000), 8, '.', ''),
                    'effective_on' => $this->today->startOfMonth()->subMonths($ago)->toDateString(), 'created_by' => $author->id]);
            }
        }
    }

    private function policy(): void
    {
        ExpenseCategory::query()->update(['receipt_required_above' => '75.00']);
        SpendingLimit::create(['category_id' => $this->categories['meals'], 'period' => 'expense', 'amount' => '50.00', 'enforcement' => 'warn']);
        SpendingLimit::create(['category_id' => $this->categories['accommodation'], 'period' => 'expense', 'amount' => '400.00', 'enforcement' => 'block']);
        SpendingLimit::create(['period' => 'monthly', 'amount' => '2500.00', 'enforcement' => 'warn']);
    }

    /** @return list<int> */
    private function expenses(User $user, CarbonImmutable $from, CarbonImmutable $to, int $count, bool $receipts): array
    {
        Auth::setUser($user);
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $code = array_rand(self::MERCHANTS);
            [$merchant, $low, $high] = self::MERCHANTS[$code][array_rand(self::MERCHANTS[$code])];
            $date = $from->addDays(mt_rand(0, max(0, (int) $from->diffInDays($to))));
            Carbon::setTestNow($date->setTime(mt_rand(8, 18), mt_rand(0, 59))->min($this->today));
            [$currency, $scale] = [['USD', 1], ['USD', 1], ['USD', 1], ['EUR', 0.93], ['TZS', 2600], ['KES', 130]][mt_rand(0, 5)];
            $amount = number_format(mt_rand($low * 100, $high * 100) / 100 * $scale, $scale > 100 ? 0 : 2, '.', '');
            $expense = Expense::create([
                'employee_id' => $user->employee->id, 'category_id' => $this->categories[$code], 'expense_date' => $date->toDateString(), 'merchant' => $merchant,
                'receipt_number' => (string) mt_rand(10000, 99999), 'amount' => $amount, 'currency' => $currency,
                ...app(ExchangeRates::class)->convert($amount, $currency, $date->toDateString()),
            ]);
            if ($receipts) {
                $this->receipt($expense, $user);
            }
            $ids[] = $expense->id;
        }

        return $ids;
    }

    /** A matching sample receipt, which the queue worker then really reads. */
    private function receipt(Expense $e, User $user): void
    {
        $html = "<style>body{font:16px 'DejaVu Sans Mono',monospace}h1{font-size:24px}</style><h1>".e($e->merchant)."</h1><p>SAMPLE - demo data</p><p>Receipt No: {$e->receipt_number}</p><p>Date: {$e->expense_date->format('d M Y')}</p><p>{$e->category->name}&nbsp;&nbsp;&nbsp;{$e->amount}</p><p><b>TOTAL&nbsp;&nbsp;&nbsp;{$e->currency} {$e->amount}</b></p>";
        $pdf = Pdf::loadHTML($html)->setPaper('a5')->output();
        $path = 'demo/'.$e->id.'.pdf';
        Storage::disk(config('expenses.receipts.disk'))->put($path, $pdf);
        $receipt = Receipt::create(['expense_id' => $e->id, 'uploaded_by' => $user->id, 'path' => $path, 'original_name' => "receipt-{$e->receipt_number}.pdf",
            'mime_type' => 'application/pdf', 'size' => strlen($pdf), 'sha256' => hash('sha256', $pdf), 'status' => 'pending']);
        ProcessReceipt::dispatch($receipt->id)->onConnection(env('QUEUE_CONNECTION', 'redis'))->onQueue('low');
    }

    private function report(User $user, CarbonImmutable $from, CarbonImmutable $to, string $title, array $ids): ExpenseReport
    {
        Auth::setUser($user);
        $report = ExpenseReport::create(['employee_id' => $user->employee->id, 'title' => $title, 'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(), 'status' => 'draft']);
        foreach (Expense::findMany($ids) as $e) {
            $report->items()->create(['expense_id' => $e->id, 'approved_amount' => $e->base_amount]);
        }

        return $report;
    }

    /** Moves a report along. Older reports are finished; last month's are spread over the stages. */
    private function advance(ExpenseReport $report, User $owner, array $people, CarbonImmutable $at, int $ago, int $n, ReportWorkflow $workflow, Payments $payments): void
    {
        $manager = $owner->employee->manager()->first()->user;
        $finance = $owner->is($people['finance']) ? $people['finance2'] : $people['finance'];
        $step = function (User $actor, int $hours) use ($at) {
            Auth::setUser($actor);
            Carbon::setTestNow($at->addHours($hours)->min($this->today));
        };

        $step($owner, 1 + $n);
        $workflow->submit($report, $owner, true);
        if ($ago === 1 && $n % 4 === 1) {
            return;
        }
        $step($manager, 20 + $n);
        if ($ago > 1 && ($n + $ago) % 11 === 4) {
            $workflow->reject($report, $manager, 'These were personal trips, so they cannot be claimed.');

            return;
        }
        if ($ago > 1 && ($n + $ago) % 7 === 2) {
            $workflow->requestCorrection($report, $manager, 'Please say which client this was for.');
            $step($owner, 30 + $n);
            $report->refresh()->update(['description' => 'Client visits as discussed.']);
            $workflow->submit($report, $owner, true);
            $step($manager, 44 + $n);
        }
        $workflow->approve($report, $manager, null);
        if ($ago === 1 && $n % 4 === 2) {
            return;
        }
        $step($finance, 60 + $n);
        $workflow->approve($report, $finance, $ago % 4 === 0 ? 'Checked against receipts.' : null);
        if ($ago === 1) {
            return;
        }
        $step($finance, 110 + $n);
        $total = $report->refresh()->outstanding();
        $payments->reimburse($report, $finance, ['amount' => $total, 'method' => ['bank_transfer', 'mobile_money', 'payroll'][$n % 3], 'payment_reference' => 'PAY-'.$this->payment++, 'paid_on' => now()->toDateString()]);
    }

    /** This month: something live at every stage. */
    private function current(array $people, ReportWorkflow $workflow): void
    {
        $start = $this->today->startOfMonth();
        $john = $people['employee'];
        $this->expenses($john, $start, $this->today, 3, false);

        foreach (['employee' => 'Client visits', 'neema' => 'Trade fair', 'carlos' => 'Field trip'] as $key => $title) {
            $owner = $people[$key];
            $report = $this->report($owner, $start, $this->today, $title, $this->expenses($owner, $start, $this->today, 3, true));
            Carbon::setTestNow($this->today->subHours(5));
            $workflow->submit($report, $owner, true);
            if ($key === 'employee') {
                Auth::setUser($people['manager']);
                Carbon::setTestNow($this->today->subHours(2));
                $workflow->requestCorrection($report, $people['manager'], 'Please add the client name to the description.');
            }
        }
    }
}
