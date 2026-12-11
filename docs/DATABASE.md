# Database

```mermaid
erDiagram
    users ||--|| employees : "is"
    users }o--o{ roles : "has"
    roles }o--o{ permissions : "grants"
    departments ||--o{ employees : "has"
    employees |o--o{ employees : "manages"
    employees ||--o{ expenses : "records"
    employees ||--o{ expense_reports : "owns"
    employees |o--o{ expense_reports : "reviews"
    expense_categories ||--o{ expenses : "classifies"
    expense_categories |o--o{ spending_limits : "limited by"
    departments |o--o{ spending_limits : "limited by"
    currencies ||--o{ expenses : "priced in"
    currencies ||--o{ exchange_rates : "has"
    exchange_rates |o--o{ expenses : "converts"
    expenses |o--o{ receipts : "proven by"
    users ||--o{ receipts : "uploads"
    expense_reports ||--o{ expense_report_items : "contains"
    expenses ||--o| expense_report_items : "claimed as"
    expense_report_items ||--o{ adjustments : "changed by"
    expense_reports ||--o{ approvals : "history"
    users ||--o{ approvals : "acts"
    expense_reports ||--o{ reimbursements : "paid by"
    users ||--o{ reimbursements : "records"
    users |o--o{ audit_logs : "causes"

    employees {
        bigint id PK
        bigint user_id FK "unique"
        varchar employee_number "unique"
        bigint department_id FK
        bigint manager_id FK
    }
    expenses {
        bigint id PK
        bigint employee_id FK
        bigint category_id FK
        date expense_date
        varchar merchant
        numeric amount "15,2"
        char currency FK
        bigint exchange_rate_id FK
        numeric exchange_rate "18,8"
        numeric base_amount "15,2"
    }
    receipts {
        bigint id PK
        bigint expense_id FK "null until attached"
        bigint uploaded_by FK
        char sha256 "unique when attached"
        varchar status
        text ocr_text
        jsonb extraction
    }
    expense_reports {
        bigint id PK
        varchar number "unique"
        bigint employee_id FK
        bigint approver_id FK
        varchar status
        smallint round
        jsonb policy_flags
    }
    expense_report_items {
        bigint id PK
        bigint expense_report_id FK
        bigint expense_id FK "unique"
        numeric approved_amount "15,2"
    }
    approvals {
        bigint id PK
        bigint expense_report_id FK
        bigint actor_id FK
        varchar stage
        varchar action
        varchar from_status
        varchar to_status
        varchar comment
    }
    adjustments {
        bigint id PK
        bigint expense_report_item_id FK
        numeric old_amount
        numeric new_amount
        bigint requested_by FK
        bigint decided_by FK
    }
    reimbursements {
        bigint id PK
        bigint expense_report_id FK
        numeric amount "15,2"
        varchar payment_reference "unique"
        date paid_on
        bigint recorded_by FK
    }
    exchange_rates {
        bigint id PK
        char currency FK
        numeric rate "18,8"
        date effective_on "unique per currency"
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        varchar action
        jsonb old_values
        jsonb new_values
    }
```

Attributes are shown for the main tables only. The schema is in [one migration](../backend/database/migrations/2026_12_11_000000_create_expense_tables.php). `roles` and `permissions` come from spatie/laravel-permission.

## Rules enforced by PostgreSQL

**Triggers**

| Trigger | Effect |
|---|---|
| `expenses_locked` | An expense cannot change or be deleted while its report is past draft, unless the report was returned for correction |
| `reimbursements_guard` | A payment needs an approved report and cannot exceed what is owed |
| `approvals_append_only`, `audit_logs_append_only`, `reimbursements_append_only` | Rows cannot be updated or deleted |

The append-only triggers stop the application and ordinary SQL. A database superuser can still disable them.

**Unique indexes:** one report per expense, one attached expense per receipt file, one rate per currency and date, one limit per category, department and period, one pending adjustment per item, unique payment references.

**Checks:** positive amounts and rates, tax no larger than the amount, known statuses, a period that ends after it starts, nobody their own manager, an adjustment decided by somebody other than its requester.

## Money

Amounts are `numeric(15,2)` and rates `numeric(18,8)`. `expenses.amount` is in the receipt's currency; `base_amount` is in the base currency, rounded half away from zero.
