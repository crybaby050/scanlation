<?php

namespace Tests\Support;

use App\Services\Net\HttpResponse;
use App\Services\Net\HttpTransport;
use App\Services\Net\NetworkException;
use App\Services\Net\TransportRequest;
use Closure;

class FakeTransport implements HttpTransport
{
    public array $requests = [];

    public array $times = [];

    /** La dernière réponse de la liste est répétée. */
    public function __construct(private array $queue, private FakeClock $clock, private ?Closure $onSend = null)
    {
    }

    public function send(TransportRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $this->times[] = $this->clock->time;

        if ($this->onSend) {
            ($this->onSend)($request);
        }

        $next = count($this->queue) > 1 ? array_shift($this->queue) : $this->queue[0];

        if ($next instanceof NetworkException) {
            throw $next;
        }

        return $next;
    }
}