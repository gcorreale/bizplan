<?php

declare(strict_types=1);

namespace App\Core;

final class Mailer
{
    public static function send(
        string $to,
        string $subject,
        string $html,
        string $text = '',
        ?string $fromEmail = null,
        ?string $fromName = null
    ): bool {
        $host = Settings::get('smtp_host', '');
        $from = $fromEmail !== null && $fromEmail !== ''
            ? $fromEmail
            : Settings::get('smtp_from_email', Settings::get('contact_email', 'noreply@localhost'));
        $name = $fromName !== null && $fromName !== ''
            ? $fromName
            : Settings::get('smtp_from_name', Settings::get('site_name', 'FamilyPlan'));

        if ($text === '') {
            $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        }

        if ($host === '') {
            return self::native($to, $subject, $html, $from, $name);
        }

        return self::smtp($to, $subject, $html, $text, $from, $name);
    }

    private static function native(string $to, string $subject, string $html, string $from, string $fromName): bool
    {
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . sprintf('"%s" <%s>', self::encode($fromName), $from),
            'X-Mailer: FamilyPlan',
        ];
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, implode("\r\n", $headers));
    }

    private static function smtp(
        string $to,
        string $subject,
        string $html,
        string $text,
        string $from,
        string $fromName
    ): bool {
        $host = Settings::get('smtp_host', 'localhost');
        $port = (int) Settings::get('smtp_port', '587');
        $user = Settings::get('smtp_user', '');
        $pass = Settings::get('smtp_pass', '');
        $enc = strtolower(Settings::get('smtp_encryption', 'tls'));

        $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT);
        if (!is_resource($fp)) {
            error_log('SMTP connect failed: ' . $errstr);
            return false;
        }
        stream_set_timeout($fp, 12);

        try {
            self::expect($fp, 220);
            self::cmd($fp, 'EHLO familyplan.local');
            self::expect($fp, 250);
            if ($enc === 'tls') {
                self::cmd($fp, 'STARTTLS');
                self::expect($fp, 220);
                stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                self::cmd($fp, 'EHLO familyplan.local');
                self::expect($fp, 250);
            }
            if ($user !== '') {
                self::cmd($fp, 'AUTH LOGIN');
                self::expect($fp, 334);
                self::cmd($fp, base64_encode($user));
                self::expect($fp, 334);
                self::cmd($fp, base64_encode($pass));
                self::expect($fp, 235);
            }
            self::cmd($fp, 'MAIL FROM:<' . $from . '>');
            self::expect($fp, 250);
            self::cmd($fp, 'RCPT TO:<' . $to . '>');
            self::expect($fp, 250);
            self::cmd($fp, 'DATA');
            self::expect($fp, 354);

            $boundary = 'fp_' . bin2hex(random_bytes(8));
            $headers = [
                'Date: ' . date('r'),
                'To: <' . $to . '>',
                'From: "' . self::encode($fromName) . '" <' . $from . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];
            $body = implode("\r\n", $headers) . "\r\n\r\n";
            $body .= '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $text . "\r\n";
            $body .= '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . $html . "\r\n";
            $body .= '--' . $boundary . "--\r\n.";
            self::cmd($fp, $body);
            self::expect($fp, 250);
            self::cmd($fp, 'QUIT');
            fclose($fp);
            return true;
        } catch (\Throwable $e) {
            error_log('SMTP error: ' . $e->getMessage());
            fclose($fp);
            return false;
        }
    }

    private static function cmd($fp, string $line): void
    {
        fwrite($fp, $line . "\r\n");
    }

    private static function expect($fp, int $code): void
    {
        $response = '';
        while (!feof($fp)) {
            $line = fgets($fp, 512);
            if ($line === false) {
                break;
            }
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        if (!str_starts_with($response, (string) $code)) {
            throw new \RuntimeException('SMTP unexpected: ' . trim($response));
        }
    }

    private static function encode(string $value): string
    {
        return str_replace(['"', "\r", "\n"], '', $value);
    }
}
