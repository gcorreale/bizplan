<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\Core\Mailer;
use App\Core\Settings;
use App\Models\User;

final class NewsletterDispatch
{
    public const BATCH = 5;

    public static function enqueue(string $subject, string $html): int
    {
        $recipients = User::newsletterRecipients();
        $message = self::emailHtml($subject, self::prepareHtml($html, self::baseUrl()));
        $id = Database::insert(
            'INSERT INTO newsletters (subject, body_html, recipients, sent_count) VALUES (?, ?, ?, ?)',
            [$subject, $message, count($recipients), 0]
        );
        foreach ($recipients as $person) {
            $email = strtolower(trim((string) ($person['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            Database::insert(
                'INSERT INTO newsletter_recipients (newsletter_id, email, status) VALUES (?, ?, ?)',
                [$id, $email, 'pending']
            );
        }

        return $id;
    }

    /** @return array{id:int,subject:string,total:int,sent:int,failed:int,pending:int} */
    public static function sendBatch(int $id, int $limit = self::BATCH): array
    {
        $newsletter = Database::fetch('SELECT id, subject, body_html FROM newsletters WHERE id = ?', [$id]);
        if ($newsletter === null) {
            return ['id' => $id, 'subject' => '', 'total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0];
        }
        $rows = Database::fetchAll(
            'SELECT id, email FROM newsletter_recipients WHERE newsletter_id = ? AND status = ? ORDER BY id ASC LIMIT ' . max(1, $limit),
            [$id, 'pending']
        );
        foreach ($rows as $row) {
            $ok = Mailer::send((string) $row['email'], (string) $newsletter['subject'], (string) $newsletter['body_html']);
            Database::execute(
                'UPDATE newsletter_recipients SET status = ?, sent_at = ? WHERE id = ?',
                [$ok ? 'sent' : 'failed', $ok ? date('Y-m-d H:i:s') : null, $row['id']]
            );
        }
        $status = self::status($id);
        Database::execute('UPDATE newsletters SET sent_count = ? WHERE id = ?', [$status['sent'], $id]);

        return $status;
    }

    public static function retryFailed(int $id): void
    {
        Database::execute(
            'UPDATE newsletter_recipients SET status = ?, sent_at = NULL WHERE newsletter_id = ? AND status = ?',
            ['pending', $id, 'failed']
        );
    }

    /** @return array{id:int,subject:string,total:int,sent:int,failed:int,pending:int} */
    public static function status(int $id): array
    {
        $newsletter = Database::fetch('SELECT id, subject FROM newsletters WHERE id = ?', [$id]);
        $row = Database::fetch(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END), 0) AS sent,
                COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END), 0) AS failed,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending
             FROM newsletter_recipients WHERE newsletter_id = ?",
            [$id]
        ) ?? [];

        return [
            'id' => $id,
            'subject' => (string) ($newsletter['subject'] ?? ''),
            'total' => (int) ($row['total'] ?? 0),
            'sent' => (int) ($row['sent'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
        ];
    }

    /** @return array{campaigns:int,emails:int} */
    public static function totals(): array
    {
        $row = Database::fetch(
            'SELECT COUNT(*) AS campaigns, COALESCE(SUM(sent_count), 0) AS emails FROM newsletters'
        ) ?? [];

        return [
            'campaigns' => (int) ($row['campaigns'] ?? 0),
            'emails' => (int) ($row['emails'] ?? 0),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function archive(): array
    {
        return Database::fetchAll(
            "SELECT n.id, n.subject, n.recipients, n.sent_count, n.created_at,
                (SELECT COUNT(*) FROM newsletter_recipients r WHERE r.newsletter_id = n.id AND r.status = 'failed') AS failed,
                (SELECT COUNT(*) FROM newsletter_recipients r WHERE r.newsletter_id = n.id AND r.status = 'pending') AS pending
             FROM newsletters n
             ORDER BY n.id DESC"
        );
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $row = Database::fetch('SELECT * FROM newsletters WHERE id = ?', [$id]);

        return $row === null ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public static function recipientRows(int $id): array
    {
        return Database::fetchAll(
            'SELECT email, status, sent_at FROM newsletter_recipients WHERE newsletter_id = ? ORDER BY id ASC',
            [$id]
        );
    }

    /** @return list<int> */
    public static function pendingIds(): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT newsletter_id FROM newsletter_recipients WHERE status = 'pending' ORDER BY newsletter_id ASC"
        );

        return array_map(static fn (array $row): int => (int) $row['newsletter_id'], $rows);
    }

    private static function baseUrl(): string
    {
        $configured = rtrim((string) Env::get('APP_URL', ''), '/');
        if ($configured !== '') {
            return $configured;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

        return ($https ? 'https://' : 'http://') . $host;
    }

    private static function prepareHtml(string $html, string $base): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/javascript\s*:/i', '', $html) ?? $html;
        $html = preg_replace_callback(
            '/<iframe\b[^>]*\ssrc="([^"]+)"[^>]*>\s*<\/iframe>/i',
            static function (array $match): string {
                $src = $match[1];
                if (!preg_match('#^https://(www\.youtube-nocookie\.com|player\.vimeo\.com)/#', $src)) {
                    return '';
                }
                $safe = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');

                return '<p><a href="' . $safe . '">Guarda il video</a></p>';
            },
            $html
        ) ?? $html;
        $html = preg_replace_callback(
            '/\s(src|href)="(\/[^"]*)"/i',
            static function (array $match) use ($base): string {
                if (str_starts_with($match[2], '//')) {
                    return ' ' . $match[1] . '="' . $match[2] . '"';
                }

                return ' ' . $match[1] . '="' . $base . $match[2] . '"';
            },
            $html
        ) ?? $html;

        return $html;
    }

    private static function emailHtml(string $subject, string $body): string
    {
        $base = self::baseUrl();
        $profile = htmlspecialchars($base . '/app/profilo', ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $site = htmlspecialchars((string) Settings::get('site_name', 'FamilyPlan'), ENT_QUOTES, 'UTF-8');

        return '<!doctype html><html><body style="margin:0;background:#f6f3ee;color:#14221c">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:16px">'
            . '<tr><td style="padding:28px;font-family:Georgia,serif">'
            . '<p style="margin:0 0 8px;font-family:sans-serif;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#5c6b63">' . $site . '</p>'
            . '<h1 style="margin:0 0 18px;font-size:28px;line-height:1.2">' . $title . '</h1>'
            . '<div style="font-family:sans-serif;font-size:16px;line-height:1.6">' . $body . '</div>'
            . '<p style="margin:28px 0 0;font-family:sans-serif;font-size:13px;color:#5c6b63">Ricevi questa newsletter perché hai scelto di riceverla. Puoi disattivarla dal <a href="' . $profile . '">profilo</a>.</p>'
            . '</td></tr></table></td></tr></table></body></html>';
    }
}
