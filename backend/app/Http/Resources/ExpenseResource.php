<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'employee' => $this->employee->user->name,
            'category' => ['id' => $this->category->id, 'name' => $this->category->name],
            'expense_date' => $this->expense_date->toDateString(), 'merchant' => $this->merchant, 'receipt_number' => $this->receipt_number,
            'description' => $this->description, 'amount' => $this->amount, 'tax_amount' => $this->tax_amount, 'currency' => $this->currency,
            'exchange_rate' => $this->exchange_rate, 'base_amount' => $this->base_amount,
            'status' => $this->status(), 'editable' => $this->editable() && $this->employee_id === $request->user()->employee->id,
            'item_id' => $this->item?->id, 'approved_amount' => $this->item?->approved_amount,
            'report' => $this->item ? ['id' => $this->item->report->id, 'number' => $this->item->report->number] : null,
            'receipts' => ReceiptResource::collection($this->receipts),
        ];
    }
}
