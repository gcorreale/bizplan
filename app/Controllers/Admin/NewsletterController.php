<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Env;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\User;

final class NewsletterController
{
    public function index(Request $request): void
    {
        $recipients = User::newsletterRecipients();
        View::render('admin.newsletter', [
            'title' => 'Newsletter',
            'recipients' => count($recipients),
            'history' => Database::fetchAll(
                'SELECT id, subject, recipients, sent_count, created_at FROM newsletters ORDER BY id DESC LIMIT 12'
            ),
        ], 'admin');
    }

    public function send(Request $request): void
    {
        $subject = $request->string('subject');
        $html = trim((string) $request->input('content', ''));
        $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        if ($subject === '' || mb_strlen($subject) > 160) {
            Session::flash('error', 'Scrivi un oggetto, massimo 160 caratteri.');
            Session::flash('old', ['subject' => $subject, 'content' => $html]);
            Response::redirect('/admin/newsletter');
        }
        if ($plain === '') {
            Session::flash('error', 'Scrivi il messaggio della newsletter.');
            Session::flash('old', ['subject' => $subject, 'content' => $html]);
            Response::redirect('/admin/newsletter');
        }

        $recipients = User::newsletterRecipients();
        if ($recipients === []) {
            Session::flash('error', 'Nessun utente attivo ha scelto di ricevere la newsletter.');
            Response::redirect('/admin/newsletter');
        }

        $message = $this->emailHtml($subject, $this->prepareHtml($html, $this->baseUrl()));
        $sent = 0;
        foreach ($recipients as $person) {
            $email = (string) ($person['email'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (Mailer::send($email, $subject, $message)) {
                $sent++;
            }
        }

        Database::insert(
            'INSERT INTO newsletters (subject, body_html, recipients, sent_count) VALUES (?, ?, ?, ?)',
            [$subject, $html, count($recipients), $sent]
        );

        $failed = count($recipients) - $sent;
        if ($sent === 0) {
            Session::flash('error', 'Nessuna email è partita. Controlla la configurazione SMTP.');
        } elseif ($failed > 0) {
            Session::flash('success', 'Newsletter inviata a ' . $sent . ' utenti. ' . $failed . ' invii non riusciti.');
        } else {
            Session::flash('success', 'Newsletter inviata a ' . $sent . ' utenti.');
        }
        Response::redirect('/admin/newsletter');
    }

    private function baseUrl(): string
    {
        $configured = rtrim((string) Env::get('APP_URL', ''), '/');
        if ($configured !== '') {
            return $configured;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

        return ($https ? 'https://' : 'http://') . $host;
    }

    private function prepareHtml(string $html, string $base): string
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

    private function emailHtml(string $subject, string $body): string
    {
        $base = $this->baseUrl();
        $profile = htmlspecialchars($base . '/app/profilo', ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $site = htmlspecialchars((string) \App\Core\Settings::get('site_name', 'FamilyPlan'), ENT_QUOTES, 'UTF-8');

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
