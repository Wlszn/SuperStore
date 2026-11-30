<?php
declare(strict_types=1);
namespace App\Models;
use App\Services\SupaClient;
use DateTimeImmutable;
use RuntimeException;

final class CustomerActivityModel
{
    public function activity(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $report = SupaClient::rows('POST', 'rpc/customer_activity_report', null, [
            'p_from' => $from->format('Y-m-d'), 'p_to' => $to->format('Y-m-d'),
        ]);
        foreach (['customers', 'guest_purchases', 'purchases', 'new_customers', 'returning_customers'] as $key) {
            if (!isset($report[$key]) || !is_numeric($report[$key]) || $report[$key] < 0) {
                throw new RuntimeException('Invalid customer activity response.');
            }
            $report[$key] = (int) $report[$key];
        }
        if ($report['new_customers'] + $report['returning_customers'] !== $report['customers']) throw new RuntimeException('Inconsistent customer totals.');
        if (!isset($report['daily']) || !is_array($report['daily']) || count($report['daily']) !== $from->diff($to)->days + 1) {
            throw new RuntimeException('Incomplete customer activity response.');
        }
        foreach ($report['daily'] as $index => &$day) {
            if (($day['date'] ?? null) !== $from->modify('+' . $index . ' days')->format('Y-m-d')) {
                throw new RuntimeException('Invalid activity date.');
            }
            foreach (['purchases', 'customers', 'guest_purchases'] as $key) {
                if (!isset($day[$key]) || !is_numeric($day[$key]) || $day[$key] < 0) throw new RuntimeException('Invalid activity counts.');
                $day[$key] = (int) $day[$key];
            }
        }
        unset($day);
        $counts = array_column($report['daily'], 'purchases');
        $report['busiest'] = array_values(array_filter($report['daily'], static fn(array $day): bool => $day['purchases'] === max($counts)));
        $report['quietest'] = array_values(array_filter($report['daily'], static fn(array $day): bool => $day['purchases'] === min($counts)));
        return $report;
    }
}
