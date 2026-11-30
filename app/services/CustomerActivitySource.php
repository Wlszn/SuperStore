<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use RuntimeException;
use function config\supa_request;

/** Real purchase data only. Prefer the aggregate RPC; support databases not yet migrated. */
final class CustomerActivitySource
{
    public function load(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        [$status, $report] = supa_request('POST', 'rpc/customer_activity_report', null, [
            'p_from' => $from->format('Y-m-d'), 'p_to' => $to->format('Y-m-d'),
        ]);
        if ($status === 200 && is_array($report)) return $report;
        if ($status === 404 && ($report['code'] ?? '') === 'PGRST202') return $this->purchases($from, $to);
        error_log('Customer activity RPC failed (HTTP ' . $status . ').');
        throw new RuntimeException('Could not load customer activity.');
    }

    private function purchases(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $end = $to->modify('+1 day');
        $before = 'lt.' . $end->format('c');
        // Bound pagination to an ID snapshot so newly inserted purchases cannot move pages.
        $latest = SupaClient::rows('GET', 'purchases', [
            'select' => 'id', 'purchased_at' => $before, 'order' => 'id.desc', 'limit' => 1,
        ]);
        $lastId = $latest ? filter_var($latest[0]['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
        if ($lastId === false) throw new RuntimeException('Invalid purchase snapshot.');
        $days = [];
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $days[$date] = ['date' => $date, 'purchases' => 0, 'customers' => [], 'guest_purchases' => 0];
        }
        $members = $first = [];
        $total = $guests = $cursor = 0;
        while ($cursor < $lastId) {
            $rows = SupaClient::rows('GET', 'purchases', [
                'select' => 'id,customer_id,purchased_at', 'purchased_at' => $before,
                'and' => '(id.gt.' . $cursor . ',id.lte.' . $lastId . ')', 'order' => 'id.asc', 'limit' => 1000,
            ]);
            if (!$rows) break;
            foreach ($rows as $row) {
                $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || $id <= $cursor || $id > $lastId || !isset($row['purchased_at']) || !array_key_exists('customer_id', $row)) {
                    throw new RuntimeException('Invalid purchase page.');
                }
                $cursor = $id;
                try { $at = new DateTimeImmutable($row['purchased_at']); }
                catch (\Exception $e) { throw new RuntimeException('Invalid purchase timestamp.', 0, $e); }
                $customer = $row['customer_id'];
                if ($customer !== null) {
                    $customer = filter_var($customer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($customer === false) throw new RuntimeException('Invalid purchase customer.');
                    if (!isset($first[$customer]) || $at < $first[$customer]) $first[$customer] = $at;
                }
                if ($at < $from || $at >= $end) continue;
                $date = $at->setTimezone($from->getTimezone())->format('Y-m-d');
                $total++;
                $days[$date]['purchases']++;
                if ($customer === null) { $guests++; $days[$date]['guest_purchases']++; }
                else { $members[$customer] = true; $days[$date]['customers'][$customer] = true; }
            }
        }
        $new = 0;
        foreach ($members as $customer => $_) if ($first[$customer] >= $from) $new++;
        foreach ($days as &$day) $day['customers'] = count($day['customers']);
        unset($day);
        return [
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            'customers' => count($members), 'new_customers' => $new,
            'returning_customers' => count($members) - $new,
            'purchases' => $total, 'guest_purchases' => $guests, 'daily' => array_values($days),
        ];
    }
}
