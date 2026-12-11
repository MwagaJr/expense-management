<?php

use App\Models\Receipt;
use Illuminate\Support\Facades\Schedule;

// Receipts that were uploaded but never attached to an expense.
Schedule::call(fn () => Receipt::whereNull('expense_id')->where('created_at', '<', now()->subDays(7))->get()->each->delete())
    ->name('receipts:purge-orphans')->dailyAt('02:00');
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
