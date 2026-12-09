<?php
/**
 * Authentication & role-based authorisation guards.
 *
 *   require_login();               // any signed-in user
 *   require_role('partner');       // only partners
 *   require_role('admin', 'partner');
 */
declare(strict_types=1);

function current_user(): ?array
{
    static $cache = null;
    static $loadedFor = null;
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return null;
    }
    if ($loadedFor === $id && $cache !== null) {
        return $cache;
    }
    $user = User::find((int) $id);
    // A suspended/deleted account is logged out immediately.
    if (!$user || $user['status'] === 'suspended') {
        unset($_SESSION['user_id'], $_SESSION['role']);
        return null;
    }
    $loadedFor = $id;
    return $cache = $user;
}

function current_user_id(): ?int
{
    $u = current_user();
    return $u ? (int) $u['id'] : null;
}

function current_role(): ?string
{
    $u = current_user();
    return $u['role'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function dashboard_url_for(string $role): string
{
    return ['admin' => 'admin/dashboard.php', 'partner' => 'partner/dashboard.php'][$role] ?? 'customer/dashboard.php';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Please log in.'], 401);
        }
        $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? null;
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        abort(403, 'This area is only for ' . implode(' / ', array_map('label', $roles)) . ' accounts.');
    }
    if ($u['role'] === 'partner' && !in_array('partner_pending', $roles, true)) {
        $p = Partner::forUser((int) $u['id']);
        if (!$p || $p['status'] !== 'approved') {
            $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
            if (!in_array($script, ['dashboard.php', 'profile.php', 'notifications.php'], true)) {
                flash('info', 'Your partner account is awaiting admin approval. You can manage car parks once approved.');
                redirect('partner/dashboard.php');
            }
        }
    }
    return $u;
}

/** Admins manage every car park; partners only their own. */
function can_manage_facility(int $facilityId): bool
{
    $role = current_role();
    if ($role === 'admin') {
        return true;
    }
    if ($role !== 'partner') {
        return false;
    }
    $p = Partner::forUser((int) current_user_id());
    return $p && $p['status'] === 'approved'
        && (int) Database::value('SELECT COUNT(*) FROM parking_facilities WHERE id = :f AND partner_id = :p', ['f' => $facilityId, 'p' => (int) $p['id']]) > 0;
}
