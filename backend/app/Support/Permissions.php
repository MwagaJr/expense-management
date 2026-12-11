<?php

namespace App\Support;

/** The single source of truth for roles and what they may do. */
final class Permissions
{
    public const ROLES = [
        'employee' => ['expenses.own'],
        'manager' => ['expenses.own', 'reports.approve', 'analytics.team', 'financial-reports.view'],
        'finance' => [
            'expenses.own', 'reports.finance-review', 'reports.view-all', 'reimbursements.manage',
            'adjustments.request', 'rates.manage', 'analytics.org', 'financial-reports.view',
        ],
        // Administrators run the system but deliberately have no say in approving or paying claims.
        'admin' => [
            'expenses.own', 'reports.view-all', 'adjustments.authorize', 'rates.manage', 'settings.manage',
            'users.manage', 'audit.view', 'analytics.org', 'financial-reports.view',
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::ROLES))));
    }
}
