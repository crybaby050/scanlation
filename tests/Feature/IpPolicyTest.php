<?php

namespace Tests\Feature;

use App\Services\Net\IpPolicy;
use Tests\TestCase;

class IpPolicyTest extends TestCase
{
    public function test_les_adresses_publiques_sont_acceptees(): void
    {
        $public = [
            '8.8.8.8', '1.1.1.1', '93.184.216.34', '2606:4700:4700::1111', '2001:4860:4860::8888',
            // IPv4 encapsulée : jugée d'après l'IPv4 contenue (ici 8.8.8.8).
            '::ffff:8.8.8.8', '64:ff9b::808:808', '2002:0808:0808::1',
        ];

        foreach ($public as $ip) {
            $this->assertTrue((new IpPolicy)->isPublic($ip), $ip);
        }
    }

    public function test_les_adresses_privees_locales_et_reservees_sont_refusees(): void
    {
        $blocked = [
            // IPv4
            '127.0.0.1', '127.255.255.254', '10.0.0.1', '10.255.255.255', '172.16.0.1', '172.31.255.255',
            '192.168.1.1', '192.168.255.255', '169.254.169.254', '169.254.0.1', '100.64.0.1', '100.127.255.255',
            '0.0.0.0', '0.1.2.3', '224.0.0.1', '239.255.255.255', '240.0.0.1', '255.255.255.255',
            '198.18.0.1', '198.19.255.255', '192.0.2.1', '198.51.100.1', '203.0.113.5', '192.0.0.8',
            // IPv6
            '::1', '::', 'fe80::1', 'fc00::1', 'fd12:3456::1', 'ff02::1', 'fec0::1', '100::1', '1::1',
            '2001:db8::1', '2001::1', '2001:10::1', '3fff::1', '::127.0.0.1',
            // IPv4 encapsulée : jugée d'après l'IPv4 contenue.
            '::ffff:127.0.0.1', '::ffff:10.0.0.1', '::ffff:169.254.169.254',
            '64:ff9b::7f00:1', '64:ff9b::a00:1', '64:ff9b::a9fe:a9fe', '64:ff9b:1::1',
            '2002:7f00:1::1', '2002:0a00:1::1',
        ];

        foreach ($blocked as $ip) {
            $this->assertFalse((new IpPolicy)->isPublic($ip), $ip);
        }
    }

    public function test_les_bornes_des_intervalles_sont_exactes(): void
    {
        $justOutside = [
            '9.255.255.255', '11.0.0.0', '100.63.255.255', '100.128.0.0', '126.255.255.255', '128.0.0.1',
            '169.253.255.255', '169.255.0.0', '172.15.255.255', '172.32.0.0', '192.167.255.255', '192.169.0.0',
            '198.17.255.255', '198.20.0.0', '223.255.255.255',
        ];

        foreach ($justOutside as $ip) {
            $this->assertTrue((new IpPolicy)->isPublic($ip), $ip);
        }

        $justInside = ['10.0.0.0', '100.64.0.0', '127.0.0.0', '169.254.0.0', '172.16.0.0', '192.168.0.0', '198.18.0.0', '224.0.0.0'];

        foreach ($justInside as $ip) {
            $this->assertFalse((new IpPolicy)->isPublic($ip), $ip);
        }
    }

    public function test_ce_qui_n_est_pas_une_adresse_ip_valide_est_refuse(): void
    {
        $invalid = ['', 'abc', 'localhost', '127.1', '999.1.1.1', '1.2.3', '0x7f.0.0.1', '1.2.3.4.5', '2130706433', '[::1]', '::1%eth0'];

        foreach ($invalid as $ip) {
            $this->assertFalse((new IpPolicy)->isPublic($ip), $ip);
        }
    }
}