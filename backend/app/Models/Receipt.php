<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Receipt extends Model
{
    protected $guarded = [];

    use Audited;

    protected $casts = ['extraction' => 'array', 'ocr_confidence' => 'float', 'processed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (self $r) => Storage::disk(config('expenses.receipts.disk'))->delete(array_filter([$r->path, $r->preview_path])));
    }

    /** Progress of the OCR job. What matters is who uploaded, attached or removed a receipt. */
    protected function unaudited(): array
    {
        return ['status', 'error', 'ocr_text', 'ocr_confidence', 'extraction', 'extraction_source', 'processed_at'];
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function visibleTo(User $user): bool
    {
        return $this->uploaded_by === $user->id || (bool) $this->expense?->visibleTo($user);
    }
}
