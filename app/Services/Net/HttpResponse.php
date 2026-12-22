<?php

namespace App\Services\Net;

final class HttpResponse
{
    /** @param array<string, string> $headers noms en minuscules */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly string $url = '',
        public readonly int $attempts = 1,
    ) {
    }
}