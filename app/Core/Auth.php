<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Admin;
use App\Models\User;

final class Auth
{
    public static function user(): ?array
    {
        $id = Session::get('user_id');
        if (!is_int($id) && !is_numeric($id)) {
            return null;
        }
        $user = User::find((int) $id);
        if ($user === null || (int) ($user['status'] ?? 0) !== 1) {
            return null;
        }
        return $user;
    }

    public static function userId(): int
    {
        $user = self::user();
        if ($user === null) {
            Response::abort(403);
        }
        return (int) $user['id'];
    }

    public static function admin(): ?array
    {
        $id = Session::get('admin_id');
        if (!is_int($id) && !is_numeric($id)) {
            return null;
        }
        return Admin::find((int) $id);
    }

    public static function loginUser(array $user): void
    {
        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        Session::forget('user_2fa_pending');
    }

    public static function loginAdmin(array $admin): void
    {
        Session::regenerate();
        Session::set('admin_id', (int) $admin['id']);
        Session::forget('admin_2fa_pending');
    }

    public static function logoutUser(): void
    {
        Session::forget('user_id');
        Session::forget('user_2fa_pending');
        Session::regenerate();
    }

    public static function logoutAdmin(): void
    {
        Session::forget('admin_id');
        Session::forget('admin_2fa_pending');
        Session::regenerate();
    }

    public static function hash(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($password, $algo);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}
