<?php

namespace App\Services\Net;

use Closure;

final class TransportRequest
{
    /**
     * @param  list<string>  $headers
     * @param  list<string>  $allowedTypes  vide = tous les types
     */
    public function __construct(
        public readonly ValidatedTarget $target,
        public readonly array $headers,
        public readonly int $maxBytes,
        public readonly array $allowedTypes,
        public readonly float $connectTimeout,
        public readonly float $timeout,
        public readonly ?Closure $isCancelled = null,
    ) {
    }
}