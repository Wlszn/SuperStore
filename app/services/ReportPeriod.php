<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Inclusive store dates, shared by report pages, JSON and CSV. */
final class ReportPeriod
{
    public static function read(array $query): array
    {
        $zone = new DateTimeZone('America/Toronto');
        $today = new DateTimeImmutable('today', $zone);
        $value = static function (string $key, string $default) use ($query): string {
            if (!isset($query[$key])) return $default;
            if (!is_string($query[$key])) throw new InvalidArgumentException('Choose valid report filters.');
            return $query[$key];
        };
        $mode = $value('mode', 'range');
        if (!in_array($mode, ['day', 'range'], true)) throw new InvalidArgumentException('Choose a single day or date range.');
        $filters = [
            'mode' => $mode,
            'day' => $value('day', $today->format('Y-m-d')),
            'from' => $value('from', $today->modify('-29 days')->format('Y-m-d')),
            'to' => $value('to', $today->format('Y-m-d')),
        ];
        $parse = static function (string $raw) use ($zone): DateTimeImmutable {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $raw)) throw new InvalidArgumentException('Enter a valid date in each active date field.');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, $zone);
            if (!$date || $date->format('Y-m-d') !== $raw) throw new InvalidArgumentException('Enter a valid date in each active date field.');
            return $date;
        };
        $from = $parse($mode === 'day' ? $filters['day'] : $filters['from']);
        $to = $parse($mode === 'day' ? $filters['day'] : $filters['to']);
        if ($from > $to) throw new InvalidArgumentException('The start date must be on or before the end date.');
        if ($from->diff($to)->days > 365) throw new InvalidArgumentException('Choose a period of 366 days or less.');
        return [$filters, $from, $to];
    }
}
