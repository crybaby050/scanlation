<?php

namespace App\Services\Net;

class IpPolicy
{
    private const IPV4_BLOCKED = [
        '0.0.0.0/8',        // "ce réseau"
        '10.0.0.0/8',       // privé
        '100.64.0.0/10',    // CGNAT
        '127.0.0.0/8',      // boucle locale
        '169.254.0.0/16',   // lien local, dont les métadonnées cloud 169.254.169.254
        '172.16.0.0/12',    // privé
        '192.0.0.0/24',     // protocoles IETF
        '192.0.2.0/24',     // documentation
        '192.88.99.0/24',   // relais 6to4 (obsolète)
        '192.168.0.0/16',   // privé
        '198.18.0.0/15',    // tests de performance
        '198.51.100.0/24',  // documentation
        '203.0.113.0/24',   // documentation
        '224.0.0.0/4',      // multicast
        '240.0.0.0/4',      // réservé, dont 255.255.255.255
    ];

    private const IPV6_BLOCKED_INSIDE_GLOBAL = [
        '2001::/23',        // protocoles IETF, dont Teredo
        '2001:db8::/32',    // documentation
        '3fff::/20',        // documentation
    ];

    public function isPublic(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        return strlen($packed) === 4 ? $this->isPublicV4($packed) : $this->isPublicV6($packed);
    }

    private function isPublicV4(string $packed): bool
    {
        foreach (self::IPV4_BLOCKED as $cidr) {
            if ($this->inCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private function isPublicV6(string $packed): bool
    {
        // IPv4 encapsulée : on juge l'IPv4 contenue.
        if ($this->inCidr($packed, '::ffff:0:0/96') || $this->inCidr($packed, '64:ff9b::/96')) {
            return $this->isPublicV4(substr($packed, 12, 4));
        }

        if ($this->inCidr($packed, '64:ff9b:1::/48')) {
            return false;
        }

        // Seules les adresses d'usage global sont acceptées : tout le reste (::1, fe80::, fc00::, ff00::...) est refusé.
        if (! $this->inCidr($packed, '2000::/3')) {
            return false;
        }

        // 6to4 : l'IPv4 est dans les octets 3 à 6.
        if ($this->inCidr($packed, '2002::/16')) {
            return $this->isPublicV4(substr($packed, 2, 4));
        }

        foreach (self::IPV6_BLOCKED_INSIDE_GLOBAL as $cidr) {
            if ($this->inCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    /**
     * L'adresse (en binaire) appartient-elle à l'intervalle "base/bits" ?
     */
    private function inCidr(string $packed, string $cidr): bool
    {
        [$base, $bits] = explode('/', $cidr);

        $baseBinary = inet_pton($base);
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);

        if ($bytes > 0 && substr($packed, 0, $bytes) !== substr($baseBinary, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($baseBinary[$bytes]) & $mask);
    }
}