<?php
declare(strict_types=1);

final class ActivityLog
{
    public static function record(string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null, ?int $userId = null): void
    {
        Database::insert('activity_logs', [
            'user_id'     => $userId ?? (PHP_SAPI === 'cli' ? null : current_user_id()),
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'details'     => $details !== null ? mb_substr($details, 0, 500) : null,
            'ip_address'  => client_ip(),
            'created_at'  => now_sql(),
        ]);
    }
}
