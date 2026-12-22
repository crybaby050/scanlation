<?php

namespace Tests\Feature;

use App\Services\Net\HttpResponse;
use App\Services\Net\IpPolicy;
use App\Services\Net\NetworkErrorKind;
use App\Services\Net\NetworkException;
use App\Services\Net\SafeHttpClient;
use App\Services\Net\UrlGuard;
use Closure;
use Tests\Support\FakeClock;
use Tests\Support\FakeHostResolver;
use Tests\Support\FakeTransport;
use Tests\TestCase;

class SafeHttpClientTest extends TestCase
{
    private FakeClock $clock;

    private FakeTransport $transport;

    private function client(array $queue, ?Closure $onSend = null): SafeHttpClient
    {
        $this->clock = new FakeClock;
        $this->transport = new FakeTransport($queue, $this->clock, $onSend);
        $resolver = new FakeHostResolver([
            'site.example.com' => ['93.184.216.34'],
            'interne.example.com' => ['10.0.0.1'],
        ]);

        return new SafeHttpClient(new UrlGuard($resolver, new IpPolicy), $this->transport, $this->clock);
    }

    private function fetch(SafeHttpClient $client, ?float $deadline = null, ?Closure $cancel = null): HttpResponse
    {
        return $client->get('https://site.example.com/a', ['site.example.com', 'interne.example.com'], 1000, [], $deadline, $cancel);
    }

    private function failure(SafeHttpClient $client, ?float $deadline = null, ?Closure $cancel = null): NetworkException
    {
        try {
            $this->fetch($client, $deadline, $cancel);
        } catch (NetworkException $e) {
            return $e;
        }

        $this->fail('Une NetworkException était attendue.');
    }

    private function reply(int $status, array $headers = []): HttpResponse
    {
        return new HttpResponse($status, $headers, '');
    }

    private function error(NetworkErrorKind $kind): NetworkException
    {
        return new NetworkException($kind, 'erreur');
    }

    public function test_succes_a_la_premiere_tentative(): void
    {
        $response = $this->fetch($this->client([$this->reply(200)]));

        $this->assertSame(1, $response->attempts);
        $this->assertCount(1, $this->transport->requests);
    }

    public function test_succes_a_la_deuxieme_apres_deux_secondes(): void
    {
        $this->fetch($this->client([$this->reply(503), $this->reply(200)]));

        $this->assertEquals([0, 2], $this->transport->times);
    }

    public function test_succes_a_la_troisieme_apres_deux_puis_cinq_secondes(): void
    {
        $this->fetch($this->client([$this->reply(503), $this->reply(503), $this->reply(200)]));

        $this->assertEquals([0, 2, 7], $this->transport->times);
    }

    public function test_echec_final_apres_exactement_trois_appels(): void
    {
        $e = $this->failure($this->client([$this->reply(503)]));

        $this->assertSame(3, $e->attempts);
        $this->assertCount(3, $this->transport->requests);
    }

    public function test_403_404_410_ne_sont_pas_reessayes(): void
    {
        foreach ([403, 404, 410] as $status) {
            $this->failure($this->client([$this->reply($status)]));
            $this->assertCount(1, $this->transport->requests);
        }
    }

    public function test_retry_after_court_est_respecte(): void
    {
        $this->fetch($this->client([$this->reply(429, ['retry-after' => '3']), $this->reply(200)]));

        $this->assertEquals([0, 3], $this->transport->times);
    }

    public function test_retry_after_trop_long_echoue_sans_attendre(): void
    {
        $e = $this->failure($this->client([$this->reply(429, ['retry-after' => '120'])]));

        $this->assertStringContainsString('attendre', $e->getMessage());
        $this->assertEquals(0, $this->clock->time);
        $this->assertCount(1, $this->transport->requests);
    }

    public function test_les_statuts_temporaires_sont_reessayes(): void
    {
        foreach ([408, 425, 500, 502, 503, 504] as $status) {
            $this->fetch($this->client([$this->reply($status), $this->reply(200)]));
            $this->assertCount(2, $this->transport->requests);
        }
    }

    public function test_les_pannes_reseau_sont_reessayees(): void
    {
        foreach ([NetworkErrorKind::Timeout, NetworkErrorKind::Connection, NetworkErrorKind::Network, NetworkErrorKind::DnsFailure] as $kind) {
            $this->fetch($this->client([$this->error($kind), $this->reply(200)]));
            $this->assertCount(2, $this->transport->requests);
        }
    }

    public function test_une_adresse_refusee_n_est_jamais_reessayee(): void
    {
        $client = $this->client([$this->reply(200)]);

        try {
            $client->get('https://interne.example.com/', ['interne.example.com'], 1000);
            $this->fail('Refus attendu.');
        } catch (NetworkException $e) {
            $this->assertSame(NetworkErrorKind::AddressNotPublic, $e->kind);
            $this->assertSame(1, $e->attempts);
        }

        $this->assertCount(0, $this->transport->requests);
    }

    public function test_annulation_pendant_une_pause(): void
    {
        $client = $this->client([$this->reply(503)]);
        $e = $this->failure($client, cancel: fn () => $this->clock->time >= 1);

        $this->assertSame(NetworkErrorKind::Cancelled, $e->kind);
        $this->assertCount(1, $this->transport->requests);
    }

    public function test_l_echeance_borne_les_essais_et_la_duree(): void
    {
        $client = $this->client([$this->error(NetworkErrorKind::Timeout)], function ($request) {
            $this->clock->time += $request->timeout;
        });
        $e = $this->failure($client, deadline: 30);

        $this->assertSame(NetworkErrorKind::DeadlineExceeded, $e->kind);
        $this->assertCount(2, $this->transport->requests);
        $this->assertLessThanOrEqual(30, $this->clock->time);
    }

    public function test_une_redirection_est_revalidee_et_suivie(): void
    {
        $this->fetch($this->client([$this->reply(302, ['location' => '/b']), $this->reply(200)]));

        $this->assertSame('https://site.example.com/b', $this->transport->requests[1]->target->url());
    }

    public function test_une_redirection_interne_est_refusee(): void
    {
        $e = $this->failure($this->client([$this->reply(302, ['location' => 'https://interne.example.com/'])]));

        $this->assertSame(NetworkErrorKind::AddressNotPublic, $e->kind);
        $this->assertCount(1, $this->transport->requests);
    }

    public function test_une_boucle_s_arrete_apres_trois_redirections(): void
    {
        $e = $this->failure($this->client([$this->reply(302, ['location' => '/a'])]));

        $this->assertSame(NetworkErrorKind::TooManyRedirects, $e->kind);
        $this->assertCount(4, $this->transport->requests);
    }

    public function test_les_erreurs_definitives_du_transport_ne_sont_pas_reessayees(): void
    {
        foreach ([NetworkErrorKind::Tls, NetworkErrorKind::TooLarge, NetworkErrorKind::ContentType, NetworkErrorKind::Cancelled] as $kind) {
            $this->failure($this->client([$this->error($kind)]));
            $this->assertCount(1, $this->transport->requests);
        }
    }
}