-- OPTIONAL: disposable demo databases only. Run after checkout.sql and reports.sql.
-- Uses reserved example.invalid addresses; no real customer account is modified.
-- Rollback is intentional: inspect results, then change ROLLBACK to COMMIT to keep them.
BEGIN;
INSERT INTO customers (name, email, password_hash)
SELECT 'Report demo ' || n, 'report-demo-' || n || '@example.invalid', '!disabled'
FROM generate_series(1, 8) n ON CONFLICT (email) DO NOTHING;
WITH demo AS (
 SELECT id, row_number() OVER (ORDER BY id) AS n FROM customers
 WHERE email LIKE 'report-demo-%@example.invalid'
), receipts AS (
 INSERT INTO purchases (customer_id, total, purchased_at, request_key)
 SELECT CASE WHEN day % 4 = 0 THEN NULL ELSE c.id END, 0,
 ((current_date - day)::timestamp + interval '14 hours') AT TIME ZONE 'America/Toronto',
 'reports-demo-' || current_date || '-' || day || '-' || c.id
 FROM generate_series(0, 59) day CROSS JOIN demo c
 WHERE day % 7 <> 6 AND (day < 10 OR c.n <= 4)
 ON CONFLICT (request_key) DO NOTHING RETURNING id
)
INSERT INTO purchase_items (purchase_id, product_id, name, unit_price, quantity)
SELECT r.id, p.id, p.name, p.price, 1
FROM receipts r CROSS JOIN LATERAL (SELECT id, name, price FROM products ORDER BY id LIMIT 3) p;
UPDATE purchases pu SET total = x.total FROM (
 SELECT pi.purchase_id, SUM(pi.unit_price * pi.quantity) AS total FROM purchase_items pi
 JOIN purchases p ON p.id = pi.purchase_id WHERE p.request_key LIKE 'reports-demo-%' GROUP BY pi.purchase_id
) x WHERE pu.id = x.purchase_id;
SELECT count(*) AS demo_purchases FROM purchases WHERE request_key LIKE 'reports-demo-%';
ROLLBACK;
