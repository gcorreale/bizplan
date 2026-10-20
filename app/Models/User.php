<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User extends Model
{
    protected static string $table = 'users';
    protected static array $fillable = [
        'name', 'email', 'password', 'twofa_secret', 'twofa_enabled', 'twofa_backup',
        'status', 'newsletter_opt_in', 'newsletter_opt_in_at', 'must_change_password', 'share_balance', 'show_balance', 'piggy_enabled', 'last_login_at', 'last_login_ip',
    ];

    public static function findByEmail(string $email): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE email = ? LIMIT 1', [strtolower($email)]);
    }

    /** @return list<array<string, mixed>> */
    public static function newsletterRecipients(): array
    {
        return Database::fetchAll(
            'SELECT id, name, email FROM users WHERE status = 1 AND newsletter_opt_in = 1 ORDER BY name ASC'
        );
    }
}
