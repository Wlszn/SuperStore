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

    public function page(): void
    {
        if (!$this->allowed()) return;
        [$filters] = ReportPeriod::read([]);
        foreach (array_keys($filters) as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key])) $filters[$key] = $_GET[$key];
        }
        $report = null;
        $error = null;
        try {
            [$filters, $from, $to] = ReportPeriod::read($_GET);
            $report = (new CustomerActivityModel())->activity($from, $to);
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (RuntimeException $e) {
            error_log('Customer activity page: ' . $e->getMessage());
            http_response_code(503);
            $error = 'Customer activity is temporarily unavailable. Please try again.';
        }
        require APP_ROOT . '/app/views/reports/customer-activity.php';
    }

    public function export(): void
    {
        if (!$this->allowed(true)) return;
        try {
            [, $from, $to] = ReportPeriod::read($_GET);
            $report = (new CustomerActivityModel())->activity($from, $to);
        } catch (InvalidArgumentException $e) {
            jsonResponse(422, ['status' => 'error', 'message' => $e->getMessage()]);
            return;
        } catch (RuntimeException $e) {
            error_log('Customer activity export: ' . $e->getMessage());
            jsonResponse(503, ['status' => 'error', 'message' => 'Could not export customer activity. Please try again.']);
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="customer-activity-' . $from->format('Y-m-d') . '_' . $to->format('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Date', 'Purchases', 'Customers', 'Guest purchases'], ',', '"', '');
        foreach ($report['daily'] as $day) fputcsv($out, [$day['date'], $day['purchases'], $day['customers'], $day['guest_purchases']], ',', '"', '');
        fclose($out);
    }
}
