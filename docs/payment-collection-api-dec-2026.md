# Payment Collection Planning APIs December 2026

Mobile clients can read the payment collection report, submit a target against a party's outstanding balance, and review targets through the existing approval hierarchy. The endpoints share the web controller's queries, transaction, ownership checks, validation and approvals. Only response presentation differs. Final submission retains the existing tables, outstanding calculations and payment posting logic. Private drafts use server-side files, with no new database tables, columns or migrations.

## Authentication and endpoints

Base URL: `http://127.0.0.1:8000/api` during local development. On a physical device use the server's reachable address instead of the device's own loopback address.

Every request uses the existing mobile login token and headers:

```http
Authorization: Bearer <id|plain_token from mobile login>
X-Company-Code: <company code>
Accept: application/json
Content-Type: application/json
```

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/payment-collection-plans` | Report, dropdown options, outstanding, monthly plans, actual collections and review data |
| POST | `/payment-collection-plans` | Submit or edit your own future target |
| PATCH | `/payment-collection-plans/{plan}/review` | Approve or forward one pending submission |
| POST | `/payment-collection-plans/bulk-review` | Review multiple submitted amounts |

All routes require tenant authentication. Writes enforce ownership or reviewer scope inside the shared workflow. Employee/state/party filters narrow the visible scope; they never expand it. Clients cannot choose a submitting user or provide their own outstanding snapshot.

## Existing business logic

- Parties must be active and have `type=web`. A user can submit only for parties assigned to that user. Sub-admins can view all active web parties within the current tenant, including other employees' parties and unassigned parties. Other users see their own/direct reports' parties and any authorized review-only rows. Viewing all parties does not grant submission or approval rights.
- Targets can be submitted or edited only for months after the server's current month. During November 2026, December 2026 is valid. During December 2026, use January 2027 or later. Report ranges are limited to 12 inclusive months; submission itself has no 12-month horizon restriction.
- Amounts are non-negative, at most 13 whole digits and two decimals. Zero is valid. The existing workflow does not cap targets at outstanding, require outstanding to be positive, or require a matching Tally ledger.
- Each customer/month has one record. Submission locks the owned customer, upserts the record and atomically updates the pending amount with a new version. Approved targets cannot be edited. The same owner's pending submission can be edited until forwarded. A new owner can supersede an unapproved pending submission from the former owner.
- Submission keeps `planned_amount=0.00` until final approval. The amount being requested is `pending_amount`.
- Outstanding at planning is captured on the first submission and retained on later edits. Tally matching uses party code first, then party name, and reads the latest closing balance. A missing match gives `null`.
- Monthly outstanding uses the saved previous month-end closing balance, falling back to the latest balance dated on/before today for the immediately upcoming month. The existing month-end observer/service captures month-end balances; these APIs do not change it.
- Actual collection is the monthly sum of Tally partywise payment credits. Submitting a plan does not record a payment.
- The reporting manager reviews first. Without a valid manager, another sub-admin in the same company can review. Each manager forwards to their next manager until final approval. Self approval, stale versions, ownership changes and reporting loops retain existing protections. For current/past months, reviewers can approve only the submitted amount.
- Totals use all matching owned/team report rows before pagination; review-only fallback rows are excluded. Accuracy uses completed months with positive approved targets: `max(0, 100 * (1 - sum(abs(planned - actual)) / sum(planned)))`; no eligible targets gives `null`.

## Read the mobile report

```http
GET /api/payment-collection-plans?from_month=2026-12&to_month=2026-12&view=party&page=1
```

Optional query fields:

| Field | Values and defaults |
| --- | --- |
| `from_month` | `YYYY-MM`; defaults to previous month |
| `to_month` | `YYYY-MM`; defaults to next month; must be within 12 months of `from_month` |
| `employee` | Employee ID; integer >= 0 |
| `state` | State ID; integer >= 0; 0 means unassigned |
| `party` | Customer ID; integer >= 1 |
| `view` | `party` (default), `employee`, `state`, `month` |
| `page` | Integer >= 1; 30 detail rows per page; clamped to last available page |

Example 200 response with illustrative data, assuming server month November 2026:

```json
{
  "message": "Payment collection plans retrieved.",
  "data": {
    "current_month": "2026-11",
    "filters": {
      "from_month": "2026-12",
      "to_month": "2026-12",
      "view": "party",
      "page": "1"
    },
    "view": "party",
    "months": [
      {
        "month": "2026-12",
        "label": "December 2026"
      }
    ],
    "employees": [
      {
        "id": 10,
        "name": "Employee One"
      }
    ],
    "states": [
      {
        "id": 5,
        "name": "Gujarat"
      }
    ],
    "customers": [
      {
        "id": 42,
        "name": "Example Agro",
        "code": "P42",
        "employee_id": 10,
        "state_id": 5,
        "can_submit": true
      }
    ],
    "items": [
      {
        "id": 42,
        "name": "Example Agro",
        "code": "P42",
        "employee_id": 10,
        "can_submit": true,
        "employee": "Employee One",
        "state_id": 5,
        "state": "Gujarat",
        "closing": "50000.00",
        "balance_date": "27 Nov 2026",
        "monthly": {
          "2026-12": {
            "monthly_outstanding": "50000.00",
            "outstanding": "50000.00",
            "planned": "0.00",
            "actual": 0,
            "approved": false,
            "forwarded": false,
            "forwarded_amount": null,
            "pending_approver": "Manager One",
            "pending": true,
            "own_pending_amount": "25000.00",
            "can_edit": true,
            "review": null,
            "draft_amount": null,
            "draft_updated_at": null
          }
        }
      }
    ],
    "totals": {
      "closing": 50000,
      "monthly": {
        "2026-12": {
          "monthly_outstanding": 50000,
          "planned": 0,
          "actual": 0
        }
      }
    },
    "groups": [],
    "accuracy": null,
    "report_party_count": 1,
    "pending_approval_count": 0,
    "uses_reporting_manager": true,
    "pagination": {
      "current_page": 1,
      "per_page": 30,
      "total": 1,
      "last_page": 1
    }
  }
}
```

Monthly values are keyed by `YYYY-MM`, newest month first. `closing` is the latest available Tally balance, which can differ from the date-bounded `monthly_outstanding`. Decimal database values can be strings; totals and actuals are numbers. Outstanding values can be `null`; display an unknown value rather than silently treating it as zero. An empty result has `items: []`, `customers: []`, `groups: []`, `accuracy: null` and pagination `total: 0, last_page: 1`.

For `view=employee` or `view=state`, `groups` contains objects such as:

```json
[
  {
    "name": "Employee One",
    "count": 1,
    "closing": 50000,
    "monthly": {
      "2026-12": {
        "monthly_outstanding": 50000,
        "planned": 0,
        "actual": 0
      }
    }
  }
]
```

For `view=month`, use `totals.monthly`. `items` remains the paginated party details in all views. Review metadata is supplied only in `view=party`, consistent with the web report. `pending_approval_count` counts all reviewable targets, including those outside the selected range. Filter dropdowns use the visible scope before applying the requested filters.

In a reviewer's party view, a reviewable monthly cell also includes:

```json
{
  "id": 7,
  "pending_amount": "25000.00",
  "submission_version": "11111111-1111-4111-8111-111111111111",
  "can_change_amount": true
}
```

That object is the value of `monthly[month].review`. A review-only fallback row deliberately contains only `id`, `name`, `code`, `employee`, `state`, `closing: null`, `can_submit: false` and monthly values. Its `planned` and `actual` are null; only authorized review cells include monthly outstanding and review metadata.

## Submit or edit a plan

```http
POST /api/payment-collection-plans
```

```json
{
  "customer_id": 42,
  "collection_month": "2026-12",
  "planned_amount": "25000.00"
}
```

All three fields are required. Use the same POST to edit an unapproved, unforwarded target. Both create and edit return 200:

```json
{
  "message": "Collection target submitted to your reporting manager for approval.",
  "data": {
    "id": 7,
    "customer_id": 42,
    "collection_month": "2026-12",
    "planned_amount": "0.00",
    "pending_amount": "25000.00",
    "outstanding_at_planning": "50000.00",
    "previous_month_end_outstanding": null,
    "status": "pending"
  }
}
```

Without a reporting manager, the message says `Collection target submitted to a sub admin for approval.` Refresh the report after submitting to display the current status and amounts.

## Review one target

Use the ID and version returned in the reviewer's report. The version changes when a submission is edited or forwarded.

```http
PATCH /api/payment-collection-plans/7/review
```

```json
{
  "submission_version": "11111111-1111-4111-8111-111111111111",
  "planned_amount": "25000.00",
  "decision": "approve"
}
```

All fields are required; `decision` accepts only `approve`. A future-month amount can be adjusted by the authorized reviewer. Final approval returns 200:

```json
{
  "message": "Collection target approved.",
  "data": {
    "status": "approved",
    "next_reviewer": null
  }
}
```

If another manager must review, the 200 response is:

```json
{
  "message": "Collection target forwarded to Manager Two for approval.",
  "data": {
    "status": "forwarded",
    "next_reviewer": {
      "id": 30,
      "name": "Manager Two"
    }
  }
}
```

Refresh the report after review. The next reviewer must fetch the new submission version.

## Bulk review

```http
POST /api/payment-collection-plans/bulk-review
```

```json
{
  "plans": {
    "7": "11111111-1111-4111-8111-111111111111",
    "8": "22222222-2222-4222-8222-222222222222"
  }
}
```

`plans` is an object mapping positive plan IDs to UUID versions, with 1–360 entries. Bulk review retains each submitted amount. Each entry is processed independently, matching web behavior. A partial result still returns 200; inspect counts and refresh stale targets:

```json
{
  "message": "Collection target review completed.",
  "data": {
    "approved": 1,
    "forwarded": 0,
    "skipped": 1,
    "warning": "They are no longer awaiting your approval."
  }
}
```

`warning` is null when none are skipped. If a validation failure caused a skip, it contains the first validation warning instead.

## Errors

Validation returns 422 with `message` and an `errors` object keyed by field. Example:

```json
{
  "message": "Collection targets can only be added or edited for upcoming months.",
  "errors": {
    "collection_month": [
      "Collection targets can only be added or edited for upcoming months."
    ]
  }
}
```

Other workflow validation messages include:

- `planned_amount`: `Enter a non-negative amount with up to 13 whole digits and two decimal places.`
- `planned_amount`: `This collection target is already approved and cannot be edited.`
- `planned_amount`: `This target has moved to the next approver and cannot be edited.`
- `planned_amount`: `This submission has changed. Reload the page and review the latest amount.`
- `planned_amount`: `Only the submitted amount can be approved for the current month or a past month.`
- `planned_amount`: `The reporting chain contains a loop. Correct the reporting assignments in Users before approving this target.`
- `to_month`: `Select an end month within 12 months of the start month.`

A missing/inactive/unowned party, or a target outside the reviewer's scope, returns 404. Laravel's error response includes `message`; diagnostic fields depend on application debug configuration. Clients should handle the status, without depending on debug details.

Tenant authentication returns these existing responses:

| Status | Example response |
| --- | --- |
| 400 | `{"message":"Company code missing"}` |
| 401 | `{"message":"Bearer token missing"}` |
| 401 | `{"message":"Invalid token format"}` |
| 401 | `{"message":"Invalid or expired token"}` |
| 401 | `{"message":"User not found"}` |
| 404 | `{"message":"Invalid company code"}` |
| 404 | `{"message":"Tenant not found"}` |
| 403 | `{"message":"Your company account has been deactivated."}` |
| 403 | `{"message":"Subscription expired. You have been logged out."}` |
| 503 | `{"message":"Payment collection planning is unavailable. Complete the payment collection plan migration for this tenant."}` |

## Mobile integration and verification

Use `customers` for the party picker and `can_submit`/monthly `can_edit` to enable planning controls. Show `own_pending_amount` for the user's pending target, `forwarded_amount` after forwarding and `planned` after final approval. Show `pending_approver` when pending and `review` only to render authorized review controls. Calculate achievement as `actual / planned * 100` only when planned is positive; otherwise show an unavailable value, matching the web screen. Refresh after every write and after a 422 stale-version error.

Import `docs/Dec-2026-payment-collection.postman_collection.json`; set `base_url`, `company_code`, `mobile_token`, `customer_id`, `plan_id`, `submission_version` and `collection_month`. The collection month defaults to December 2026 for these examples and must be advanced when that month is no longer future.

Automated tests use database query doubles, without production writes, to check ownership locking, immutable outstanding snapshots, pending responses, amount/month validation, approved/forwarded locks, review scope and stale versions. Run `vendor/bin/phpunit --do-not-cache-result tests/Unit/PaymentCollectionPlanApiTest.php`. Real tenant/device acceptance testing still requires valid mobile credentials and a provisioned tenant database.

## Mobile screen dashboard and save action

The attached Payment Collection screen uses the dashboard and bulk-save endpoints. The existing report, submission and approval endpoints remain available. Draft fields are additive to report/dashboard responses.

| Method | Path | Screen purpose |
| --- | --- | --- |
| GET | `/payment-collection-plans/dashboard` | Selected-month cards, three-month trend, searchable party rows and footer totals |
| POST | `/payment-collection-plans/bulk-store` | Save the edited party inputs using the existing submission workflow |

### Screen field mapping

| Screen element | Response field |
| --- | --- |
| Month selector and planning heading | `selected_month`, `month_label` |
| Total Outstanding banner | `summary.total_outstanding` |
| Collection Target card and Total Planned label | `summary.collection_target` |
| Collected card | `summary.collected_amount` |
| Pending card | `summary.pending_collection` |
| Achievement ring | `summary.achievement_percent` |
| Monthly Collection Trend | `monthly_trend`, oldest month first |
| Search Party Name | `search` query, matches name or party code |
| Filter button choices | `filter_options.employees`, `filter_options.states` |
| Party name and location | `parties[].name`, `city`, `state` |
| Party Outstanding Amount | `parties[].outstanding_amount` |
| Collection Plan input | `parties[].input_amount`; enable only when `can_edit=true` |
| Approved Collection Plan | `parties[].collection_plan` |
| Party Achievement badge | `parties[].achievement_percent` |
| Bottom totals | `footer_totals` |
| Save Collection Plan button | POST `/payment-collection-plans/bulk-store` with edited rows only |

The screen's sample amounts and percentages are illustrative. API achievement uses actual collection divided by the approved plan, multiplied by 100; no approved plan gives null. Achievement can exceed 100%; the app may cap only the visual bar/ring at 100. Display null as unavailable. Pending collection is `max(approved plan - actual collection, 0)` and is different from a target awaiting approval.

The banner, party `outstanding_amount` and footer outstanding use the existing latest closing balance. `monthly_outstanding` separately exposes the existing month-end snapshot/upcoming-month fallback, and `outstanding_at_planning` exposes the first-submission snapshot. These can differ and should not be substituted for each other. Totals retain the web report's sum behavior; a missing individual outstanding stays null. Monthly outstanding totals are null if no row has a monthly balance.

Approved targets remain locked, even in future months. Current/past months remain read-only for planning. In November 2026, select December 2026 to add a new plan. The dashboard defaults to the server's current month, making it useful for monitoring; `can_plan_selected_month` only describes the month, while each row's `can_edit` is the authoritative edit flag.

`input_amount` shows a forwarded submission, otherwise the user's own pending submission, otherwise the approved plan. Pending input amounts do not inflate approved target cards or approved footer plan totals. `summary.submitted_amount_awaiting_approval` sums pending amounts visible through those existing fields, and does not disclose team pending amounts the existing report withholds. Unsaved input changes and their preview total are local mobile state until submitted.

Statuses are `not_planned`, `pending`, `forwarded`, `approved`, or `awaiting_review`. A review-only row has null amounts except authorized review information and is excluded from monetary totals, matching web scope. Use `review` for approval actions and the existing PATCH review endpoint.

### Dashboard request and complete response

```http
GET /api/payment-collection-plans/dashboard?month=2026-11&search=Agro&page=1
Authorization: Bearer <mobile token>
X-Company-Code: <company code>
Accept: application/json
```

Optional fields are `month` (`YYYY-MM`, defaults to current month), `search` (up to 150 characters), `employee`, `state`, `party` and `page`. Employee/state/party/page validation matches the report endpoint. The trend always includes the selected month and two preceding months. The server trims search text and matches names/codes case-insensitively before pagination. Filters and search apply consistently to summary cards, trend, rows and footer totals. Totals cover all matching own/team rows, not just the current page. Each page has 30 rows. An empty search result has empty parties, zero approved/actual totals, null monthly outstanding and null achievement.

Illustrative 200 response with server month November 2026:

```json
{
  "message": "Payment collection dashboard retrieved.",
  "data": {
    "selected_month": "2026-11",
    "month_label": "November 2026",
    "current_month": "2026-11",
    "can_plan_selected_month": false,
    "filters": {
      "month": "2026-11",
      "search": "Agro",
      "page": "1"
    },
    "summary": {
      "total_outstanding": 325000,
      "monthly_outstanding": 320000,
      "collection_target": 100000,
      "collected_amount": 31000,
      "pending_collection": 69000,
      "achievement_percent": 31,
      "submitted_amount_awaiting_approval": 0
    },
    "monthly_trend": [
      {
        "month": "2026-09",
        "label": "Sep 2026",
        "planned_amount": 100000,
        "collected_amount": 85000,
        "pending_collection": 15000,
        "achievement_percent": 85.0
      },
      {
        "month": "2026-10",
        "label": "Oct 2026",
        "planned_amount": 100000,
        "collected_amount": 90000,
        "pending_collection": 10000,
        "achievement_percent": 90.0
      },
      {
        "month": "2026-11",
        "label": "Nov 2026",
        "planned_amount": 100000,
        "collected_amount": 31000,
        "pending_collection": 69000,
        "achievement_percent": 31.0
      }
    ],
    "parties": [
      {
        "customer_id": 42,
        "name": "Example Agro",
        "code": "P42",
        "city": "Indore",
        "state": "Madhya Pradesh",
        "employee": "Employee One",
        "latest_outstanding": "325000.00",
        "outstanding_amount": "325000.00",
        "monthly_outstanding": "320000.00",
        "outstanding_at_planning": "330000.00",
        "collection_plan": "100000.00",
        "input_amount": "100000.00",
        "collected_amount": 31000,
        "pending_collection": 69000,
        "achievement_percent": 31,
        "can_edit": false,
        "status": "approved",
        "pending_approver": "Manager One",
        "review": null,
        "draft_amount": null,
        "draft_updated_at": null,
        "has_draft": false,
        "submission_status": "approved",
        "submitted_amount": null
      }
    ],
    "footer_totals": {
      "outstanding_amount": 325000,
      "monthly_outstanding": 320000,
      "collection_plan": 100000,
      "collected_amount": 31000,
      "achievement_percent": 31
    },
    "filter_options": {
      "employees": [
        {
          "id": 10,
          "name": "Employee One"
        }
      ],
      "states": [
        {
          "id": 5,
          "name": "Madhya Pradesh"
        }
      ]
    },
    "pagination": {
      "current_page": 1,
      "per_page": 30,
      "total": 1,
      "last_page": 1
    },
    "pending_approval_count": 0
  }
}
```

### Save Collection Plan request and complete response

```http
POST /api/payment-collection-plans/bulk-store
Authorization: Bearer <mobile token>
X-Company-Code: <company code>
Accept: application/json
Content-Type: application/json
```

```json
{
  "plans": [
    {
      "customer_id": 42,
      "collection_month": "2026-12",
      "planned_amount": "25000.00"
    },
    {
      "customer_id": 43,
      "collection_month": "2026-12",
      "planned_amount": "10000.00"
    }
  ]
}
```

Send 1–360 rows, with each customer appearing once. Each row requires `customer_id`, `collection_month` and `planned_amount` with the same format as the single-submit API. Only send changed, editable rows, including zero when the user intentionally submits zero. Entire-batch shape/format errors return 422 before any writes. Each valid row then runs through the existing single-submit transaction and approval rules independently. It is not an all-or-nothing transaction across parties.

A processed batch returns 200 even when some rows fail. Always inspect `saved`, `failed`, and each `success` value. A row with invalid ownership returns a row-level 404; a month/edit-lock business error returns row-level 422 with `errors`. Successful rows are submitted for approval, rather than immediately becoming approved targets. Refresh the dashboard after saving and retain failed inputs for correction; do not blindly retry successful rows.

Example partial-success response:

```json
{
  "message": "Collection plan submissions processed.",
  "data": {
    "saved": 1,
    "failed": 1,
    "results": [
      {
        "index": 0,
        "customer_id": 42,
        "success": true,
        "message": "Collection target submitted to your reporting manager for approval.",
        "data": {
          "id": 7,
          "customer_id": 42,
          "collection_month": "2026-12",
          "planned_amount": "0.00",
          "pending_amount": "25000.00",
          "outstanding_at_planning": "325000.00",
          "previous_month_end_outstanding": null,
          "status": "pending"
        }
      },
      {
        "index": 1,
        "customer_id": 43,
        "success": false,
        "status": 404,
        "message": "Party not found or unavailable for planning."
      }
    ]
  }
}
```

Authentication and unavailable-schema errors use the same JSON responses documented above. No payment posting, approval, ledger resolution or month-end capture logic changes are introduced by these screen endpoints.

## Save as draft and final save

`save_as` is optional on POST `/payment-collection-plans` and `/payment-collection-plans/bulk-store`:

| Value | Behavior |
| --- | --- |
| `draft` | Save the logged-in user's private working amount; do not submit it for approval |
| `final` | Run the existing target submission workflow; status becomes pending approval |
| Omitted | Same as `final`, preserving existing mobile integrations |

Drafts use the same party ownership, active-party, future-month, non-negative amount and approved/forwarded lock restrictions as planning. Draft save only writes private server-side JSON files; it does not create/update a submitted plan, snapshot outstanding, generate a submission version, change reviewers, or affect approved totals, actual collection, accuracy or pending approval counts. Reporting managers and other employees cannot read another user's drafts. Draft reads also require the party still to be active and owned by that user.

### Save one draft

```http
POST /api/payment-collection-plans
```

```json
{
  "customer_id": 42,
  "collection_month": "2026-12",
  "planned_amount": "25000.00",
  "save_as": "draft"
}
```

200 response:

```json
{
  "message": "Collection plan saved as draft.",
  "data": {
    "id": "33333333-3333-4333-8333-333333333333",
    "customer_id": 42,
    "collection_month": "2026-12",
    "planned_amount": "25000.00",
    "status": "draft",
    "updated_at": "2026-11-28 09:00:00"
  }
}
```

Here `id` is a UUID identifying a private file-backed draft, and `planned_amount` is the draft amount. Do not use this ID for approval endpoints. Saving again replaces the user's draft amount for that same customer/month; zero is a valid draft.

### Retrieve my drafts

```http
GET /api/payment-collection-plans/drafts?collection_month=2026-12&page=1
```

Optional filters: `collection_month` (`YYYY-MM`), `customer_id` (positive integer), and `page` (positive integer). Results are ordered by month descending, then customer ID, with 30 per page. No employee filter can expose another user's drafts. Older drafts can be read but cannot be submitted once their month is current/past.

200 response:

```json
{
  "message": "Collection plan drafts retrieved.",
  "data": {
    "items": [
      {
        "id": "33333333-3333-4333-8333-333333333333",
        "customer_id": 42,
        "collection_month": "2026-12",
        "planned_amount": "25000.00",
        "status": "draft",
        "updated_at": "2026-11-28 09:00:00"
      }
    ],
    "pagination": {
      "current_page": 1,
      "per_page": 30,
      "total": 1,
      "last_page": 1
    }
  }
}
```

The existing report also adds `draft_amount` and `draft_updated_at` to each monthly cell, visible only on the owner's party rows. Dashboard party rows add `draft_amount`, `draft_updated_at`, `has_draft`, `submission_status` and `submitted_amount`. The last two preserve visibility of the submitted state separately from draft editing. An editable draft overrides `input_amount` and sets display `status=draft`; approved/forwarded/current/past rows remain non-editable and retain their underlying submitted status. No draft adds to monetary summaries. Missing drafts return null draft fields and `has_draft=false`.

### Final save

Submit the exact reviewed amount from the mobile form:

```http
POST /api/payment-collection-plans
```

```json
{
  "customer_id": 42,
  "collection_month": "2026-12",
  "planned_amount": "25000.00",
  "save_as": "final"
}
```

200 response:

```json
{
  "message": "Collection target submitted to your reporting manager for approval.",
  "data": {
    "id": 7,
    "customer_id": 42,
    "collection_month": "2026-12",
    "planned_amount": "0.00",
    "pending_amount": "25000.00",
    "outstanding_at_planning": "325000.00",
    "previous_month_end_outstanding": null,
    "status": "pending"
  }
}
```

Final save is a submission for approval, not final approval. It does not require a previously saved draft. The API requires the amount explicitly instead of silently submitting potentially changed draft contents. Existing manager/sub-admin routing and editing rules remain unchanged. Only successful submissions clear the same user's matching customer/month/amount draft. A different draft amount is retained to avoid discarding newer edits. Failed final submissions retain the draft. Outstanding is captured by the existing final submission logic, not when the draft was first saved.

### Save multiple drafts or final targets

Use the existing bulk endpoint with a top-level mode applying to every row:

```http
POST /api/payment-collection-plans/bulk-store
```

```json
{
  "save_as": "draft",
  "plans": [
    {
      "customer_id": 42,
      "collection_month": "2026-12",
      "planned_amount": "25000.00"
    }
  ]
}
```

200 response:

```json
{
  "message": "Collection plan submissions processed.",
  "data": {
    "saved": 1,
    "failed": 0,
    "results": [
      {
        "index": 0,
        "customer_id": 42,
        "success": true,
        "message": "Collection plan saved as draft.",
        "data": {
          "id": "33333333-3333-4333-8333-333333333333",
          "customer_id": 42,
          "collection_month": "2026-12",
          "planned_amount": "25000.00",
          "status": "draft",
          "updated_at": "2026-11-28 09:00:00"
        }
      }
    ]
  }
}
```

For final save, change only `save_as` to `final`; each successful result uses the final-submission response above. Omission still means final save. The existing 1–360 row limit, distinct-customer requirement, pre-write format validation and independent per-row success/failure behavior remain in place. Inspect each result, refresh the dashboard, and retain failed form inputs.

### File storage and availability

Drafts are stored as private JSON files under `storage/app/private/payment-collection-drafts`. No new tables, columns or migrations are needed. Files are keyed by database connection, tenant database and user, use file locks with atomic replacement, and retain their values without cache expiration. Draft IDs are UUID strings, separate from numeric submitted-plan IDs.

Keep this directory writable by the application and preserve it across deployments and server restarts. If the application runs on multiple servers, use a shared persistent volume with file locking so all instances see the same drafts. Include this directory in backups; deleting these files removes drafts. Final submissions continue to use the existing database tables and approvals.

If the directory cannot be created or written, explicit draft saves and draft listing return 503:

```json
{
  "message": "Collection plan drafts are unavailable. Check server file-storage permissions."
}
```

Invalid `save_as` values return 422 validation errors keyed by `save_as`. Draft ownership failures return 404, and draft month/amount/approved/forwarded errors follow the existing planning validation rules. All requests use the same Bearer token, X-Company-Code and JSON headers documented above.

## Sub admin report visibility

Users with role `sub_admin` can view every active `type=web` party within the current tenant on the web payment collection page and the shared mobile report/dashboard APIs. Party lists, employee/state filter options, summaries, group totals and pagination use that expanded read scope. The employee option `0` filters unassigned parties. Other users retain their existing own/direct-report and authorized-review scope.

Submission and draft saves remain restricted to parties owned by the logged-in user. Approval routing and reviewer authorization remain unchanged; drafts stay private to their owner. No new tables or migrations are introduced by this visibility change.

## Mobile date filter presets

Both GET `/api/payment-collection-plans` and GET `/api/payment-collection-plans/dashboard` accept optional `date_filter`. This adds filtering only; no tables, migrations, approval, submission, ownership, draft storage or editing-window rules change. Existing requests without the new parameters retain their prior defaults and selected-month figures.

| Mobile choice | Query | Effective range with anchor month December 2026 |
| --- | --- | --- |
| Last 3 Months | `date_filter=last_3_months&month=2026-12` | October–December 2026 |
| Last 6 Months | `date_filter=last_6_months&month=2026-12` | July–December 2026 |
| Last 12 Months | `date_filter=last_12_months&month=2026-12` | January–December 2026 |
| This Year | `date_filter=this_year` | January–December of the server's current calendar year |
| Custom Date Range | `date_filter=custom&start_date=2026-07-15&end_date=2026-11-20` | July–November 2026, including those full calendar months |
| Custom Month Range | `date_filter=custom&from_month=2026-07&to_month=2026-11` | July–November 2026 |

Last-N presets include the anchor month plus the preceding N−1 months. `month` is optional and defaults to the server's current month. This Year uses the current calendar year, not a financial year or the year of a historical month selection.

### Requests

```http
GET /api/payment-collection-plans/dashboard?month=2026-12&date_filter=last_3_months
GET /api/payment-collection-plans/dashboard?month=2026-12&date_filter=last_6_months
GET /api/payment-collection-plans/dashboard?month=2026-12&date_filter=last_12_months
GET /api/payment-collection-plans/dashboard?date_filter=this_year
GET /api/payment-collection-plans/dashboard?date_filter=custom&start_date=2026-07-15&end_date=2026-11-20
GET /api/payment-collection-plans?date_filter=custom&from_month=2026-07&to_month=2026-11&view=party
```

Use the existing Authorization, X-Company-Code and Accept headers. Dashboard search, employee, state, party and page parameters still work together with date filters. The detailed report retains its existing view/grouping options. The existing web page's from/to month inputs remain unchanged.

For Reset, remove `date_filter`, `start_date`, `end_date`, `from_month` and `to_month`. Keeping `month` retains the dashboard's selected month and restores its three-month trend. The unfiltered report still defaults to previous/current/next month. Explicit report `from_month`/`to_month` filters continue to work without `date_filter`; the dashboard also accepts a complete explicit month pair.

### Response additions

The response adds `data.date_range` with the resolved range. Example for Last 6 Months with December 2026 selected:

```json
{
  "filter": "last_6_months",
  "from_month": "2026-07",
  "to_month": "2026-12",
  "start_date": "2026-07-01",
  "end_date": "2026-12-31",
  "granularity": "month",
  "selected_month": "2026-12"
}
```

Both APIs add `data.range_summary` containing `collection_target`, `collected_amount`, `pending_collection` and `achievement_percent` for the full resolved range. These use approved planned amounts and existing actual collection values; private drafts remain excluded. Pending is `max(sum(planned) - sum(actual), 0)`; achievement is `sum(actual) / sum(planned) * 100`, or null when no positive target exists.

On the dashboard:

- `monthly_trend` includes every month in the range, oldest first, rather than always three months.
- `parties[].range_totals` provides the same four aggregate fields for that party across the range. Review-only rows retain unknown/null totals.
- Existing `summary`, `footer_totals` and the party's `collection_plan`, `input_amount`, status and draft controls continue to describe `selected_month`. To show filtered-period cards and party achievements, bind those display elements to `range_summary` and `parties[].range_totals` while a period filter is active. The input remains a single-month target.
- If `month` lies inside the resolved range it stays selected. If it lies outside a custom/This Year range, selection is clamped to the nearest boundary month. The response's `selected_month` and `month_label` identify the actual selected month.
- Latest outstanding is a balance, not a flow: it retains its existing latest-balance meaning and is not summed repeatedly across months. Monthly snapshots retain their existing calculation.

### Validation and monthly granularity

Custom dates are normalized to full calendar months because the underlying targets and reports are monthly. For example, July 15–November 20 reads July 1–November 30; it does not prorate targets or cut payments at partial-month dates. The effective dates are explicit in `date_range`.

The existing maximum is 12 inclusive months. Invalid dates, reversed ranges, incomplete custom pairs, conflicting custom date/month pairs, unsupported presets and ranges exceeding 12 months return JSON 422 validation errors. With `start_date`/`end_date`, explicitly send `date_filter=custom`. Do not combine a Last-N/This Year preset with explicit `from_month`/`to_month` values. Do not send both date and month pairs for Custom.

These filters do not change editing permissions. The screen's editing-window message remains an independent feature; no new 15th–25th restriction is introduced by the filter API.
