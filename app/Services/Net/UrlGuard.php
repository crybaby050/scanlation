<?php

namespace App\Services\Net;

class UrlGuard
{
    private const MAX_LENGTH = 2048;

    public function __construct(
        private HostResolver $resolver,
        private IpPolicy $ipPolicy,
    ) {
    }

    /**
     * @param  list<string>  $allowedHosts  motifs de la liste blanche ("site.example.com", "*.cdn.example.com")
     *
     * @throws NetworkException
     */
    public function validate(string $url, array $allowedHosts): ValidatedTarget
    {
        $url = trim($url, " \t\r\n");

        // 1. Forme : aucun espace, caractère de contrôle, octet non ASCII ni antislash.
        if ($url === '' || strlen($url) > self::MAX_LENGTH || preg_match('/[\x00-\x20\x7F-\xFF\\\\]/', $url) === 1) {
            throw $this->refuse(NetworkErrorKind::InvalidUrl);
        }

        if (! preg_match('#^([A-Za-z][A-Za-z0-9+.-]*)://([^/?\#]*)(/[^?\#]*)?(\?[^\#]*)?(\#.*)?$#', $url, $parts)) {
            throw $this->refuse(NetworkErrorKind::InvalidUrl);
        }

        // 2. Schéma.
        $scheme = strtolower($parts[1]);

        if (! in_array($scheme, $this->allowedSchemes(), true)) {
            throw $this->refuse(NetworkErrorKind::SchemeNotAllowed);
        }

        // 3. Nom d'hôte et port. Identifiants, crochets (IPv6) et adresses IP sont refusés.
        $authority = $parts[2];

        if ($authority === '' || preg_match('/[@\[\]]/', $authority) === 1) {
            throw $this->refuse(NetworkErrorKind::InvalidUrl);
        }

        $host = $authority;
        $port = null;

        if (str_contains($authority, ':')) {
            $position = strrpos($authority, ':');
            $host = substr($authority, 0, $position);
            $portText = substr($authority, $position + 1);

            if ($host === '' || ! ctype_digit($portText) || strlen($portText) > 5) {
                throw $this->refuse(NetworkErrorKind::InvalidUrl);
            }

            $port = (int) $portText;
        }

        $host = strtolower($host);

        if (str_ends_with($host, '.')) {
            $host = substr($host, 0, -1);
        }

        if (! HostPattern::isValidHostname($host)) {
            throw $this->refuse(NetworkErrorKind::InvalidUrl);
        }

        // 4. Port : uniquement celui du schéma.
        $defaultPort = $scheme === 'https' ? 443 : 80;

        if ($port !== null && $port !== $defaultPort) {
            throw $this->refuse(NetworkErrorKind::PortNotAllowed);
        }

        // 5. Liste blanche, AVANT toute résolution DNS.
        if (! $this->isHostAllowed($host, $allowedHosts)) {
            throw $this->refuse(NetworkErrorKind::HostNotAllowed);
        }

        // 6. et 7. Une seule résolution ; toutes les adresses doivent être publiques.
        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            throw $this->refuse(NetworkErrorKind::DnsFailure);
        }

        foreach ($addresses as $address) {
            if (! $this->ipPolicy->isPublic($address)) {
                throw $this->refuse(NetworkErrorKind::AddressNotPublic);
            }
        }

        $path = ($parts[3] ?? '') === '' ? '/' : $parts[3];

        return new ValidatedTarget($scheme, $host, $port ?? $defaultPort, $path.($parts[4] ?? ''), $this->pickAddress($addresses));
    }

    /**
     * @return list<string>
     */
    private function allowedSchemes(): array
    {
        return config('scanlation.url_import.allow_http') ? ['https', 'http'] : ['https'];
    }

    /**
     * @param  list<string>  $allowedHosts
     */
    private function isHostAllowed(string $host, array $allowedHosts): bool
    {
        foreach ($allowedHosts as $pattern) {
            if (HostPattern::matches($pattern, $host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * IPv4 de préférence (plus répandue), sinon la première adresse.
     *
     * @param  list<string>  $addresses
     */
    private function pickAddress(array $addresses): string
    {
        foreach ($addresses as $address) {
            if (! str_contains($address, ':')) {
                return $address;
            }
        }

        return $addresses[0];
    }

    private function refuse(NetworkErrorKind $kind): NetworkException
    {
        $message = match ($kind) {
            NetworkErrorKind::InvalidUrl => 'Adresse invalide.',
            NetworkErrorKind::SchemeNotAllowed => config('scanlation.url_import.allow_http')
                ? 'Seules les adresses http et https sont acceptées.'
                : 'Seules les adresses https sont acceptées.',
            NetworkErrorKind::PortNotAllowed => 'Ce port n\'est pas autorisé.',
            NetworkErrorKind::HostNotAllowed => 'Ce site n\'est pas autorisé : aucun profil de site ne le déclare.',
            NetworkErrorKind::DnsFailure => 'Le nom de domaine n\'a pas pu être résolu.',
            default => 'Adresse non autorisée.',
        };

        return new NetworkException($kind, $message);
    }
}