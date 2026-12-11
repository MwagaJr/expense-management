<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Reimbursement extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date:Y-m-d'];

    public function report()
    {
        return $this->belongsTo(ExpenseReport::class, 'expense_report_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
