# Architecture

```mermaid
flowchart LR
    browser["Browser<br/>Angular app"]
    subgraph docker["Docker Compose"]
        nginx["nginx<br/>static files, reverse proxy"]
        app["app<br/>Laravel API on PHP-FPM"]
        worker["worker<br/>queue: OCR, notifications"]
        scheduler["scheduler<br/>daily clean-up"]
        redis[("Redis<br/>queue, sessions, cache")]
        db[("PostgreSQL")]
        files[("receipts volume")]
    end
    openai["OpenAI API<br/>(optional)"]

    browser -->|HTTPS, session cookie| nginx
    nginx -->|/api, /sanctum| app
    app --> db
    app --> redis
    app --> files
    redis --> worker
    worker --> db
    worker --> files
    worker -->|receipt text only| openai
    scheduler --> db
```

`app`, `worker` and `scheduler` run the same image. Only nginx is published, by default on localhost.

## Approval workflow

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Submitted: employee submits
    Submitted --> Draft: employee recalls
    Submitted --> ManagerReview: manager starts review
    ManagerReview --> FinanceReview: manager approves
    FinanceReview --> Approved: finance approves
    Approved --> Reimbursed: paid in full
    ManagerReview --> Correction: correction requested
    FinanceReview --> Correction: correction requested
    Correction --> Submitted: employee resubmits
    ManagerReview --> Rejected
    FinanceReview --> Rejected
    Rejected --> [*]
    Reimbursed --> [*]
```

`ReportWorkflow` is the only code that changes a status. Each step opens a transaction, locks the report row, checks who is asking, then writes the new status and an `approvals` row together. Two people acting at once, or a double click, cannot both succeed. A corrected report starts again at the manager.

If a manager approves without pressing **Start review**, the review is recorded as started first, so the history never skips a stage.

## Reading a receipt

1. The API checks the file's real type, size and dimensions, stores it privately and returns `202`.
2. The worker straightens and cleans the image with ImageMagick, and Tesseract reads it. If confidence is low it tries again with stronger clean-up and keeps the better result.
3. The text goes to OpenAI, which must answer in a strict JSON schema. The prompt treats receipt text as untrusted data. Without a key, or on any OpenAI error, `RuleBasedParser` reads the fields with patterns.
4. Malformed values are dropped. A total that does not appear in the OCR text is flagged.
5. The form fills in only the fields the employee has not typed.

Images never leave the server; only the recognized text is sent to OpenAI, with `store: false`.

## Decisions

**Administrators cannot approve or pay.** Whoever controls accounts should not also control money.

**Status lives on the report, not the expense.** An expense's status is its report's status, so the two cannot disagree.

**Amounts are frozen on submission.** `expense_report_items.approved_amount` is fixed at the exchange rate of the expense date. Later rates have no effect. Only an authorized adjustment changes it, and the original amount stays on the expense.

**Warnings are acknowledged, blocks are not.** Submitting with warnings returns `409` with the list. The employee confirms, and approvers see the same list.

**Cookies, not tokens.** The app and API share an origin, so Sanctum's cookie session is used and JavaScript never holds a credential.

## Code map

| Where | What |
|---|---|
| `backend/app/Services/ReportWorkflow.php` | Status changes and who may make them |
| `backend/app/Services/Payments.php` | Payments and adjustments |
| `backend/app/Services/PolicyChecker.php` | Limits, receipt rules, duplicates |
| `backend/app/Services/Receipts/` | OCR and extraction |
| `backend/app/Services/Reporting/` | Dashboards, financial reports, exports |
| `backend/app/Support/Permissions.php` | Every role and what it may do |
| `frontend/src/app/pages/` | One component per screen |
