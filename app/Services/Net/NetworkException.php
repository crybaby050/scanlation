<?php

namespace App\Services\Net;

use RuntimeException;

class NetworkException extends RuntimeException
{
    public function __construct(
        public readonly NetworkErrorKind $kind,
        string $userMessage,
        public readonly ?int $status = null,
        public readonly ?int $retryAfterSeconds = null,
        public readonly int $attempts = 1,
    ) {
        parent::__construct($userMessage);
    }

    public function withAttempts(int $attempts): self
    {
        return new self($this->kind, $this->getMessage(), $this->status, $this->retryAfterSeconds, $attempts);
    }
}