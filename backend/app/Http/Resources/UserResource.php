<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public const WITH = ['roles.permissions', 'employee.department', 'employee.manager.user'];

    public function toArray(Request $request): array
    {
        $e = $this->employee;

        return [
            'id' => $this->id, 'name' => $this->name, 'email' => $this->email, 'is_active' => $this->is_active,
            'role' => $this->roles->first()?->name,
            'permissions' => $this->roles->flatMap->permissions->pluck('name')->unique()->values(),
            'employee_id' => $e?->id, 'employee_number' => $e?->employee_number, 'job_title' => $e?->job_title,
            'department' => $e ? ['id' => $e->department->id, 'name' => $e->department->name] : null,
            'manager' => $e?->manager ? ['id' => $e->manager->id, 'name' => $e->manager->user->name] : null,
        ];
    }
}
