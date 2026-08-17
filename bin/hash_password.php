<?php

declare(strict_types=1);

// Usage: php bin/hash_password.php "the-password"
// Prints a bcrypt hash suitable for the users.password_hash column.

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}

$password = $argv[1] ?? null;

if ($password === null || $password === '') {
    exit("Usage: php bin/hash_password.php \"the-password\"\n");
}

echo password_hash($password, PASSWORD_BCRYPT) . PHP_EOL;
