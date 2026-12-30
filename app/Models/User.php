<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Services\UserDataPortability;
use RuntimeException;

final class User extends Model
{
    protected static string $table = 'users';
    protected static array $fillable = [
        'name', 'email', 'username', 'password', 'twofa_secret', 'twofa_enabled', 'twofa_backup',
        'status', 'newsletter_opt_in', 'newsletter_opt_in_at', 'must_change_password',
        'share_balance', 'show_balance', 'piggy_enabled', 'modules_json', 'photo_path', 'last_login_at', 'last_login_ip',
        'storage_quota_bytes', 'account_profile_id',
        'trial_ends_at', 'subscription_status', 'subscription_ends_at',
        'stripe_customer_id', 'stripe_subscription_id',
    ];

    public static function setStatusWithDependents(int $userId, int $status): void
    {
        $status = $status === 1 ? 1 : 0;
        self::updateById($userId, ['status' => $status]);
        if (!Household::isOwner($userId)) {
            return;
        }
        foreach (Household::memberIds($userId) as $memberId) {
            if ($memberId === $userId) {
                continue;
            }
            self::updateById($memberId, ['status' => $status]);
        }
    }

    /**
     * Elimina definitivamente l'account e i relativi dati operativi.
     */
    public static function deleteAccount(int $userId): void
    {
        $user = self::find($userId);
        if ($user === null) {
            throw new RuntimeException('Utente non trovato.');
        }

        UserDataPortability::wipeOperational($userId);
        Household::expel($userId);

        $nullableRefs = [
            'UPDATE transactions SET transfer_to_user_id = NULL WHERE transfer_to_user_id = ?',
            'UPDATE events SET interested_user_id = NULL WHERE interested_user_id = ?',
            'UPDATE deadlines SET payer_user_id = NULL WHERE payer_user_id = ?',
            'UPDATE contacts SET linked_user_id = NULL WHERE linked_user_id = ?',
            'UPDATE visits SET user_id = NULL WHERE user_id = ?',
        ];
        foreach ($nullableRefs as $sql) {
            try {
                Database::execute($sql, [$userId]);
            } catch (\Throwable) {
                // colonna/tabella assente su installazioni legacy
            }
        }
        if (Database::tableExists('work_shifts')) {
            Database::execute('UPDATE work_shifts SET user_id = NULL WHERE user_id = ?', [$userId]);
        }
        if (Database::tableExists('commercial_docs')) {
            Database::execute('DELETE FROM commercial_docs WHERE user_id = ?', [$userId]);
        }
        if (Database::tableExists('company_asset_shares')) {
            Database::execute('DELETE FROM company_asset_shares WHERE user_id = ?', [$userId]);
        }
        if (Database::tableExists('survey_responses')) {
            $responses = Database::fetchAll('SELECT id FROM survey_responses WHERE user_id = ?', [$userId]);
            foreach ($responses as $response) {
                if (Database::tableExists('survey_answers')) {
                    Database::execute('DELETE FROM survey_answers WHERE response_id = ?', [(int) $response['id']]);
                }
                Database::execute('DELETE FROM survey_responses WHERE id = ?', [(int) $response['id']]);
            }
        }
        if (Database::tableExists('family_members')) {
            Database::execute('DELETE FROM family_members WHERE user_id = ?', [$userId]);
        }
        if (Database::tableExists('newsletter_recipients')) {
            Database::execute(
                'DELETE FROM newsletter_recipients WHERE email = ?',
                [strtolower((string) $user['email'])]
            );
        }
        Database::execute('DELETE FROM password_resets WHERE email = ?', [strtolower((string) $user['email'])]);
        if (Database::tableExists('household_invites')) {
            Database::execute('DELETE FROM household_invites WHERE email = ?', [strtolower((string) $user['email'])]);
        }
        if (Database::tableExists('household_person_documents')) {
            Database::execute('DELETE FROM household_person_documents WHERE user_id = ?', [$userId]);
        }
        \App\Services\AppMenu::deleteForUser($userId);

        $photo = trim((string) ($user['photo_path'] ?? ''));
        if ($photo !== '' && str_starts_with($photo, '/uploads/')) {
            $full = App::path('public' . $photo);
            if (is_file($full)) {
                @unlink($full);
            }
        }

        self::deleteById($userId);
    }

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

    /**
     * @param array{q?:string,stato?:string,twofa?:string} $filters
     * @return list<array<string, mixed>>
     */
    public static function filtered(array $filters = []): array
    {
        $sql = 'SELECT * FROM users WHERE 1=1';
        $params = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . mb_strtolower($q) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(name, \'\')) LIKE ?
                OR LOWER(COALESCE(email, \'\')) LIKE ?
                OR LOWER(COALESCE(username, \'\')) LIKE ?
            )';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $stato = (string) ($filters['stato'] ?? '');
        if ($stato === 'attivi') {
            $sql .= ' AND status = 1';
        } elseif ($stato === 'disattivi') {
            $sql .= ' AND status = 0';
        }
        $twofa = (string) ($filters['twofa'] ?? '');
        if ($twofa === 'si') {
            $sql .= ' AND twofa_enabled = 1';
        } elseif ($twofa === 'no') {
            $sql .= ' AND twofa_enabled = 0';
        }
        $sql .= ' ORDER BY name ASC, id DESC';

        return Database::fetchAll($sql, $params);
    }
}
