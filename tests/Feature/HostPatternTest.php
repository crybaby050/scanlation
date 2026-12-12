<?php

namespace Tests\Feature;

use App\Services\Net\HostPattern;
use Tests\TestCase;

class HostPatternTest extends TestCase
{
    public function test_des_noms_de_domaine_valides_sont_acceptes(): void
    {
        $valid = [
            'example.com', 'site.example.com', 'a.b.example.co.uk', 'xn--bcher-kva.example.com',
            'cdn-1.example.com', '123.example.com', 'example.xn--p1ai',
        ];

        foreach ($valid as $host) {
            $this->assertTrue(HostPattern::isValidHostname($host), $host);
        }
    }

    public function test_les_noms_invalides_adresses_ip_et_noms_internes_sont_refuses(): void
    {
        $invalid = [
            '', 'localhost', 'example', '127.0.0.1', '2130706433', '0x7f.1', 'example.123', '1.2.3.4',
            '-a.example.com', 'a-.example.com', 'a..example.com', '.example.com', 'example.com.',
            'a b.example.com', 'Example.com', 'exämple.com', 'example.c', str_repeat('a', 64).'.example.com',
            'under_score.example.com', 'example.com/path', 'example.com:443', 'user@example.com',
        ];

        foreach ($invalid as $host) {
            $this->assertFalse(HostPattern::isValidHostname($host), $host);
        }
    }

    public function test_les_motifs_de_liste_blanche_sont_valides_ou_refuses(): void
    {
        foreach (['example.com', '*.example.com', '*.cdn.example.co.uk'] as $pattern) {
            $this->assertTrue(HostPattern::isValid($pattern), $pattern);
        }

        $invalid = [
            '', '*', '*.', '*.com', '**.example.com', '*example.com', 'ex*.example.com',
            '*.*.example.com', 'example.*', '*.localhost', '*.example.com/path',
        ];

        foreach ($invalid as $pattern) {
            $this->assertFalse(HostPattern::isValid($pattern), $pattern);
        }
    }

    public function test_la_correspondance_entre_un_motif_et_un_hote(): void
    {
        $this->assertTrue(HostPattern::matches('site.example.com', 'site.example.com'));
        $this->assertTrue(HostPattern::matches('site.example.com', 'SITE.Example.COM'));
        $this->assertFalse(HostPattern::matches('site.example.com', 'autre.example.com'));
        $this->assertFalse(HostPattern::matches('site.example.com', 'sub.site.example.com'));

        $this->assertTrue(HostPattern::matches('*.example.com', 'cdn.example.com'));
        $this->assertTrue(HostPattern::matches('*.example.com', 'a.b.example.com'));

        // Le motif ne couvre pas le domaine lui-même, ni les noms qui lui ressemblent.
        $this->assertFalse(HostPattern::matches('*.example.com', 'example.com'));
        $this->assertFalse(HostPattern::matches('*.example.com', 'badexample.com'));
        $this->assertFalse(HostPattern::matches('*.example.com', 'example.com.evil.example.org'));
        $this->assertFalse(HostPattern::matches('*.example.com', 'cdn.example.com.evil.example.org'));

        // Un motif invalide ne correspond à rien.
        $this->assertFalse(HostPattern::matches('*.com', 'example.com'));
        $this->assertFalse(HostPattern::matches('*', 'example.com'));
    }
}