<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reporting\Analytics;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Analytics $analytics)
    {
        $user = $request->user();

        return ['data' => [
            'role' => $user->roles->first()?->name,
            'employee' => $analytics->employee($user),
            'manager' => $user->can('analytics.team') ? $analytics->manager($user) : null,
            'finance' => $user->can('reimbursements.manage') ? $analytics->finance() : null,
            'admin' => $user->can('users.manage') ? $analytics->admin() : null,
        ]];
    }
}
