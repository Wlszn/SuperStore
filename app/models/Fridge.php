<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\SupaClient;
use InvalidArgumentException;

/**
 * Fridge model: the only place that talks to the `fridge` table.
 * Controllers call these methods and never build requests themselves.
 */
class Fridge
{
    private const TABLE = 'fridge';
    private const COLUMNS = 'id,name,max_temp,ble_mac';

    // Sanity limits for a fridge threshold (°C). The column is NUMERIC(4,1).
    private const MIN_TEMP = -30.0;
    private const MAX_TEMP = 50.0;

    /** All fridges and their configured BLE sensor MACs. */
    public function all(): array
    {
        $rows = SupaClient::rows('GET', self::TABLE, [
            'select' => self::COLUMNS,
            'order'  => 'id.asc',
        ]);

        return array_map([$this, 'normalize'], $rows);
    }

    /**
     * All fridges with their newest reading, in ONE request: Supabase embeds the
     * readings through the fridge_id foreign key and keeps only the newest one.
     * 'reading' is null for a fridge that has not sent anything yet.
     */
    public function allWithLatestReading(): array
    {
        $rows = SupaClient::rows('GET', self::TABLE, [
            'select'         => self::COLUMNS . ',readings(id,temperature,humidity,recorded_at)',
            'order'          => 'id.asc',
            'readings.order' => 'recorded_at.desc',
            'readings.limit' => 1,
        ]);

        return array_map(function (array $row): array {
            $reading = $row['readings'][0] ?? null;
            unset($row['readings']);

            $row = $this->normalize($row);
            $row['reading'] = $reading === null ? null : [
                'id'          => (int) $reading['id'],
                'temperature' => (float) $reading['temperature'],
                'humidity'    => (float) $reading['humidity'],
                'recorded_at' => $reading['recorded_at'],
            ];

            return $row;
        }, $rows);
    }

    /** One fridge by id, or null if it doesn't exist. */
    public function find(int $id): ?array
    {
        $rows = SupaClient::rows('GET', self::TABLE, [
            'select' => self::COLUMNS,
            'id'     => 'eq.' . $id,
            'limit'  => 1,
        ]);

        return $rows ? $this->normalize($rows[0]) : null;
    }

    /** One fridge by name ('Frig1' / 'Frig2'), matching the MQTT topic. */
    public function findByName(string $name): ?array
    {
        $rows = SupaClient::rows('GET', self::TABLE, [
            'select' => self::COLUMNS,
            'name'   => 'eq.' . $name,
            'limit'  => 1,
        ]);

        return $rows ? $this->normalize($rows[0]) : null;
    }

    /**
     * Change a fridge's temperature threshold.
     * Returns true if a fridge with that id existed and was updated.
     *
     * @throws InvalidArgumentException if the value is outside the allowed range
     */
    public function updateMaxTemp(int $id, float $maxTemp): bool
    {
        if ($maxTemp < self::MIN_TEMP || $maxTemp > self::MAX_TEMP) {
            throw new InvalidArgumentException(
                sprintf('Threshold must be between %.0f and %.0f °C.', self::MIN_TEMP, self::MAX_TEMP)
            );
        }

        // PATCH returns the updated rows; an empty list means no fridge had that id.
        $rows = SupaClient::rows('PATCH', self::TABLE, ['id' => 'eq.' . $id], [
            'max_temp' => round($maxTemp, 1),
        ]);

        return $rows !== [];
    }

    /** Change a fridge's threshold and its assigned BLE sensor. */
    public function updateSettings(int $id, float $maxTemp, ?string $bleMac): bool
    {
        if ($maxTemp < self::MIN_TEMP || $maxTemp > self::MAX_TEMP) {
            throw new InvalidArgumentException(
                sprintf('Threshold must be between %.0f and %.0f °C.', self::MIN_TEMP, self::MAX_TEMP)
            );
        }
        if ($bleMac !== null && preg_match('/^[0-9a-f]{12}$/', $bleMac) !== 1) {
            throw new InvalidArgumentException('Choose a valid BLE sensor.');
        }

        $rows = SupaClient::rows('PATCH', self::TABLE, ['id' => 'eq.' . $id], [
            'max_temp' => round($maxTemp, 1),
            'ble_mac'  => $bleMac,
        ]);

        return $rows !== [];
    }

    /** Whether another fridge already uses this BLE sensor. */
    public function bleMacAssignedToAnotherFridge(string $bleMac, int $fridgeId): bool
    {
        return SupaClient::rows('GET', self::TABLE, [
            'select'  => 'id',
            'ble_mac' => 'eq.' . $bleMac,
            'id'      => 'neq.' . $fridgeId,
            'limit'   => 1,
        ]) !== [];
    }

    /** Make sure every value has a predictable PHP type. */
    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['max_temp'] = (float) $row['max_temp'];
        $row['ble_mac'] = $row['ble_mac'] ?? null;

        return $row;
    }
}