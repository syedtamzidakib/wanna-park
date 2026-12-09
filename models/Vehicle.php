<?php
declare(strict_types=1);

final class Vehicle
{
    public const TYPES = ['car', 'motorcycle', 'suv', 'microbus', 'other'];

    public static function forUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT * FROM vehicles WHERE user_id = :u AND deleted_at IS NULL ORDER BY is_default DESC, created_at ASC',
            ['u' => $userId]
        );
    }

    public static function findOwned(int $id, int $userId): ?array
    {
        return Database::fetch(
            'SELECT * FROM vehicles WHERE id = :id AND user_id = :u AND deleted_at IS NULL',
            ['id' => $id, 'u' => $userId]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM vehicles WHERE id = :id', ['id' => $id]);
    }

    /** Is this plate already registered to another active vehicle? */
    public static function plateTaken(string $plate, ?int $exceptId = null): bool
    {
        return (bool) Database::value(
            'SELECT COUNT(*) FROM vehicles WHERE plate_normalized = :p AND deleted_at IS NULL AND id <> :x',
            ['p' => normalize_plate($plate), 'x' => $exceptId ?? 0]
        );
    }

    /** Which slot types can this vehicle use? */
    public static function compatibleSlotTypes(array $vehicle): array
    {
        if ($vehicle['vehicle_type'] === 'motorcycle') {
            return ['motorcycle'];
        }
        $types = ['normal', 'accessible', 'family', 'vip'];
        if ((int) $vehicle['is_ev'] === 1) {
            $types[] = 'ev';
        }
        if ($vehicle['vehicle_type'] === 'microbus') {
            $types = array_values(array_diff($types, ['accessible', 'vip']));
        }
        return $types;
    }

    public static function describe(array $v): string
    {
        $name = trim(($v['brand'] ?? '') . ' ' . ($v['model'] ?? ''));
        return $v['registration_number'] . ($name ? ' · ' . $name : '');
    }
}
