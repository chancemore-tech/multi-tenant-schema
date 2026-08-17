<?php

declare(strict_types=1);

/**
 * Bootstrap: autoloading, errors, session, configuration, database.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'Clinic\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_readable($file)) {
        require $file;
    }
});

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Session cookie hardening. HttpOnly keeps scripts away from the cookie;
// SameSite=Lax stops it riding on cross-site POSTs; Secure should be
// forced on once the site is behind HTTPS (always, in production).
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

$configFile = __DIR__ . '/../config/app.php';

if (!is_readable($configFile)) {
    http_response_code(500);
    exit('Configuration missing: copy config/app.example.php to config/app.php');
}

$config = require $configFile;

Clinic\Database::connect($config['database']);
