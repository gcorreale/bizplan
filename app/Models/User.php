<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User extends Model
{
    protected static string $table = 'users';
    protected static array $fillable = [
        'name', 'email', 'username', 'password', 'twofa_secret', 'twofa_enabled', 'twofa_backup',
        'status', 'newsletter_opt_in', 'newsletter_opt_in_at', 'must_change_password',
        'share_balance', 'show_balance', 'piggy_enabled', 'modules_json', 'photo_path', 'last_login_at', 'last_login_ip',
    ];

    public static function findByEmail(string $email): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE email = ? LIMIT 1', [strtolower($email)]);
    }

    public static function findByUsername(string $username): ?array
    {
        $username = strtolower(trim($username));
        if ($username === '') {
            return null;
        }

        return Database::fetch('SELECT * FROM users WHERE LOWER(username) = ? LIMIT 1', [$username]);
    }

    /** Login con email oppure nome utente. */
    public static function findByLogin(string $login): ?array
    {
        $login = strtolower(trim($login));
        if ($login === '') {
            return null;
        }
        $byEmail = self::findByEmail($login);
        if ($byEmail !== null) {
            return $byEmail;
        }

        return self::findByUsername($login);
    }

    /** @return list<array<string, mixed>> */
    public static function newsletterRecipients(): array
    {
        return Database::fetchAll(
            'SELECT id, name, email FROM users WHERE status = 1 AND newsletter_opt_in = 1 ORDER BY name ASC'
        );
    }
}
