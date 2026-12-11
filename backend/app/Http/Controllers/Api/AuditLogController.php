<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __invoke(Request $request)
    {
        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        return AuditLog::with('user')
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereLike('action', "%$s%")->orWhereHas('user', fn ($q) => $q->whereLike('name', "%$s%"))))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', date('Y-m-d', strtotime("$d +1 day"))))
            ->latest('id')->paginate(50)->through(fn ($a) => [...$a->only(['id', 'action', 'subject_type', 'subject_id', 'old_values', 'new_values', 'ip_address', 'created_at']), 'user' => $a->user?->name]);
    }
}
