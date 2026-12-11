<?php

namespace App\Notifications;

use App\Models\ExpenseReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ReportNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public array $payload;

    public function __construct(ExpenseReport $report, string $title, string $body)
    {
        // Plain values, so the message still says what happened if the report changes before the queue runs.
        $this->payload = ['title' => $title, 'body' => $body, 'report_id' => $report->id];
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }
}
