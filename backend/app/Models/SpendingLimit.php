<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class SpendingLimit extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = ['is_active' => 'boolean', 'amount' => 'decimal:2'];

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
