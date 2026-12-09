<?php
/**
 * Wanna Park bootstrap — included at the top of every page and API endpoint.
 *
 * Loads configuration, starts a secure session, registers the class autoloader,
 * installs error handling and runs the lightweight booking-lifecycle maintenance.
 */
declare(strict_types=1);

define('WP_ROOT', dirname(__DIR__));
define('WP_START', microtime(true));

$GLOBALS['wp_config'] = require WP_ROOT . '/config/app.php';
date_default_timezone_set($GLOBALS['wp_config']['timezone']);
mb_internal_encoding('UTF-8');

// ---------------------------------------------------------------- autoloader
// Classes live in models/, services/ and services/iot/, one class per file.
spl_autoload_register(static function (string $class): void {
    foreach (['models', 'services', 'services/iot'] as $dir) {
        $file = WP_ROOT . '/' . $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

require_once WP_ROOT . '/helpers/functions.php';
require_once WP_ROOT . '/helpers/validation.php';
require_once WP_ROOT . '/helpers/charts.php';
require_once WP_ROOT . '/includes/icons.php';
require_once WP_ROOT . '/includes/partials.php';
require_once WP_ROOT . '/middleware/csrf.php';
require_once WP_ROOT . '/middleware/auth.php';

// ---------------------------------------------------------------- errors
$debug = (bool) $GLOBALS['wp_config']['debug'];
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', WP_ROOT . '/storage/logs/app.log');

set_exception_handler(static function (Throwable $e) use ($debug): void {
    error_log('[Wanna Park] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, (string) $e . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (is_api_request()) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['ok' => false, 'error' => $debug ? $e->getMessage() : 'Server error. Please try again.']);
        return;
    }
    $isDbError = $e instanceof PDOException;
    $GLOBALS['wp_error'] = [
        'title'   => $isDbError ? 'Database connection problem' : 'Something went wrong',
        'message' => $isDbError
            ? 'Wanna Park could not talk to MySQL. Make sure MySQL is running in the XAMPP Control Panel and that the database "wanna_park" has been imported.'
            : 'An unexpected error occurred. The details were written to storage/logs/app.log.',
        'detail'  => $debug ? (string) $e : null,
    ];
    require WP_ROOT . '/includes/error_page.php';
});

// ---------------------------------------------------------------- session
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('wannapark_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_url() === '' ? '/' : base_url() . '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    // Idle timeout: 2 hours
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 7200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
}

// ---------------------------------------------------------------- headers
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// ---------------------------------------------------------------- lifecycle
// Expire unpaid holds, mark no-shows, flag overstays (throttled to once a minute).
if (PHP_SAPI !== 'cli' && !defined('WP_SKIP_MAINTENANCE')) {
    try {
        MaintenanceService::runIfDue();
    } catch (PDOException $e) {
        // DB not installed yet — pages will show a friendly error when they query.
    }
}
