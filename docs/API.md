# API

Base path `/api/v1`. JSON in and out, except receipt uploads (multipart) and downloads.

## Signing in

The API uses Sanctum cookie sessions and must be called from the app's own origin.

1. `GET /sanctum/csrf-cookie` (no `/api/v1`) sets the `XSRF-TOKEN` cookie.
2. `POST /login` with `email` and `password`.
3. Send the cookie's URL-decoded value as `X-XSRF-TOKEN` on every POST, PUT, PATCH and DELETE.

Sign-in allows 5 tries a minute per account and address.

## Conventions

- Amounts are strings: `"43.00"`. Dates are `YYYY-MM-DD`; timestamps are ISO 8601 UTC.
- Lists take `page`. Expenses and reports put the total in `meta.total`; reimbursements, adjustments and audit logs put it in `total`.

| Status | Meaning |
|---|---|
| 401 / 419 | Not signed in, or the CSRF token expired |
| 403 | Your role, or your relation to this report, does not allow it |
| 404 | Does not exist, or is not visible to you |
| 409 | A business rule refused it: `{message, code, details}` |
| 422 | Invalid input: `{message, errors}` |
| 429 | Too many requests |

## Endpoints

### Everyone

| Method and path | Purpose |
|---|---|
| `POST /login`, `POST /logout`, `GET /me` | Session |
| `GET /meta` | Currencies, categories, departments, upload rules |
| `GET /dashboard` | Figures for your role |
| `GET /notifications`, `POST /notifications/read` | Latest 20; mark all read |
| `GET /exchange-rates` | All rates |

### Expenses

| Method and path | Purpose |
|---|---|
| `GET /expenses` | Yours. Filters: `search`, `category_id`, `status`, `from`, `to`, `unreported`, `per_page` |
| `POST /expenses` | Create |
| `GET /expenses/{id}` | Show |
| `PUT /expenses/{id}` | Replace. `409 locked` once submitted |
| `DELETE /expenses/{id}` | Delete, with its receipts |

```json
{
  "category_id": 3, "expense_date": "2026-12-02", "merchant": "Trattoria Esempio",
  "amount": "43.00", "tax_amount": "3.91", "currency": "EUR",
  "receipt_number": "2026-0871", "description": "Client dinner", "receipt_ids": [12]
}
```

On an update, receipts left out of `receipt_ids` are deleted. Leave out the key to keep them.

### Receipts

| Method and path | Purpose |
|---|---|
| `POST /receipts` | Upload `file`: JPG, PNG or PDF, up to 10 MB. Returns `202` |
| `GET /receipts/{id}` | Poll until `status` is `completed` or `failed` |
| `GET /receipts/{id}/preview`, `GET /receipts/{id}/file` | Safe preview; original download |
| `POST /receipts/{id}/retry` | Read a failed receipt again |
| `DELETE /receipts/{id}` | Discard an upload that is not attached |

```json
{
  "status": "completed", "extraction_source": "openai", "ocr_confidence": 93.8,
  "extraction": {
    "merchant": "Trattoria Esempio", "date": "2026-12-02", "receipt_number": "2026-0871",
    "total": "43.00", "tax": "3.91", "currency": "EUR",
    "items": [{"description": "Risotto ai funghi", "quantity": 1, "amount": "16.50"}], "warnings": []
  }
}
```

`extraction_source` is `openai` or `rules`.

### Reports

| Method and path | Purpose |
|---|---|
| `GET /reports` | `scope`: `mine` (default), `awaiting`, `all`. Filters: `search`, `status`, `department_id`, `from`, `to` |
| `POST /reports`, `PUT /reports/{id}` | `title`, `description`, `period_start`, `period_end`, `expense_ids` |
| `GET /reports/{id}` | `data`, plus `detail`: expenses, history, payments, adjustments, and `can` (what you may do now) |
| `DELETE /reports/{id}` | Only if never submitted |

### Workflow

All are `POST /reports/{id}/…` and return the updated report.

| Action | Who | Body |
|---|---|---|
| `submit` | Owner | `acknowledge_warnings` |
| `recall` | Owner, before review starts | |
| `start-review` | Assigned manager | |
| `approve` | Manager or finance, by stage | `comment` |
| `reject`, `request-correction` | Manager or finance, by stage | `comment`, required |
| `comments` | Anyone who can see it | `comment` |

`submit` may return `409` with code `policy_warnings` (send again with `acknowledge_warnings: true`) or `policy_blocked`. Both list the reasons in `details`.

### Money

| Method and path | Role |
|---|---|
| `GET /reimbursements` | Finance |
| `POST /reports/{id}/reimbursements`: `amount`, `method`, `payment_reference`, `paid_on`, `notes` | Finance |
| `GET /adjustments` | Finance, admin |
| `POST /report-items/{id}/adjustments`: `new_amount`, `reason` | Finance |
| `POST /adjustments/{id}/decide`: `approve` | Admin |
| `POST /exchange-rates`: `currency`, `rate`, `effective_on`; `DELETE /exchange-rates/{id}` | Finance, admin |

`method` is `bank_transfer`, `mobile_money`, `payroll`, `cheque` or `cash`.

### Financial reports

Managers (own team), finance and administrators.

- `GET /financial-reports/{type}?from=&to=&department_id=`
- `GET /financial-reports/{type}/export?format=pdf|xlsx&from=&to=`

`type` is `monthly`, `department`, `employee`, `category` or `reimbursement`.

### Administration

| Method and path | Purpose |
|---|---|
| `GET /users`, `POST /users`, `PATCH /users/{id}` | People |
| `GET /settings` | Categories, departments and limits |
| `POST`, `PATCH` on `/settings/categories`, `/settings/departments`, `/settings/limits` | Edit them |
| `DELETE /settings/limits/{id}` | Remove a limit |
| `GET /audit-logs` | Filters: `search`, `from`, `to` |
