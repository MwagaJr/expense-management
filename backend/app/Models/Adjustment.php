<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Adjustment extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = ['old_amount' => 'decimal:2', 'new_amount' => 'decimal:2', 'decided_at' => 'datetime'];

    public function item()
    {
        return $this->belongsTo(ExpenseReportItem::class, 'expense_report_item_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
