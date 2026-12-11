<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Employee;
use App\Models\ExpenseReport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return UserResource::collection(User::with(UserResource::WITH)->orderBy('name')->get());
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $data = $this->validated($request);

        return DB::transaction(function () use ($data, $audit) {
            $user = User::create(collect($data)->only(['name', 'email', 'password'])->all());
            $user->assignRole($data['role']);
            $user->employee()->create(collect($data)->only(['employee_number', 'department_id', 'manager_id', 'job_title'])->all());
            $audit->log('user.role_changed', $user, [], ['role' => $data['role']]);

            return (new UserResource($user->load(UserResource::WITH)))->response()->setStatusCode(201);
        });
    }

    public function update(Request $request, User $user, AuditLogger $audit)
    {
        $data = $this->validated($request, $user);
        $oldRole = $user->roles->first()?->name;
        $this->guard($request->user(), $user, $data, $oldRole);

        return DB::transaction(function () use ($data, $user, $audit, $oldRole) {
            $user->update(collect($data)->only(['name', 'email', 'is_active'])->all() + (filled($data['password'] ?? null) ? ['password' => $data['password']] : []));
            $user->employee->update(collect($data)->only(['employee_number', 'department_id', 'manager_id', 'job_title'])->all());
            if ($oldRole !== $data['role']) {
                $user->syncRoles([$data['role']]);
                $audit->log('user.role_changed', $user, ['role' => $oldRole], ['role' => $data['role']]);
            }
            // Reports still waiting for the old manager move to the new one.
            if ($user->employee->manager_id !== null) {
                ExpenseReport::where('employee_id', $user->employee->id)->whereIn('status', ['submitted', 'manager_review'])
                    ->get()->each->update(['approver_id' => $user->employee->manager_id]);
            }

            return new UserResource($user->load(UserResource::WITH));
        });
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', Password::min(10)], 'is_active' => ['boolean'],
            'role' => ['required', Rule::in(array_keys(Permissions::ROLES))],
            'employee_number' => ['required', 'string', 'max:20', Rule::unique('employees')->ignore($user?->employee)],
            'department_id' => ['required', 'exists:departments,id'], 'job_title' => ['nullable', 'string', 'max:255'],
            'manager_id' => ['nullable', 'integer', function ($attribute, $value, $fail) use ($user) {
                $manager = Employee::with('user.roles')->find($value);
                if (! $manager?->user->is_active || ! $manager->user->can('reports.approve')) {
                    $fail('The manager must be an active user with the manager role.');
                }
                for ($up = $manager; $up && $user; $up = $up->manager) {
                    if ($up->id === $user->employee->id) {
                        $fail('That would make this person their own manager.');
                        break;
                    }
                }
            }],
        ]);
    }

    private function guard(User $actor, User $user, array $data, ?string $oldRole): void
    {
        $leaving = ($data['is_active'] ?? true) === false || ($oldRole === 'manager' && $data['role'] !== 'manager');
        if ($leaving && $user->employee->directReports()->exists()) {
            throw ValidationException::withMessages(['role' => 'Give this manager’s team to someone else first.']);
        }
        if ($actor->is($user) && (($data['is_active'] ?? true) === false || $data['role'] !== $oldRole)) {
            throw ValidationException::withMessages(['role' => 'You cannot deactivate yourself or change your own role.']);
        }
    }
}
