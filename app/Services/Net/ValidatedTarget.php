<?php

namespace App\Services\Net;

final class ValidatedTarget
{
    public function __construct(
        public readonly string $scheme,
        public readonly string $host,
        public readonly int $port,
        public readonly string $pathAndQuery,
        public readonly string $ip,
    ) {
    }

    /**
     * Adresse normalisée (le port par défaut n'est pas écrit, le fragment est supprimé).
     */
    public function url(): string
    {
        $default = $this->scheme === 'https' ? 443 : 80;
        $authority = $this->port === $default ? $this->host : $this->host.':'.$this->port;

        return $this->scheme.'://'.$authority.$this->pathAndQuery;
    }
}