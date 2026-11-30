import { PGlite } from '../state/phase4-tools/node_modules/@electric-sql/pglite/dist/index.js';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
const db = new PGlite();
await db.exec(`CREATE ROLE anon; CREATE ROLE authenticated; CREATE ROLE service_role;
CREATE TABLE purchases (customer_id integer, purchased_at timestamptz NOT NULL);
INSERT INTO purchases VALUES
(1,'2026-11-01T04:00:00Z'), -- before period, returning
(1,'2026-11-02T05:00:00Z'), -- midnight in Montreal after DST
(1,'2026-11-02T16:00:00Z'), -- same customer counted once
(2,'2026-11-02T04:59:59Z'), -- previous store day, returning
(2,'2026-11-04T17:00:00Z'),
(3,'2026-11-04T05:00:00Z'), -- new customer
(3,'2026-11-04T17:00:00Z'),
(NULL,'2026-11-02T17:00:00Z'),
(NULL,'2026-11-04T17:00:00Z'),
(4,'2026-11-05T05:00:00Z'); -- next midnight, excluded
`);
await db.exec(readFileSync(new URL('../config/customer_activity.sql', import.meta.url), 'utf8'));
const report = async (a,b) => (await db.query('SELECT customer_activity_report($1::date,$2::date) AS report',[a,b])).rows[0].report;
const r = await report('2026-11-02','2026-11-04');
assert.equal(r.customers,3);
assert.equal(r.new_customers,1);
assert.equal(r.returning_customers,2);
assert.equal(r.purchases,7);
assert.equal(r.guest_purchases,2);
assert.deepEqual(r.daily.map(d=>d.purchases),[3,0,4]);
assert.deepEqual(r.daily.map(d=>d.customers),[1,0,2]);
assert.equal(r.new_customers+r.returning_customers,r.customers);
const one = await report('2026-11-04','2026-11-04');
assert.equal(one.customers,2); assert.equal(one.new_customers,1); assert.equal(one.returning_customers,1);
const empty = await report('2026-12-01','2026-12-03');
assert.equal(empty.customers,0); assert.equal(empty.daily.length,3); assert.ok(empty.daily.every(d=>d.purchases===0));
await assert.rejects(()=>report('2026-11-04','2026-11-02'));
await assert.rejects(()=>report('2025-01-01','2026-11-02'));
// Date series must survive the spring DST boundary, with both endpoints included.
assert.equal((await report('2026-03-07','2026-03-10')).daily.length,4);
await db.exec("INSERT INTO purchases VALUES (NULL, '2026-11-03T17:00:00Z'), (NULL, '2026-11-03T18:00:00Z'), (NULL, '2026-11-03T19:00:00Z')");
assert.deepEqual((await report('2026-11-02','2026-11-03')).daily.map(d=>d.purchases),[3,3]);
console.log('PASS: SQL distinct members, guests, lifetime classification, inclusive Montreal days, DST, zeros, ties, invalid ranges');
await db.close();
