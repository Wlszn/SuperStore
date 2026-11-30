<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Models\CustomerActivityModel;
use App\Services\ReportPeriod;
use InvalidArgumentException;
use RuntimeException;

class CustomerActivityController extends ReportController
{
    private function allowed(bool $json = false): bool
    {
        header('Cache-Control: no-store');
        if (!$json && empty($_SESSION['customer_id'])) { header('Location: /login'); return false; }
        if (empty($_SESSION['customer_id']) || empty($_SESSION['is_admin'])) {
            jsonResponse(403, ['status' => 'error', 'message' => 'Only store administrators can see reports.']);
            return false;
        }
        return true;
    }

    public function report(): void
    {
        if (!$this->allowed(true)) return;
        try {
            [, $from, $to] = ReportPeriod::read($_GET);
            $report = (new CustomerActivityModel())->activity($from, $to);
            jsonResponse(200, ['status' => 'ok'] + $report);
        } catch (InvalidArgumentException $e) {
            jsonResponse(422, ['status' => 'error', 'message' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            error_log('Customer activity: ' . $e->getMessage());
            jsonResponse(503, ['status' => 'error', 'message' => 'Customer activity is temporarily unavailable. Please try again.']);
        }
    }

    public function page(): void { $this->pending(); }
    public function export(): void { $this->pending(); }
}
