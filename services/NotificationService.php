<?php
/** In-app notifications (bell icon). SMS/email delivery is a documented future enhancement. */
declare(strict_types=1);

final class NotificationService
{
    public static function send(int $userId, string $type, string $title, string $message, ?string $link = null): void
    {
        Database::insert('notifications', [
            'user_id'    => $userId,
            'type'       => $type,
            'title'      => mb_substr($title, 0, 150),
            'message'    => mb_substr($message, 0, 500),
            'link'       => $link,
            'created_at' => now_sql(),
        ]);
    }

    /** Notify the partner who owns a facility. */
    public static function toFacilityOwner(int $facilityId, string $type, string $title, string $message, ?string $link = null): void
    {
        $uid = Database::value(
            'SELECT p.user_id FROM parking_facilities f JOIN parking_partners p ON p.id = f.partner_id WHERE f.id = :f',
            ['f' => $facilityId]
        );
        if ($uid) {
            self::send((int) $uid, $type, $title, $message, $link);
        }
    }

    public static function toAdmins(string $type, string $title, string $message, ?string $link = null): void
    {
        foreach (Database::column("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $id) {
            self::send((int) $id, $type, $title, $message, $link);
        }
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0', ['u' => $userId]);
    }

    public static function latest(int $userId, int $limit = 30): array
    {
        return Database::fetchAll(
            'SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit,
            ['u' => $userId]
        );
    }

    public static function markAllRead(int $userId): void
    {
        Database::query('UPDATE notifications SET is_read = 1 WHERE user_id = :u AND is_read = 0', ['u' => $userId]);
    }
}
