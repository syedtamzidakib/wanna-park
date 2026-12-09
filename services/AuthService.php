<?php
/**
 * Registration, login (with brute-force throttling) and logout.
 * Passwords are stored with password_hash() and checked with password_verify().
 */
declare(strict_types=1);

final class AuthService
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;

    public static function isThrottled(string $email): bool
    {
        $since = now()->modify('-' . self::LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $byEmail = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE email = :e AND attempted_at >= :s', ['e' => mb_strtolower($email), 's' => $since]);
        $byIp = (int) Database::value('SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND attempted_at >= :s', ['ip' => client_ip(), 's' => $since]);
        return $byEmail >= self::MAX_ATTEMPTS || $byIp >= self::MAX_ATTEMPTS * 4;
    }

    /** @return array user row on success; throws DomainException with a safe message otherwise */
    public static function attempt(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        if (self::isThrottled($email)) {
            throw new DomainException('Too many failed attempts. Please wait ' . self::LOCK_MINUTES . ' minutes and try again.');
        }
        $user = User::findByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Database::insert('login_attempts', ['email' => $email, 'ip_address' => client_ip(), 'attempted_at' => now_sql()]);
            // Same message whether the email exists or not (no account enumeration).
            throw new DomainException('Incorrect email or password.');
        }
        if ($user['status'] === 'suspended') {
            throw new DomainException('This account is suspended' . ($user['suspended_reason'] ? ': ' . $user['suspended_reason'] : '.') . ' Please contact Wanna Park support.');
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = :id', ['id' => (int) $user['id']]);
        }
        Database::query('DELETE FROM login_attempts WHERE email = :e', ['e' => $email]);
        self::login($user);
        return $user;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true); // prevents session fixation
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];
        Database::update('users', ['last_login_at' => now_sql()], 'id = :id', ['id' => (int) $user['id']]);
        ActivityLog::record('auth.login', 'user', (int) $user['id'], ucfirst($user['role']) . ' signed in', (int) $user['id']);
    }

    public static function logout(): void
    {
        if (!empty($_SESSION['user_id'])) {
            ActivityLog::record('auth.logout', 'user', (int) $_SESSION['user_id'], null, (int) $_SESSION['user_id']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    /** Validate and create a customer or partner account. Returns [userId, errors]. */
    public static function register(array $in, string $role): array
    {
        $v = new Validator($in);
        $v->required('full_name', 'Full name')->max('full_name', 100, 'Full name')
          ->required('email')->email('email')->max('email', 150)
          ->required('phone', 'Mobile number')->phone('phone')
          ->required('password')->strongPassword('password')
          ->matches('password_confirm', 'password', 'Passwords do not match.');
        if ($role === 'partner') {
            $v->required('business_name', 'Business name')->max('business_name', 150, 'Business name')
              ->required('business_type', 'Business type')->in('business_type', Facility::TYPES, 'business type')
              ->max('trade_license_no', 60, 'Trade licence number')->max('business_address', 255, 'Address');
        }
        $v->custom(!empty($in['terms']), 'terms', 'Please accept the terms to continue.');
        if (!$v->fails()) {
            if (User::findByEmail($v->value('email'))) {
                $v->custom(false, 'email', 'An account with this email already exists.');
            }
            if (User::findByPhone($v->value('phone'))) {
                $v->custom(false, 'phone', 'An account with this mobile number already exists.');
            }
        }
        if ($v->fails()) {
            return [null, $v->errors()];
        }
        $userId = Database::transaction(static function () use ($v, $role) {
            $id = User::create([
                'role' => $role, 'full_name' => $v->value('full_name'), 'email' => $v->value('email'),
                'phone' => $v->value('phone'), 'password' => $v->value('password'),
            ]);
            if ($role === 'partner') {
                $pid = Database::insert('parking_partners', [
                    'user_id'          => $id,
                    'business_name'    => $v->value('business_name'),
                    'business_type'    => $v->value('business_type'),
                    'trade_license_no' => $v->value('trade_license_no') ?: null,
                    'business_address' => $v->value('business_address') ?: null,
                    'revenue_share_percent' => 100 - Setting::float('platform_commission_percent'),
                    'status'           => 'pending',
                ]);
                NotificationService::toAdmins('partner_application', 'New partner application', $v->value('business_name') . ' applied to become a parking partner.', 'admin/users.php?role=partner&status=pending');
                ActivityLog::record('partner.applied', 'partner', $pid, $v->value('business_name'), $id);
            }
            NotificationService::send($id, 'welcome', 'Welcome to Wanna Park',
                $role === 'partner' ? 'Your partner application is being reviewed. We will notify you once it is approved.' : 'Add your vehicle and book your first parking space.',
                $role === 'partner' ? 'partner/dashboard.php' : 'customer/vehicles.php');
            ActivityLog::record('auth.registered', 'user', $id, ucfirst($role) . ' account created', $id);
            return $id;
        });
        return [$userId, []];
    }
}
