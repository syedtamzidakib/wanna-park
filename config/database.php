<?php
/**
 * Database connection settings.
 * Defaults match a fresh XAMPP install (user "root", empty password).
 *
 * If you need different values without editing this file, create
 * config/database.local.php returning the same array — it is git-ignored.
 */
$config = [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'database' => 'wanna_park',
    'username' => 'root',
    'password' => '',
    'charset'  => 'utf8mb4',
];

$local = __DIR__ . '/database.local.php';
if (is_file($local)) {
    $config = array_merge($config, (array) require $local);
}
return $config;
