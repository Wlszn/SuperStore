<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Fridge;
use App\Models\BleReading;
use InvalidArgumentException;
use RuntimeException;

/**
 * Fridge dashboard and per-fridge temperature thresholds.
 *
 *   GET  /dashboard       live gauges, fan and each fridge's threshold (managers only)
 *   POST /thresholds      save one fridge's threshold (managers only, CSRF token required)
 *   GET  /api/thresholds  thresholds as JSON (read by the alert service on the Pi)
 */
class ThresholdController
{
    private Fridge $fridges;

    public function __construct()
    {
        $this->fridges = new Fridge();
    }

    /** GET /dashboard: render the live fridge and BLE dashboards. */
    public function index(): void
    {
        if (!$this->isAdmin()) {
            header('Location: /');
            exit;
        }

        try {
            $fridges = $this->fridges->all();
        } catch (RuntimeException $e) {
            http_response_code(500);
            echo 'Could not load the thresholds. Please try again.';
            return;
        }

        $csrfToken = $this->csrfToken();
        $title = 'Fridges';
        $section = 'fridges';

        require APP_ROOT . '/app/views/dashboard.php';
    }

    /** GET /api/thresholds: all fridges with their current threshold. */
    public function json(): void
    {
        try {
            $this->respond(200, [
                'status'  => 'success',
                'fridges' => $this->fridges->all(),
            ]);
        } catch (RuntimeException $e) {
            $this->respond(500, [
                'status'  => 'error',
                'message' => 'Could not load the thresholds.',
            ]);
        }
    }

    /** POST /thresholds: change one fridge's threshold. */
    public function update(): void
    {
        if (!$this->isAdmin()) {
            $this->respond(403, ['status' => 'error', 'message' => 'Only managers can change the thresholds.']);
            return;
        }

        if (!hash_equals($this->csrfToken(), (string) ($_POST['csrf_token'] ?? ''))) {
            $this->respond(403, ['status' => 'error', 'message' => 'Your session expired. Reload the page and try again.']);
            return;
        }

        // 1. Validate the input, one clear message per problem.
        $errors = [];

        $fridgeId = filter_var($_POST['fridge_id'] ?? null, FILTER_VALIDATE_INT);
        if ($fridgeId === false || $fridgeId < 1) {
            $errors['fridge_id'] = 'Unknown fridge.';
        }

        // Accept "8,5" as well as "8.5" (decimal comma).
        $rawTemp = str_replace(',', '.', trim((string) ($_POST['max_temp'] ?? '')));
        if ($rawTemp === '') {
            $errors['max_temp'] = 'Please enter a temperature.';
        } elseif (!is_numeric($rawTemp)) {
            $errors['max_temp'] = 'The temperature must be a number, for example 8 or 8.5.';
        }

        $rawBleMac = trim((string) ($_POST['ble_mac'] ?? ''));
        $bleMac = $rawBleMac === '' ? null : BleReading::normalizeMac($rawBleMac);
        if ($rawBleMac !== '' && $bleMac === null) {
            $errors['ble_mac'] = 'Choose a valid BLE sensor.';
        }

        if ($errors !== []) {
            $this->respond(422, [
                'status'  => 'error',
                'message' => 'Please fix the highlighted fields and try again.',
                'errors'  => $errors,
            ]);
            return;
        }

        $maxTemp = (float) $rawTemp;

        // 2. Save it.
        try {
            $fridge = $this->fridges->find($fridgeId);
            if ($fridge === null) {
                $this->respond(404, ['status' => 'error', 'message' => 'That fridge does not exist.']);
                return;
            }
            if ($bleMac !== null && $this->fridges->bleMacAssignedToAnotherFridge($bleMac, $fridgeId)) {
                $this->respond(422, [
                    'status'  => 'error',
                    'message' => 'That BLE sensor is already assigned to another fridge.',
                    'errors'  => ['ble_mac' => 'That BLE sensor is already assigned to another fridge.'],
                ]);
                return;
            }
            if (!$this->fridges->updateSettings($fridgeId, $maxTemp, $bleMac)) {
                $this->respond(404, ['status' => 'error', 'message' => 'That fridge does not exist.']);
                return;
            }
        } catch (InvalidArgumentException $e) {
            $this->respond(422, [
                'status'  => 'error',
                'message' => $e->getMessage(),
                'errors'  => ['max_temp' => $e->getMessage()],
            ]);
            return;
        } catch (RuntimeException $e) {
            $this->respond(500, [
                'status'  => 'error',
                'message' => 'Something went wrong on our side. Please try again.',
            ]);
            return;
        }

        $this->respond(200, [
            'status'  => 'success',
            'message' => sprintf('Settings for %s saved.', $fridge['name']),
            'fridge'  => [
                'id'       => $fridgeId,
                'name'     => $fridge['name'],
                'max_temp' => round($maxTemp, 1),
                'ble_mac'  => $bleMac,
            ],
        ]);
    }

    private function isAdmin(): bool
    {
        return isset($_SESSION['customer_id']) && !empty($_SESSION['is_admin']);
    }

    /** One random token per session; the page sends it back with every save. */
    private function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    private function respond(int $status, array $body): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($body);
    }
}