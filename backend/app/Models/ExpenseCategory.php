<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = ['is_active' => 'boolean', 'receipt_required_above' => 'decimal:2'];
}
