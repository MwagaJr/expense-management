<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = ['effective_on' => 'date:Y-m-d', 'rate' => 'decimal:8'];

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
