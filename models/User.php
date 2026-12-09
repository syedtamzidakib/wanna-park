<?php
declare(strict_types=1);

final class User
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE id = :id', ['id' => $id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE email = :e', ['e' => mb_strtolower(trim($email))]);
    }

    public static function findByPhone(string $phone): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE phone = :p', ['p' => self::normalizePhone($phone)]);
    }

    /** Store phones as 01XXXXXXXXX. */
    public static function normalizePhone(string $phone): string
    {
        $p = preg_replace('/\D/', '', $phone) ?? '';
        if (strpos($p, '88') === 0 && strlen($p) === 13) {
            $p = substr($p, 2);
        }
        return $p;
    }

    public static function create(array $data): int
    {
        return Database::insert('users', [
            'role'          => $data['role'] ?? 'customer',
            'full_name'     => $data['full_name'],
            'email'         => mb_strtolower(trim($data['email'])),
            'phone'         => self::normalizePhone($data['phone']),
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            'status'        => 'active',
        ]);
    }

    public static function countByRole(string $role): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM users WHERE role = :r', ['r' => $role]);
    }
}
