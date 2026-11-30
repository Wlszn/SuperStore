-- P4-25: readings from the Minew MSP01 BLE sensor (temperature, humidity, light, motion).
-- Run it in the Supabase SQL Editor after db.sql. Safe to run again.
CREATE TABLE IF NOT EXISTS ble_readings (
  id           INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  mac          VARCHAR(12)  NOT NULL CHECK (mac ~ '^[0-9a-f]{12}$'),  -- lowercase hex, no colons
  temperature  NUMERIC(4,1),                                          -- °C
  humidity     NUMERIC(4,1) CHECK (humidity BETWEEN 0 AND 100),       -- %
  illuminance  NUMERIC(8,1) CHECK (illuminance >= 0),                 -- lux
  motion       BOOLEAN,                                               -- true = motion detected
  battery      SMALLINT     CHECK (battery BETWEEN 0 AND 100),        -- %
  recorded_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_ble_readings_mac_time ON ble_readings (mac, recorded_at DESC);

ALTER TABLE fridge ADD COLUMN IF NOT EXISTS ble_mac VARCHAR(12)
  CHECK (ble_mac IS NULL OR ble_mac ~ '^[0-9a-f]{12}$');
CREATE UNIQUE INDEX IF NOT EXISTS idx_fridge_ble_mac ON fridge (ble_mac) WHERE ble_mac IS NOT NULL;

ALTER TABLE ble_readings ENABLE ROW LEVEL SECURITY;

CREATE OR REPLACE VIEW ble_latest_readings WITH (security_invoker = true) AS
SELECT DISTINCT ON (mac)
  id, mac, temperature, humidity, illuminance, motion, battery, recorded_at
FROM ble_readings
ORDER BY mac, recorded_at DESC, id DESC;

GRANT SELECT ON ble_latest_readings TO service_role;