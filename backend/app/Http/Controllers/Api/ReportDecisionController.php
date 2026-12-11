<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpenseReport;
use App\Services\ReportWorkflow;
use Illuminate\Http\Request;

class ReportDecisionController extends Controller
{
    public function __construct(private ReportWorkflow $workflow) {}

    public function submit(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        $this->workflow->submit($report, $request->user(), $request->boolean('acknowledge_warnings'));

        return $this->show($request, $report);
    }

    public function recall(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        $this->workflow->recall($report, $request->user());

        return $this->show($request, $report);
    }

    public function startReview(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        $this->workflow->startReview($report, $request->user());

        return $this->show($request, $report);
    }

    public function approve(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        $this->workflow->approve($report, $request->user(), $request->validate(['comment' => ['nullable', 'string', 'max:2000']])['comment'] ?? null);

        return $this->show($request, $report);
    }

    public function reject(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        $this->workflow->reject($report, $request->user(), $this->requiredComment($request));

        return $this->show($request, $report);
    }

    public function requestCorrection(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        $this->workflow->requestCorrection($report, $request->user(), $this->requiredComment($request));

        return $this->show($request, $report);
    }

    public function comment(Request $request, ExpenseReport $report)
    {
        $this->visible($request, $report);
        abort_if($report->status->value === 'draft', 409, 'A draft is private, so there is nobody to comment to.');
        $this->workflow->comment($report, $request->user(), $this->requiredComment($request));

        return $this->show($request, $report);
    }

    private function requiredComment(Request $request): string
    {
        return $request->validate(['comment' => ['required', 'string', 'max:2000']], ['comment.required' => 'Say why, so the employee knows.'])['comment'];
    }

    private function visible(Request $request, ExpenseReport $report): void
    {
        abort_unless(ExpenseReport::visibleTo($request->user())->whereKey($report->id)->exists(), 404);
    }

    private function show(Request $request, ExpenseReport $report)
    {
        return app(ReportController::class)->show($request, $report);
    }
}
