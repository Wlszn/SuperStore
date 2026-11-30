<?php
declare(strict_types=1);
namespace App\Models;
use App\Services\CustomerActivitySource;
use DateTimeImmutable;
use RuntimeException;

final class CustomerActivityModel
{
    public function activity(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $report = (new CustomerActivitySource())->load($from, $to);
        foreach (['customers', 'guest_purchases', 'purchases', 'new_customers', 'returning_customers'] as $key) {
            if (!isset($report[$key]) || filter_var($report[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
                throw new RuntimeException('Invalid customer activity response.');
            }
            $report[$key] = (int) $report[$key];
        }
        if ($report['new_customers'] + $report['returning_customers'] !== $report['customers']) throw new RuntimeException('Inconsistent customer totals.');
        if (!isset($report['daily']) || !is_array($report['daily']) || !array_is_list($report['daily']) || count($report['daily']) !== $from->diff($to)->days + 1) {
            throw new RuntimeException('Incomplete customer activity response.');
        }
        foreach ($report['daily'] as $index => &$day) {
            if (!is_array($day) || ($day['date'] ?? null) !== $from->modify('+' . $index . ' days')->format('Y-m-d')) {
                throw new RuntimeException('Invalid activity date.');
            }
            foreach (['purchases', 'customers', 'guest_purchases'] as $key) {
                if (!isset($day[$key]) || filter_var($day[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) throw new RuntimeException('Invalid activity counts.');
                $day[$key] = (int) $day[$key];
            }
            if ($day['customers'] + $day['guest_purchases'] > $day['purchases']) throw new RuntimeException('Inconsistent daily counts.');
        }
        unset($day);
        $counts = array_column($report['daily'], 'purchases');
        $dailyMembers = array_column($report['daily'], 'customers');
        if (array_sum($counts) !== $report['purchases']
            || array_sum(array_column($report['daily'], 'guest_purchases')) !== $report['guest_purchases']
            || $report['customers'] > array_sum($dailyMembers)
            || $report['customers'] < max($dailyMembers)
            || $report['customers'] + $report['guest_purchases'] > $report['purchases']) {
            throw new RuntimeException('Inconsistent period counts.');
        }
        $report['busiest'] = array_values(array_filter($report['daily'], static fn(array $day): bool => $day['purchases'] === max($counts)));
        $report['quietest'] = array_values(array_filter($report['daily'], static fn(array $day): bool => $day['purchases'] === min($counts)));
        return $report;
    }
}
