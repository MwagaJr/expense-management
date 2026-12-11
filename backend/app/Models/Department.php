<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $guarded = [];

    use Audited;

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }
}
