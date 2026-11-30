-- Run after config/db.sql. Read-only report RPC; safe to reapply.
CREATE INDEX IF NOT EXISTS idx_purchases_report_date ON purchases (purchased_at);
CREATE OR REPLACE FUNCTION customer_activity_report(p_from date, p_to date)
RETURNS jsonb LANGUAGE plpgsql STABLE SET search_path = public AS $$
BEGIN
  IF p_from IS NULL OR p_to IS NULL OR p_from > p_to OR p_to - p_from > 365 THEN
    RAISE EXCEPTION USING ERRCODE = '22023', MESSAGE = 'Choose a valid period of at most 366 days.';
  END IF;
  RETURN (
    WITH period_purchases AS (
      SELECT customer_id, (purchased_at AT TIME ZONE 'America/Toronto')::date AS day
      FROM purchases
      WHERE purchased_at >= (p_from::timestamp AT TIME ZONE 'America/Toronto')
        AND purchased_at < ((p_to + 1)::timestamp AT TIME ZONE 'America/Toronto')
    ), first_purchases AS (
      -- Restrict the history lookup to members active in this period.
      SELECT p.customer_id, min(p.purchased_at) AS first_at FROM purchases p
      WHERE p.customer_id IN (SELECT customer_id FROM period_purchases)
      GROUP BY p.customer_id
    ), customer_types AS (
      SELECT count(*) FILTER (WHERE first_at >= (p_from::timestamp AT TIME ZONE 'America/Toronto'))::int AS new_customers,
             count(*) FILTER (WHERE first_at < (p_from::timestamp AT TIME ZONE 'America/Toronto'))::int AS returning_customers
      FROM first_purchases
    ), days AS (
      SELECT p_from + n AS day FROM generate_series(0, p_to - p_from) n
    ), daily AS (
      SELECT d.day AS date, count(p.day)::int AS purchases,
             count(DISTINCT p.customer_id)::int AS customers,
             count(p.day) FILTER (WHERE p.customer_id IS NULL)::int AS guest_purchases
      FROM days d LEFT JOIN period_purchases p ON p.day = d.day GROUP BY d.day
    )
    SELECT jsonb_build_object(
      'from', p_from, 'to', p_to,
      'customers', (SELECT count(DISTINCT customer_id) FROM period_purchases),
      'guest_purchases', (SELECT count(*) FROM period_purchases WHERE customer_id IS NULL),
      'purchases', (SELECT count(*) FROM period_purchases),
      'new_customers', (SELECT new_customers FROM customer_types),
      'returning_customers', (SELECT returning_customers FROM customer_types),
      'daily', (SELECT jsonb_agg(to_jsonb(d) ORDER BY d.date) FROM daily d)
    )
  );
END;
$$;
REVOKE ALL ON FUNCTION customer_activity_report(date, date) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION customer_activity_report(date, date) TO service_role;
