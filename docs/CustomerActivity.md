# Customer activity report

The report reads actual Supabase purchase records only. Apply `config/customer_activity.sql` after the base schema for the database aggregate function. Until that function is installed, the report reads the purchases table with ID-based pagination, including all earlier history for first-purchase classification. Fallback occurs only for a missing function (PGRST202); database/network errors remain errors. The function is restricted to the server service role and the controller requires an administrator. No customer names, emails or IDs are exposed in report responses.

Open `/reports` → Customer activity. `/reports/customers` supports `mode=range&from=YYYY-MM-DD&to=YYYY-MM-DD` or `mode=day&day=YYYY-MM-DD`. The default is 30 inclusive days in America/Toronto. Periods are limited to 366 days. `/api/reports/customers` returns the same report as JSON; `/reports/customers/export` exports date, purchases, distinct member customers and guest purchases per day. CSV uses the applied page filters. Changing the active dates shows a notice and disables export until Show report applies them. Downloads show progress, prevent duplicate clicks, and report expired access or failed requests in the top-right notification. Database failures preserve the selected dates in a retry link.

A customer is a distinct non-null `customer_id` in purchases. New means their first-ever purchase is inside the selected period; returning means they purchased before it. Guests (including purchases whose account was deleted) are separate purchases, never guessed to be distinct people. Crowding means checkout count, not physical occupancy. All dates, including zeros and all ties, are included. Daily customer counts must not be summed to obtain the period's distinct count.

## Verification

Run `php -n tests/customer-activity.php` and `php -n tests/customer-activity-source.php`. For a disposable PostgreSQL runtime, run `npm install --prefix state/phase4-tools --no-audit --no-fund @electric-sql/pglite`, then `node tests/customer-activity-sql.mjs`. Run `node tests/customer-activity-ui.mjs` for export and filter interactions. Tests cover repeated members, lifetime history, guests, both date endpoints, DST, zero days, ties, authorization, bad inputs and safe database failures.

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

## Iulia’s scope and handoff

- #42: model/controller and restricted aggregate SQL; distinct members, guest purchases and total purchases.
- #43: lifetime first-purchase classification; new + returning = total; definitions, specification table and chart.
- #44: every day including zeros; all tied busiest/quietest dates; highlighted daily bar chart.
- #45: shared admin layout, day/range filters, five summary cards, both charts, daily table and CSV; notifications and recoverable errors.

The implementations and isolated tests are present. On November 29, 2026, the live purchases were read without modifying records: October 31–November 29 yielded 15 purchases, 3 distinct members (3 new, 0 returning), and 3 guest purchases; November 29 alone yielded zero. Every daily row and total was independently compared with PostgreSQL using the same live records. These counts describe that verification time and will change with purchases. The SQL migration remains recommended for performance, followed by review and merge. Sam’s forthcoming interface still needs to be compared against this list when received. BLE work is separate from these four customer-report issues.

The old mock router has been replaced by the actual application, including normal administrator sign-in. There is no sample-data fallback for the report. Test fixtures remain isolated in automated tests. The new/returning summary table has its own width rules so it does not inherit the inventory table’s 760px minimum width or horizontal scrollbar.

Local PHP must load both `curl` (Supabase requests) and `mbstring` (account validation). Check `php -m`; when using `php -n`, explicitly enable both extensions. A missing mbstring extension can make signup return a PHP error instead of JSON.
