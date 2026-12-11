<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case ManagerReview = 'manager_review';
    case FinanceReview = 'finance_review';
    case CorrectionRequested = 'correction_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Reimbursed = 'reimbursed';

    /** The employee may change the report and its expenses. */
    public function editable(): bool
    {
        return in_array($this, [self::Draft, self::CorrectionRequested], true);
    }

    public function awaitingManager(): bool
    {
        return in_array($this, [self::Submitted, self::ManagerReview], true);
    }

    /** @return list<string> */
    public static function pending(): array
    {
        return ['submitted', 'manager_review', 'finance_review'];
    }

    /** @return list<string> */
    public static function settled(): array
    {
        return ['approved', 'reimbursed'];
    }
}
