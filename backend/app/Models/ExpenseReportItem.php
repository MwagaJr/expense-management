<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseReportItem extends Model
{
    protected $guarded = [];

    protected $casts = ['approved_amount' => 'decimal:2'];

    public function report()
    {
        return $this->belongsTo(ExpenseReport::class, 'expense_report_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function adjustments()
    {
        return $this->hasMany(Adjustment::class);
    }
}
