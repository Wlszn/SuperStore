<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\BleReading;
use InvalidArgumentException;
use RuntimeException;

class BleApiController
{
    /** History ranges of the BLE sensor page: [hours shown, minutes per chart point]. */
    private const RANGES = ['1h' => [1, 1], '24h' => [24, 15], '7d' => [168, 120]];
    /** Rows in the "Latest readings" table of the BLE sensor page. */
    private const RECENT_ROWS = 20;
    /** Rows per Supabase request during the CSV export (its limit is 1000). */
    private const EXPORT_PAGE = 1000;

    private BleReading $readings;

    public function __construct()
    {
        $this->readings = new BleReading();
    }

    /**
     * POST /api/ble-readings with a JSON body, sent by scripts/ble.py:
     * {"mac": "c300455da512", "temp": 22.4, "hum": 41.0, "lux": 310, "motion": true, "battery": 95}
     * Only "mac" is required; a value the sensor has not sent yet is null or left out.
     */
    public function store(): void
    {
        $data = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($data)) {
            jsonResponse(400, [
                'status'  => 'error',
                'message' => 'Send a JSON body like {"mac":"c300455da512","temp":22.4,"hum":41.0,"lux":310,"motion":true,"battery":95}.',
            ]);
            return;
        }

        // 1. Validate the input, one clear message per problem.
        $errors = [];

        $mac = isset($data['mac']) && is_string($data['mac']) ? BleReading::normalizeMac($data['mac']) : null;
        if ($mac === null) {
            $errors['mac'] = "'mac' must be the sensor's MAC address, such as C3:00:45:5D:A5:12.";
        }
        foreach (['temp', 'hum', 'lux'] as $field) {
            if (isset($data[$field]) && !is_int($data[$field]) && !is_float($data[$field])) {
                $errors[$field] = "'$field' must be a number or null.";
            }
        }
        if (isset($data['battery']) && !is_int($data['battery'])) {
            $errors['battery'] = "'battery' must be a whole number or null.";
        }
        if (isset($data['motion']) && !is_bool($data['motion'])) {
            $errors['motion'] = "'motion' must be true, false or null.";
        }

        if ($errors !== []) {
            jsonResponse(422, [
                'status'  => 'error',
                'message' => 'The reading is incomplete.',
                'errors'  => $errors,
            ]);
            return;
        }

        // 2. Save it.
        try {
            $reading = $this->readings->record(
                $mac,
                isset($data['temp']) ? (float) $data['temp'] : null,
                isset($data['hum']) ? (float) $data['hum'] : null,
                isset($data['lux']) ? (float) $data['lux'] : null,
                $data['motion'] ?? null,
                $data['battery'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            jsonResponse(422, ['status' => 'error', 'message' => $e->getMessage()]);
            return;
        } catch (RuntimeException $e) {
            jsonResponse(500, ['status' => 'error', 'message' => 'Could not save the reading.']);
            return;
        }

        jsonResponse(201, ['status' => 'success', 'reading' => $reading]);
    }

    /**
     * GET /api/ble-readings/latest[?mac=c300455da512]: the newest reading.
     * 'reading' is null until the sensor has sent something.
     */
    public function latest(): void
    {
        $mac = null;
        if (isset($_GET['mac']) && $_GET['mac'] !== '') {
            $mac = is_string($_GET['mac']) ? BleReading::normalizeMac($_GET['mac']) : null;
            if ($mac === null) {
                jsonResponse(422, ['status' => 'error', 'message' => "'mac' must be a MAC address."]);
                return;
            }
        }

        try {
            jsonResponse(200, ['status' => 'success', 'reading' => $this->readings->latest($mac)]);
        } catch (RuntimeException $e) {
            jsonResponse(500, ['status' => 'error', 'message' => 'Could not load the latest reading.']);
        }
    }

    /**
     * GET /ble: the BLE sensor page (managers only). It shows the sensor set in
     * BLE_SENSOR_MAC (.env); public/assets/js/ble-page.js fills it in.
     */
    public function page(): void
    {
        if (!isset($_SESSION['customer_id']) || empty($_SESSION['is_admin'])) {
            header('Location: /');
            exit;
        }

        $mac = BleReading::normalizeMac($_ENV['BLE_SENSOR_MAC'] ?? '');
        $title = 'BLE sensor';
        $section = 'ble';

        require APP_ROOT . '/app/views/ble.php';
    }

    /**
     * GET /api/ble-readings/history?range=1h|24h|7d[&mac=c300455da512]: the chart data of the
     * BLE sensor page, averaged per chart point, plus when motion was last detected.
     * Without ?mac= it uses BLE_SENSOR_MAC from .env.
     */
    public function history(): void
    {
        $range = $_GET['range'] ?? '24h';
        if (!is_string($range) || !isset(self::RANGES[$range])) {
            jsonResponse(422, ['status' => 'error', 'message' => "'range' must be 1h, 24h or 7d."]);
            return;
        }

        $rawMac = $_GET['mac'] ?? ($_ENV['BLE_SENSOR_MAC'] ?? '');
        $mac = is_string($rawMac) ? BleReading::normalizeMac($rawMac) : null;
        if ($mac === null) {
            jsonResponse(422, ['status' => 'error', 'message' => 'Set BLE_SENSOR_MAC in .env or send ?mac=.']);
            return;
        }

        [$hours, $bucketMinutes] = self::RANGES[$range];
        try {
            jsonResponse(200, [
                'status'         => 'success',
                'mac'            => $mac,
                'range'          => $range,
                'bucket_minutes' => $bucketMinutes,
                'points'         => $this->readings->history($mac, $hours, $bucketMinutes),
                'last_motion_at' => $this->readings->lastMotion($mac),
                'recent'         => $this->readings->recent($mac, self::RECENT_ROWS),
            ]);
        } catch (RuntimeException $e) {
            jsonResponse(500, ['status' => 'error', 'message' => 'Could not load the sensor history.']);
        }
    }

    /**
     * GET /ble/export?range=1h|24h|7d: every reading of the BLE_SENSOR_MAC sensor in that
     * period as a CSV file (managers only). Rows are written as each page of 1000 arrives,
     * so a long period never has to fit in memory.
     */
    public function export(): void
    {
        if (!isset($_SESSION['customer_id']) || empty($_SESSION['is_admin'])) {
            header('Location: /');
            exit;
        }

        $range = $_GET['range'] ?? '24h';
        $mac = BleReading::normalizeMac($_ENV['BLE_SENSOR_MAC'] ?? '');
        if (!is_string($range) || !isset(self::RANGES[$range]) || $mac === null) {
            http_response_code(422);
            echo 'Choose a period of 1h, 24h or 7d, and set BLE_SENSOR_MAC in .env. <a href="/ble">Back</a>';
            return;
        }

        $since = gmdate('Y-m-d\TH:i:s\Z', time() - self::RANGES[$range][0] * 3600);
        try {
            $page = $this->readings->pageSince($mac, $since, 0, self::EXPORT_PAGE);
        } catch (RuntimeException $e) {
            http_response_code(503);
            echo 'Could not load the readings. Please try again. <a href="/ble">Back</a>';
            return;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ble-sensor-' . $mac . '-' . $range . '-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows °C correctly
        fputcsv($out, ['Time', 'Temperature (°C)', 'Humidity (%)', 'Light (lux)', 'Motion', 'Battery (%)'], ',', '"', '');

        $zone = new \DateTimeZone(date_default_timezone_get());
        while ($page !== []) {
            foreach ($page as $r) {
                fputcsv($out, [
                    (new \DateTimeImmutable($r['recorded_at']))->setTimezone($zone)->format('Y-m-d H:i:s'),
                    $r['temperature'],
                    $r['humidity'],
                    $r['illuminance'],
                    $r['motion'] === null ? '' : ($r['motion'] ? 'yes' : 'no'),
                    $r['battery'],
                ], ',', '"', '');
            }
            if (count($page) < self::EXPORT_PAGE) {
                break;
            }
            try {
                $page = $this->readings->pageSince($mac, $since, end($page)['id'], self::EXPORT_PAGE);
            } catch (RuntimeException $e) {
                fputcsv($out, ['Export stopped: the database did not answer. Try again.'], ',', '"', '');
                break;
            }
        }
        fclose($out);
    }

    /** GET /api/ble-readings/sensors: newest reading for each sensor. */
    public function sensors(): void
    {
        try {
            jsonResponse(200, [
                'status'   => 'success',
                'readings' => $this->readings->latestBySensor(),
            ]);
        } catch (RuntimeException $e) {
            jsonResponse(500, ['status' => 'error', 'message' => 'Could not load the sensor readings.']);
        }
    }
}