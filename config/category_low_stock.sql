-- P4-7: each category has its own low-stock limit (Products page, inventory report and CSV).
-- A product is low on stock when its units in stock are at or below its category's limit.
-- Run it in the Supabase SQL Editor after db.sql. Safe to run again.
ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS low_stock INT NOT NULL DEFAULT 5 CHECK (low_stock BETWEEN 0 AND 9999);
