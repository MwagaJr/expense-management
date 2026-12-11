<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reporting\Exporter;
use App\Services\Reporting\FinancialReports;
use Illuminate\Http\Request;

class FinancialReportController extends Controller
{
    public function show(Request $request, string $type, FinancialReports $reports)
    {
        return ['data' => $reports->build($type, ...$this->filters($request, $type))];
    }

    public function export(Request $request, string $type, FinancialReports $reports, Exporter $exporter)
    {
        $format = $request->validate(['format' => ['required', 'in:pdf,xlsx']])['format'];

        return $exporter->download($reports->build($type, ...$this->filters($request, $type)), $type, $format);
    }

    private function filters(Request $request, string $type): array
    {
        abort_unless(isset(FinancialReports::TYPES[$type]), 404);
        $f = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'department_id' => ['nullable', 'integer'],
        ]);
        // Managers see their own team only.
        $user = $request->user();

        return [$f['from'], $f['to'], isset($f['department_id']) ? (int) $f['department_id'] : null, $user->can('analytics.org') ? null : $user->employee->id];
    }
}
