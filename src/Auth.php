<?php

declare(strict_types=1);

namespace Clinic;

/**
 * Session authentication, tenant-aware.
 *
 * Login identifies the clinic first (by its code), then the user within that
 * clinic — emails are unique per tenant, not globally. After login, the
 * session carries the tenant id, and every query in the application scopes
 * to it through Auth::tenantId().
 */
final class Auth
{
    public static function attempt(string $clinicCode, string $email, string $password): bool
    {
        $user = Database::selectOne(
            'SELECT u.id, u.tenant_id, u.full_name, u.role, u.password_hash, t.name AS tenant_name
             FROM users u
             JOIN tenants t ON t.id = u.tenant_id
             WHERE t.code = :code AND u.email = :email
             LIMIT 1',
            ['code' => strtoupper(trim($clinicCode)), 'email' => strtolower(trim($email))]
        );

        // Verify against a dummy hash when the user is unknown, so the
        // response time does not reveal which of the three fields was wrong.
        $hash = $user['password_hash']
            ?? '$2y$12$KATJbuH3lfE.fIwLuw7BWerO4/UmeiPQFLRx3CIZlLVa2XztxLkAO';

        if (!password_verify($password, $hash) || $user === null) {
            return false;
        }

        // New session id on privilege change — the standard fixation defence.
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id'          => (int) $user['id'],
            'tenant_id'   => (int) $user['tenant_id'],
            'name'        => $user['full_name'],
            'role'        => $user['role'],
            'tenant_name' => $user['tenant_name'],
        ];

        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    /** Redirect to the login page unless a user is signed in. */
    public static function require(): array
    {
        $user = self::user();

        if ($user === null) {
            header('Location: /login.php');
            exit;
        }

        return $user;
    }

    /** The one tenant this session may see. */
    public static function tenantId(): int
    {
        return self::require()['tenant_id'];
    }

    // -- CSRF ---------------------------------------------------------------

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf'];
    }

    /** Stop the request unless the posted token matches the session's. */
    public static function checkCsrf(): void
    {
        $posted = $_POST['csrf'] ?? '';

        if (!is_string($posted) || !hash_equals(self::csrfToken(), $posted)) {
            http_response_code(419);
            exit('Invalid or expired form token. Go back and try again.');
        }
    }
}
