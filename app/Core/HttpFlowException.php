<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Interrompe il flusso HTTP nei test (redirect/abort) al posto di exit.
 */
final class HttpFlowException extends \RuntimeException
{
    public function __construct(
        public readonly string $kind,
        public readonly int $status,
        public readonly string $target = '',
        public readonly string $messageText = '',
        public readonly string $body = '',
    ) {
        parent::__construct(match ($kind) {
            'redirect' => 'Redirect ' . $status . ' → ' . $target,
            'html' => 'HTML ' . $status . ' (' . strlen($body) . ' bytes)',
            default => 'Abort ' . $status . ($messageText !== '' ? ': ' . $messageText : ''),
        });
    }

    public static function redirect(string $to, int $status): self
    {
        return new self('redirect', $status, $to);
    }

    public static function abort(int $status, string $message = ''): self
    {
        return new self('abort', $status, '', $message);
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self('html', $status, '', '', $body);
    }
}
