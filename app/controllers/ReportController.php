<?php
declare(strict_types=1);
namespace App\Controllers;

class ReportController
{
    public function index(): void
    {
        if (empty($_SESSION['customer_id'])) { header('Location: /login'); return; }
        if (empty($_SESSION['is_admin'])) { http_response_code(403); echo 'Only store administrators can see reports.'; return; }
        require APP_ROOT . '/app/views/reports/index.php';
    }

    public function pending(): void
    {
        if (empty($_SESSION['customer_id']) || empty($_SESSION['is_admin'])) {
            jsonResponse(403, ['status' => 'error', 'message' => 'Only store administrators can see reports.']);
            return;
        }
        jsonResponse(501, ['status' => 'error', 'message' => 'This report is being prepared. Please check back soon.']);
    }
}
