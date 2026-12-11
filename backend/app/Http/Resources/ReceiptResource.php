<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceiptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->original_name, 'mime_type' => $this->mime_type, 'size' => $this->size,
            'status' => $this->status, 'error' => $this->error, 'has_preview' => $this->preview_path !== null,
            'extraction' => $this->extraction, 'extraction_source' => $this->extraction_source, 'ocr_confidence' => $this->ocr_confidence,
            'ocr_text' => $this->ocr_text,
        ];
    }
}
