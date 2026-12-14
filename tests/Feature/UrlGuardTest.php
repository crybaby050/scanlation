<?php

namespace Tests\Feature;

use App\Services\Net\IpPolicy;
use App\Services\Net\NetworkErrorKind;
use App\Services\Net\NetworkException;
use App\Services\Net\UrlGuard;
use Tests\Support\FakeHostResolver;
use Tests\TestCase;

class UrlGuardTest extends TestCase
{
    private const ALLOWED = ['site.example.com', '*.cdn.example.com'];

    private FakeHostResolver $resolver;

    /**
     * @param  array<string, list<string>>|null  $map
     * @param  array<string, list<list<string>>>  $sequences
     */
    private function makeGuard(?array $map = null, array $sequences = []): UrlGuard
    {
        $map ??= [
            'site.example.com' => ['93.184.216.34'],
            'img.cdn.example.com' => ['93.184.216.35'],
            'a.b.cdn.example.com' => ['93.184.216.36'],
        ];

        $this->resolver = new FakeHostResolver($map, $sequences);

        return new UrlGuard($this->resolver, new IpPolicy);
    }

    /**
     * Vérifie qu'une adresse est refusée pour la raison attendue.
     */
    private function assertRefused(NetworkErrorKind $kind, UrlGuard $guard, string $url, array $allowed = self::ALLOWED): NetworkException
    {
        try {
            $guard->validate($url, $allowed);
        } catch (NetworkException $e) {
            $this->assertSame($kind, $e->kind, "{$url} : ".$e->getMessage());

            return $e;
        }

        $this->fail("Adresse acceptée à tort : {$url}");
    }

    public function test_une_adresse_valide_est_normalisee_et_l_adresse_ip_est_retenue(): void
    {
        $target = $this->makeGuard()->validate("  HTTPS://Site.Example.COM./chap/1?x=2&y=3#ancre \n", self::ALLOWED);

        $this->assertSame('https', $target->scheme);
        $this->assertSame('site.example.com', $target->host);
        $this->assertSame(443, $target->port);
        $this->assertSame('/chap/1?x=2&y=3', $target->pathAndQuery);
        $this->assertSame('93.184.216.34', $target->ip);
        $this->assertSame('https://site.example.com/chap/1?x=2&y=3', $target->url());

        $explicit = $this->makeGuard()->validate('https://site.example.com:443/a', self::ALLOWED);
        $this->assertSame('https://site.example.com/a', $explicit->url());
    }

    public function test_un_chemin_vide_devient_la_racine(): void
    {
        $guard = $this->makeGuard();

        $this->assertSame('/', $guard->validate('https://site.example.com', self::ALLOWED)->pathAndQuery);
        $this->assertSame('/?x=1', $guard->validate('https://site.example.com?x=1', self::ALLOWED)->pathAndQuery);
    }

    public function test_seul_le_schema_https_est_accepte_par_defaut(): void
    {
        $guard = $this->makeGuard();

        $urls = [
            'ftp://site.example.com/', 'file:///etc/passwd', 'gopher://site.example.com/', 'ws://site.example.com/',
            'ldap://site.example.com/', 'dict://site.example.com/', 'http://site.example.com/',
        ];

        foreach ($urls as $url) {
            $this->assertRefused(NetworkErrorKind::SchemeNotAllowed, $guard, $url);
        }

        $this->assertSame([], $this->resolver->calls);
    }

    public function test_http_est_accepte_seulement_si_la_configuration_l_autorise(): void
    {
        config(['scanlation.url_import.allow_http' => true]);

        $guard = $this->makeGuard();
        $target = $guard->validate('http://site.example.com/a', self::ALLOWED);

        $this->assertSame('http', $target->scheme);
        $this->assertSame(80, $target->port);
        $this->assertSame('http://site.example.com/a', $target->url());

        $this->assertRefused(NetworkErrorKind::PortNotAllowed, $guard, 'http://site.example.com:8080/');
        $this->assertRefused(NetworkErrorKind::PortNotAllowed, $guard, 'http://site.example.com:443/');
        $this->assertRefused(NetworkErrorKind::SchemeNotAllowed, $guard, 'ftp://site.example.com/');
    }

    public function test_les_adresses_mal_formees_sont_refusees_sans_aucune_resolution_dns(): void
    {
        $guard = $this->makeGuard();

        $malformed = [
            '', '   ', 'pas une adresse', 'site.example.com/chapitre', 'https://', 'https:///chemin',
            'https://site.example.com@evil.example.org/', 'https://user:pass@site.example.com/',
            'https://site.example.com\\@evil.example.org/', 'https://site.example.com/a b',
            "https://site.example.com/\x00", "https://site.example.com/\r\nHost: evil.example.org",
            'https://[::1]/', 'https://[2001:db8::1]:443/', 'https://exämple.com/', 'javascript:alert(1)',
            'data:text/html,test', 'https://site.example.com:/', 'https://site.example.com:abc/',
            'https://site.example.com/'.str_repeat('a', 2100),
            "\x00https://site.example.com/", "https://site.example.com/\x0b", "\x0chttps://site.example.com/",
        ];

        foreach ($malformed as $url) {
            $this->assertRefused(NetworkErrorKind::InvalidUrl, $guard, $url);
        }

        $this->assertSame([], $this->resolver->calls, 'Un nom a été résolu avant la fin de la validation.');
    }

    public function test_les_adresses_ip_et_les_noms_internes_sont_refuses_sans_resolution_dns(): void
    {
        $guard = $this->makeGuard();

        $urls = [
            'https://127.0.0.1/', 'https://10.0.0.1/', 'https://169.254.169.254/latest/meta-data/',
            'https://2130706433/', 'https://0x7f000001/', 'https://0177.0.0.1/', 'https://127.1/',
            'https://localhost/', 'https://internal/', 'https://192.168.0.1:443/', 'https://8.8.8.8/',
            'https://%31%32%37.0.0.1/',
        ];

        foreach ($urls as $url) {
            $this->assertRefused(NetworkErrorKind::InvalidUrl, $guard, $url);
        }

        $this->assertSame([], $this->resolver->calls);
    }

    public function test_seul_le_port_standard_est_accepte(): void
    {
        $guard = $this->makeGuard();

        foreach ([':8443', ':22', ':6379', ':5432', ':80', ':0', ':65536', ':99999'] as $port) {
            $this->assertRefused(NetworkErrorKind::PortNotAllowed, $guard, "https://site.example.com{$port}/");
        }

        $this->assertSame('93.184.216.34', $guard->validate('https://site.example.com:443/', self::ALLOWED)->ip);
        $this->assertSame([], array_diff($this->resolver->calls, ['site.example.com']));
    }

    public function test_un_hote_hors_liste_blanche_est_refuse_sans_resolution_dns(): void
    {
        $guard = $this->makeGuard();

        $urls = [
            'https://autre.example.org/', 'https://site.example.com.evil.example.org/', 'https://evil-site.example.com/',
            'https://cdn.example.com/', 'https://evilcdn.example.com/', 'https://sub.site.example.com/',
        ];

        foreach ($urls as $url) {
            $this->assertRefused(NetworkErrorKind::HostNotAllowed, $guard, $url);
        }

        // Liste vide, ou ne contenant que des motifs invalides : tout est refusé.
        $this->assertRefused(NetworkErrorKind::HostNotAllowed, $guard, 'https://site.example.com/', []);
        $this->assertRefused(NetworkErrorKind::HostNotAllowed, $guard, 'https://site.example.com/', ['*', '*.com', 'localhost', '']);

        $this->assertSame([], $this->resolver->calls);
    }

    public function test_un_motif_joker_couvre_les_sous_domaines(): void
    {
        $guard = $this->makeGuard();

        $this->assertSame('93.184.216.35', $guard->validate('https://img.cdn.example.com/a.jpg', self::ALLOWED)->ip);
        $this->assertSame('93.184.216.36', $guard->validate('https://a.b.cdn.example.com/x', self::ALLOWED)->ip);
    }

    public function test_un_nom_qui_ne_se_resout_pas_ou_qui_pointe_vers_une_adresse_interne_est_refuse(): void
    {
        $guard = $this->makeGuard(['inconnu.cdn.example.com' => []]);
        $this->assertRefused(NetworkErrorKind::DnsFailure, $guard, 'https://inconnu.cdn.example.com/');

        // Une seule adresse interdite parmi des adresses publiques suffit à refuser.
        $guard = $this->makeGuard(['site.example.com' => ['93.184.216.34', '10.0.0.5']]);
        $this->assertRefused(NetworkErrorKind::AddressNotPublic, $guard, 'https://site.example.com/');

        $internal = [
            '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0',
            '::1', 'fe80::1', 'fc00::1', '::ffff:127.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::1',
        ];

        foreach ($internal as $ip) {
            $guard = $this->makeGuard(['site.example.com' => [$ip]]);
            $this->assertRefused(NetworkErrorKind::AddressNotPublic, $guard, 'https://site.example.com/');
        }
    }

    public function test_l_adresse_epinglee_prefere_ipv4_sinon_ipv6(): void
    {
        $guard = $this->makeGuard(['site.example.com' => ['2606:4700:4700::1111', '93.184.216.34']]);
        $this->assertSame('93.184.216.34', $guard->validate('https://site.example.com/', self::ALLOWED)->ip);

        $guard = $this->makeGuard(['site.example.com' => ['2606:4700:4700::1111']]);
        $this->assertSame('2606:4700:4700::1111', $guard->validate('https://site.example.com/', self::ALLOWED)->ip);
    }

    public function test_une_validation_ne_resout_le_nom_qu_une_fois_donc_un_dns_rebinding_est_inoperant(): void
    {
        // Premier appel : adresse publique. Second appel : adresse interne.
        $guard = $this->makeGuard([], ['site.example.com' => [['93.184.216.34'], ['127.0.0.1']]]);

        $target = $guard->validate('https://site.example.com/', self::ALLOWED);

        // L'adresse retenue est celle qui vient d'être validée, et le nom n'a été demandé qu'une fois :
        // aucune seconde résolution ne peut donner une autre adresse entre le contrôle et la connexion.
        $this->assertSame('93.184.216.34', $target->ip);
        $this->assertSame(['site.example.com'], $this->resolver->calls);

        // Une nouvelle validation (par exemple pour une redirection) refait un contrôle complet : la réponse interne est refusée.
        $this->assertRefused(NetworkErrorKind::AddressNotPublic, $guard, 'https://site.example.com/autre');
        $this->assertSame(['site.example.com', 'site.example.com'], $this->resolver->calls);
    }

    public function test_les_messages_d_erreur_ne_revelent_ni_adresse_ip_ni_detail_interne(): void
    {
        $guard = $this->makeGuard(['site.example.com' => ['10.0.0.5']]);

        $exception = $this->assertRefused(NetworkErrorKind::AddressNotPublic, $guard, 'https://site.example.com/');

        $this->assertSame('Adresse non autorisée.', $exception->getMessage());
        $this->assertStringNotContainsString('10.0.0.5', $exception->getMessage());
        $this->assertStringNotContainsString('site.example.com', $exception->getMessage());
    }
}