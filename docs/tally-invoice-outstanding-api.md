# Tally Invoice Outstanding API

Import invoice-wise outstanding values from Tally using the existing Tally login, tenant selection, `Data` array and JSON response structure. This is an independent import: it does not update sales bills, opening/closing balances, payment credits, payment collection plans or existing reports.

## Endpoint and authentication

```http
POST /api/tally/invoice-outstanding
Authorization: Bearer <Tally access_token>
X-Company-Code: <company_code>
Accept: application/json
Content-Type: application/json
```

Example local base URL: `http://127.0.0.1:8000`. Use the actual server port/domain for your deployment.

Obtain the existing Tally token with:

```http
POST /api/tally/login
Content-Type: application/json
Accept: application/json
```

```json
{
  "company_code": "testing1",
  "login_id": "your-email-or-mobile",
  "password": "your-password"
}
```

Use `access_token` from the login response. Mobile tokens are not accepted by this Tally route. Company/account activation, subscription validity and token checks remain enforced by `EnsureTallyAccessToken`.

## Field mapping

| Tally column | JSON field | Type and requirement |
| --- | --- | --- |
| Party Master ID | `master_id` | Optional string, up to 255 characters. Use the same ID as Party Sync. |
| Sr. No. | `sr_no` | Optional string, up to 255 characters; send `"1"`, not numeric `1` |
| Financial Year | `financial_year` | Required string, up to 20 characters, such as `2026-27` |
| Invoice Date | `invoice_date` | Required date, `YYYY-MM-DD`, years 1000–9999 |
| Invoice No | `invoice_no` | Required string, up to 255 characters |
| Party Name | `party_name` | Required string, up to 255 characters |
| Bill Type | `bill_type` | Required string, up to 100 characters, such as `Sales` |
| Bill Amt | `bill_amount` | Required decimal amount |
| Credit Amt | `credit_amount` | Required decimal amount |
| Pending Amt | `pending_amount` | Required decimal amount |
| Due on | `due_on` | Optional date, `YYYY-MM-DD`, or null |
| Over Due by | `overdue_by` | Optional integer days, 0–2147483647, or null |

`Data` is case-sensitive and must be a nonempty array with no fixed record count limit. Each record accepts only the fields above. Required amount fields accept JSON numbers or numeric strings with at most 13 whole digits and two decimals. Strings are recommended to preserve decimal precision. Zero and negative monetary values are accepted; commas, currency symbols, scientific-notation strings and excess decimal precision are rejected.

The API stores pending amount, financial year and overdue days as supplied. It does not calculate `bill_amount - credit_amount`, infer a financial year, or update overdue days when time passes. Send updated values on subsequent syncs. Nullable optional fields can be omitted; on re-sync omission clears those fields to null.

## Complete import request

```json
{
  "Data": [
    {
      "master_id": "10045",
      "sr_no": "1",
      "financial_year": "2026-27",
      "invoice_date": "2026-11-01",
      "invoice_no": "INV-1001",
      "party_name": "Example Agro",
      "bill_type": "Sales",
      "bill_amount": "50000.00",
      "credit_amount": "20000.00",
      "pending_amount": "30000.00",
      "due_on": "2026-12-01",
      "overdue_by": 13
    },
    {
      "sr_no": "2",
      "financial_year": "2026-27",
      "invoice_date": "2026-12-10",
      "invoice_no": "INV-1002",
      "party_name": "Another Agro",
      "bill_type": "Sales",
      "bill_amount": "25000.00",
      "credit_amount": "0.00",
      "pending_amount": "25000.00",
      "due_on": "2027-01-09",
      "overdue_by": 0
    }
  ]
}
```

Success response, HTTP 200:

```json
{
  "status": true,
  "success": true,
  "count": 2,
  "message": "Data received successfully",
  "data": []
}
```

The envelope matches the existing Tally APIs. For this endpoint, `count` is the number of accepted input records, including updated records, rather than the number of new database rows. Other Tally endpoints keep their existing response behavior.

## Re syncing an invoice

A record is identified by the combination of `financial_year`, `invoice_no`, `party_name` and `bill_type`. Re-sending this identity updates its amounts, invoice date, due date, overdue days, serial number, party master ID and raw payload. It does not create a duplicate. The same invoice number can exist for another party, financial year or bill type. `sr_no` is a display value, not an identity key.

To update the first invoice after another payment:

```json
{
  "Data": [
    {
      "master_id": "10045",
      "sr_no": "1",
      "financial_year": "2026-27",
      "invoice_date": "2026-11-01",
      "invoice_no": "INV-1001",
      "party_name": "Example Agro",
      "bill_type": "Sales",
      "bill_amount": "50000.00",
      "credit_amount": "25000.00",
      "pending_amount": "25000.00",
      "due_on": "2026-12-01",
      "overdue_by": 13
    }
  ]
}
```

The HTTP 200 response has the same envelope with `count: 1`. Records omitted from a sync are retained. Changing an identity field creates a different record; the import does not delete old identities. Repeated identities within one batch are processed in order, so the last entry wins.

Validation checks the entire payload before storing. Database writes use a transaction on the selected tenant connection: if any write fails, the batch is rolled back. The original validated row is retained in `raw_payload`, along with `created_at` and `updated_at` timestamps. Re-sync preserves the original creation time.

## Error responses

Invalid payload, HTTP 422. Example for an empty invoice number:

```json
{
  "status": false,
  "message": "Validation failed",
  "errors": {
    "Data.0.invoice_no": [
      "The Data.0.invoice_no field is required."
    ]
  }
}
```

Validation messages can vary with application localization; clients should use the error field keys and HTTP status.

Missing/invalid Tally credentials, HTTP 401:

```json
{
  "status": false,
  "message": "Invalid or expired token"
}
```

The existing middleware also returns 401 for missing company code/token, invalid company code, inactive/expired company, missing tenant, invalid token format, or missing/inactive user, with the corresponding existing message.

Database/import failure, HTTP 500:

```json
{
  "status": false,
  "message": "Something went wrong"
}
```

Details are logged server-side rather than exposed in the API response.

## Migration and deployment

The new table is `tally_invoice_outstandings`. Only this table is added; existing Tally tables and business calculations are unchanged.

Migrations follow the existing central and tenant directory structure:

- `database/migrations/2026_12_14_000001_create_tally_invoice_outstandings_table.php`
- `database/migrations/tenant/2026_12_14_000001_create_tally_invoice_outstandings_table.php`

For an applicable central/default database:

```bash
php artisan migrate --path=database/migrations/2026_12_14_000001_create_tally_invoice_outstandings_table.php
```

For a specific tenant, replace the tenant ID:

```bash
php artisan tenants:migrate --tenants=YOUR_TENANT_ID --path=database/migrations/tenant/2026_12_14_000001_create_tally_invoice_outstandings_table.php
```

For existing tables, run the following upgrade on the central database and each applicable tenant before importing. Existing rows start with a null `master_id` until re-synced.

```bash
php artisan migrate --path=database/migrations/2026_12_26_000001_add_master_id_to_tally_invoice_outstandings_table.php
php artisan tenants:migrate --tenants=YOUR_TENANT_ID --path=database/migrations/tenant/2026_12_26_000001_add_master_id_to_tally_invoice_outstandings_table.php
```

The Tally import writes to the tenant selected by `X-Company-Code`; the migration must be present in that tenant database before importing. Migrations are included but have not been run as part of implementation. This addition supplies an import endpoint only; it does not automatically surface these records in existing pages or mobile reports.

Postman examples are in `Tally_APIs_Postman_Collection.json` → **Tally Invoice Outstanding**. Use the existing `base_url`, `company_code` and Tally `token` collection variables.
