<?php
declare(strict_types=1);

final class Partner
{
    public static function forUser(int $userId): ?array
    {
        return Database::fetch('SELECT * FROM parking_partners WHERE user_id = :u', ['u' => $userId]);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT p.*, u.full_name, u.email, u.phone, u.status AS user_status
               FROM parking_partners p JOIN users u ON u.id = p.user_id WHERE p.id = :id',
            ['id' => $id]
        );
    }

    /** The partner row for the logged-in partner (or abort). */
    public static function current(): array
    {
        $p = self::forUser((int) current_user_id());
        if (!$p) {
            abort(403, 'No partner profile is linked to this account.');
        }
        return $p;
    }
}
