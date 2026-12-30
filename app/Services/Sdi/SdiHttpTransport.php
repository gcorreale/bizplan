<?php

declare(strict_types=1);

namespace App\Services\Sdi;

interface SdiHttpTransport
{
    /**
     * @param array<string, string> $headers
     * @return array{status:int,body:string,error:string,timeout:bool}
     */
    public function request(string $method, string $url, array $headers, string $body = '', int $timeout = 20): array;
}
