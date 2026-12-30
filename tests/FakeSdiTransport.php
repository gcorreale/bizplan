<?php

declare(strict_types=1);

namespace Tests;

use App\Services\Sdi\SdiHttpTransport;

final class FakeSdiTransport implements SdiHttpTransport
{
    /** @var list<array{method:string,url:string,headers:array<string,string>,body:string}> */
    public array $calls = [];

    /** @var list<array{status:int,body:string,error:string,timeout:bool}|callable> */
    public array $queue = [];

    public function request(string $method, string $url, array $headers, string $body = '', int $timeout = 20): array
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $next = array_shift($this->queue);
        if (is_callable($next)) {
            return $next($method, $url, $headers, $body);
        }
        if (is_array($next)) {
            return $next;
        }

        return [
            'status' => 200,
            'body' => json_encode(['success' => true, 'data' => [], 'message' => '', 'error' => null], JSON_UNESCAPED_UNICODE) ?: '{}',
            'error' => '',
            'timeout' => false,
        ];
    }

    public function enqueue(int $status, array $payload, bool $timeout = false, string $error = ''): void
    {
        $this->queue[] = [
            'status' => $status,
            'body' => json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}',
            'error' => $error,
            'timeout' => $timeout,
        ];
    }

    public function enqueueTimeout(): void
    {
        $this->queue[] = [
            'status' => 0,
            'body' => '',
            'error' => 'Timeout nella chiamata a OpenAPI.',
            'timeout' => true,
        ];
    }

    public function calledProduction(): bool
    {
        foreach ($this->calls as $call) {
            $host = strtolower((string) (parse_url($call['url'], PHP_URL_HOST) ?? ''));
            if ($host === 'sdi.openapi.it') {
                return true;
            }
        }

        return false;
    }
}
