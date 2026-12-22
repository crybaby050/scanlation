<?php

namespace Tests\Feature;

use App\Services\Net\CurlTransport;
use App\Services\Net\IpPolicy;
use App\Services\Net\NetworkErrorKind;
use App\Services\Net\NetworkException;
use App\Services\Net\SafeHttpClient;
use App\Services\Net\TransportRequest;
use App\Services\Net\UrlGuard;
use App\Services\Net\ValidatedTarget;
use Closure;
use Tests\Support\FakeClock;
use Tests\Support\FakeHostResolver;
use Tests\TestCase;

class CurlTransportTest extends TestCase
{
    private $server;

    private int $port;

    private string $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->router = tempnam(sys_get_temp_dir(), 'router');
        file_put_contents($this->router, <<<'PHP'
        <?php
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        header('Content-Type: text/plain');

        if ($path === '/flaky') {
            $file = __FILE__.'.count';
            $count = (int) @file_get_contents($file) + 1;
            file_put_contents($file, $count);
            http_response_code($count < 3 ? 503 : 200);
        }
        if ($path === '/slow') {
            sleep(3);
        }
        if ($path === '/redirect') {
            header('Location: /ok', true, 302);
        }
        echo str_repeat('a', 100);
        PHP);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.$this->port, $this->router],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        for ($i = 0; $i < 100; $i++) {
            if ($connection = @fsockopen('127.0.0.1', $this->port)) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }

        $this->fail('Le serveur local n\'a pas démarré.');
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        @unlink($this->router);
        @unlink($this->router.'.count');

        parent::tearDown();
    }

    /** Cible construite à la main : la garde de production reste inchangée. */
    private function target(string $path, string $scheme = 'http'): ValidatedTarget
    {
        return new ValidatedTarget($scheme, 'local.test', $this->port, $path, '127.0.0.1');
    }

    private function request(string $path, int $max = 1000, array $types = [], ?Closure $cancel = null, string $scheme = 'http'): TransportRequest
    {
        return new TransportRequest($this->target($path, $scheme), [], $max, $types, 2, 5, $cancel);
    }

    private function kindOf(TransportRequest $request): NetworkErrorKind
    {
        try {
            (new CurlTransport)->send($request);
        } catch (NetworkException $e) {
            return $e->kind;
        }

        $this->fail('Une NetworkException était attendue.');
    }

    public function test_deux_503_puis_200_avec_ip_epinglee(): void
    {
        $guard = new class($this->target('/flaky')) extends UrlGuard
        {
            public function __construct(private ValidatedTarget $fixed)
            {
                parent::__construct(new FakeHostResolver, new IpPolicy);
            }

            public function validate(string $url, array $allowedHosts): ValidatedTarget
            {
                return $this->fixed;
            }
        };
        $client = new SafeHttpClient($guard, new CurlTransport, new FakeClock);

        $response = $client->get('http://local.test/flaky', ['local.test'], 1000);

        $this->assertSame(200, $response->status);
        $this->assertSame(3, $response->attempts);
    }

    public function test_la_taille_est_limitee(): void
    {
        $this->assertSame(NetworkErrorKind::TooLarge, $this->kindOf($this->request('/ok', max: 50)));
    }

    public function test_le_type_est_controle(): void
    {
        $this->assertSame(NetworkErrorKind::ContentType, $this->kindOf($this->request('/ok', types: ['image/png'])));
    }

    public function test_une_requete_en_cours_est_annulee(): void
    {
        $start = microtime(true);
        $kind = $this->kindOf($this->request('/slow', cancel: fn () => microtime(true) - $start > 0.3));

        $this->assertSame(NetworkErrorKind::Cancelled, $kind);
        $this->assertLessThan(1.5, microtime(true) - $start);
    }

    public function test_un_echec_tls_est_type(): void
    {
        $this->assertSame(NetworkErrorKind::Tls, $this->kindOf($this->request('/ok', scheme: 'https')));
    }

    public function test_curl_ne_suit_pas_les_redirections(): void
    {
        $response = (new CurlTransport)->send($this->request('/redirect'));

        $this->assertSame(302, $response->status);
        $this->assertSame('/ok', $response->headers['location']);
    }
}