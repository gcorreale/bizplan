<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Admin extends Model
{
    protected static string $table = 'admins';
    protected static array $fillable = [
        'name', 'email', 'password', 'twofa_secret', 'twofa_enabled', 'twofa_backup',
        'must_change_password', 'last_login_at', 'last_login_ip',
    ];

    public static function findByEmail(string $email): ?array
    {
        return Database::fetch('SELECT * FROM admins WHERE email = ? LIMIT 1', [strtolower($email)]);
    }
}
