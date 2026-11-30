# Customer activity report

Apply `config/customer_activity.sql` in the Supabase SQL editor after the base schema. The function is restricted to the server service role; the controller requires an administrator. No customer names, emails or IDs are exposed.

Open `/reports` → Customer activity. `/reports/customers` supports `mode=range&from=YYYY-MM-DD&to=YYYY-MM-DD` or `mode=day&day=YYYY-MM-DD`. The default is 30 inclusive days in America/Toronto. Periods are limited to 366 days. `/api/reports/customers` returns the same report as JSON; `/reports/customers/export` exports date, purchases, distinct member customers and guest purchases per day. CSV uses the applied page filters, not unsubmitted form changes.

A customer is a distinct non-null `customer_id` in purchases. New means their first-ever purchase is inside the selected period; returning means they purchased before it. Guests (including purchases whose account was deleted) are separate purchases, never guessed to be distinct people. Crowding means checkout count, not physical occupancy. All dates, including zeros and all ties, are included. Daily customer counts must not be summed to obtain the period's distinct count.

## Verification

Run `php -n tests/customer-activity.php`. For a disposable PostgreSQL runtime, run `npm install --prefix state/phase4-tools --no-audit --no-fund @electric-sql/pglite`, then `node tests/customer-activity-sql.mjs`. Tests cover repeated members, lifetime history, guests, both date endpoints, DST, zero days, ties, authorization, bad inputs and safe database failures.

For live verification after applying the migration, compare the JSON totals to these queries in Supabase (replace the sample dates). This live comparison remains a deployment check.

```sql
SELECT count(*) AS purchases, count(DISTINCT customer_id) AS customers,
       count(*) FILTER (WHERE customer_id IS NULL) AS guest_purchases
FROM purchases
WHERE purchased_at >= ('2026-11-02'::timestamp AT TIME ZONE 'America/Toronto')
  AND purchased_at < ('2026-11-05'::timestamp AT TIME ZONE 'America/Toronto');
SELECT customer_activity_report('2026-11-02', '2026-11-04');
```

`config/reports_demo.sql` is an optional, rollback-by-default fixture for a disposable database. Do not run it against real store records. The repository does not automatically insert demo purchases.
