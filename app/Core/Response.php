<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function html(string $html, int $status = 200): never
    {
        if (self::throwInTests()) {
            throw HttpFlowException::html($html, $status);
        }
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
        exit;
    }

    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function redirect(string $to, int $status = 302): never
    {
        if (!str_starts_with($to, 'http://') && !str_starts_with($to, 'https://')) {
            $to = '/' . ltrim($to, '/');
            if ($to === '//') {
                $to = '/';
            }
        }
        if (self::throwInTests()) {
            throw HttpFlowException::redirect($to, $status);
        }
        http_response_code($status);
        header('Location: ' . $to);
        exit;
    }

    public static function abort(int $status, string $message = ''): never
    {
        if (self::throwInTests()) {
            throw HttpFlowException::abort($status, $message);
        }
        if ($status === 404) {
            View::render('public.error', [
                'title' => 'Pagina non trovata',
                'code' => 404,
                'message' => $message !== '' ? $message : 'La pagina richiesta non esiste.',
            ], 'public', 404);
        }
        if ($status === 403) {
            View::render('public.error', [
                'title' => 'Accesso negato',
                'code' => 403,
                'message' => $message !== '' ? $message : 'Non hai i permessi per vedere questa risorsa.',
            ], 'public', 403);
        }
        if ($status === 429) {
            View::render('public.error', [
                'title' => 'Troppe richieste',
                'code' => 429,
                'message' => $message !== '' ? $message : 'Hai effettuato troppe richieste. Riprova tra poco.',
            ], 'public', 429);
        }
        View::render('public.error', [
            'title' => 'Errore',
            'code' => $status,
            'message' => $message !== '' ? $message : 'Si è verificato un errore.',
        ], 'public', $status);
    }

    private static function throwInTests(): bool
    {
        return Env::get('APP_ENV') === 'testing';
    }

    public static function text(string $body, string $contentType, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: ' . $contentType);
        echo $body;
        exit;
    }

    public static function download(string $body, string $filename, string $contentType, int $status = 200): never
    {
        $safe = preg_replace('/[\r\n"\\\\]/', '_', $filename) ?: 'download.bin';
        http_response_code($status);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $safe . '"');
        header('Content-Length: ' . (string) strlen($body));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $body;
        exit;
    }
}
