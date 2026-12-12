<?php

namespace App\Services\Net;

final class HostPattern
{
    /**
     * Nom de domaine ASCII, en minuscules, d'au moins deux parties. Les noms internationaux doivent
     * être donnés sous leur forme "xn--".
     */
    public static function isValidHostname(string $host): bool
    {
        if ($host === '' || strlen($host) > 253 || $host !== strtolower($host)) {
            return false;
        }

        $labels = explode('.', $host);

        if (count($labels) < 2) {
            return false;
        }

        foreach ($labels as $label) {
            if (! preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label)) {
                return false;
            }
        }

        // Le dernier élément doit être alphabétique (ou "xn--") : jamais numérique comme dans une adresse IP.
        return preg_match('/^([a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', end($labels)) === 1;
    }

    public static function isValid(string $pattern): bool
    {
        if (str_starts_with($pattern, '*.')) {
            $base = substr($pattern, 2);

            return substr_count($base, '.') >= 1 && self::isValidHostname($base);
        }

        return self::isValidHostname($pattern);
    }

    public static function matches(string $pattern, string $host): bool
    {
        $pattern = strtolower($pattern);
        $host = strtolower($host);

        if (! self::isValid($pattern) || ! self::isValidHostname($host)) {
            return false;
        }

        if (str_starts_with($pattern, '*.')) {
            $suffix = substr($pattern, 1);

            return str_ends_with($host, $suffix) && strlen($host) > strlen($suffix);
        }

        return $pattern === $host;
    }
}