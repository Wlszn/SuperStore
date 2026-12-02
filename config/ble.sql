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

ALTER TABLE ble_readings ENABLE ROW LEVEL SECURITY;

CREATE OR REPLACE VIEW ble_latest_readings WITH (security_invoker = true) AS
SELECT DISTINCT ON (mac)
  id, mac, temperature, humidity, illuminance, motion, battery, recorded_at
FROM ble_readings
ORDER BY mac, recorded_at DESC, id DESC;

GRANT SELECT ON ble_latest_readings TO service_role;

-- BLE sensor page: one sensor's readings over the last p_hours, averaged per p_bucket_minutes,
-- so a 7-day chart gets about 80 points instead of every reading.
-- motion = true if motion was detected at least once in that bucket.
CREATE OR REPLACE FUNCTION ble_history(p_mac varchar, p_hours int, p_bucket_minutes int)
RETURNS TABLE (bucket timestamptz, temperature numeric, humidity numeric, illuminance numeric, motion boolean, readings int)
LANGUAGE sql STABLE AS $$
  SELECT to_timestamp(floor(extract(epoch FROM recorded_at) / (p_bucket_minutes * 60)) * (p_bucket_minutes * 60)),
         round(avg(temperature), 1), round(avg(humidity), 1), round(avg(illuminance), 1),
         bool_or(motion), count(*)::int
  FROM ble_readings
  WHERE mac = p_mac AND recorded_at >= now() - make_interval(hours => p_hours)
  GROUP BY 1
  ORDER BY 1;
$$;
REVOKE ALL ON FUNCTION ble_history(varchar, int, int) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION ble_history(varchar, int, int) TO service_role;
