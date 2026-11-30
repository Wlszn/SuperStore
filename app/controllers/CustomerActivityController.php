<?php
declare(strict_types=1);
namespace App\Controllers;
class CustomerActivityController extends ReportController
{
    public function page(): void { $this->pending(); }
    public function report(): void { $this->pending(); }
    public function export(): void { $this->pending(); }
}
