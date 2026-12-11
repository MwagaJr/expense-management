<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    public const WITH = ['employee.user', 'employee.department', 'approver.user'];

    public function toArray(Request $request): array
    {
        $total = Money::add((string) ($this->total ?? '0'));
        $paid = Money::add((string) ($this->paid ?? '0'));

        return [
            'id' => $this->id, 'number' => $this->number, 'title' => $this->title, 'description' => $this->description,
            'period_start' => $this->period_start->toDateString(), 'period_end' => $this->period_end->toDateString(),
            'status' => $this->status->value,
            'employee' => ['id' => $this->employee->id, 'name' => $this->employee->user->name, 'department' => $this->employee->department->name],
            'approver' => $this->approver?->user->name,
            'items_count' => $this->items_count, 'total' => $total, 'paid' => $paid,
            'outstanding' => in_array($this->status->value, ['approved', 'reimbursed'], true) ? Money::sub($total, $paid) : '0.00',
            'flags' => $this->policy_flags ?? [], 'submitted_at' => $this->submitted_at, 'approved_at' => $this->approved_at, 'created_at' => $this->created_at,
        ];
    }
}
