<?php

namespace Tests\Support;

use App\Services\Net\Clock;

class FakeClock implements Clock
{
    public float $time = 0;

    public function now(): float
    {
        return $this->time;
    }

    public function sleep(float $seconds): void
    {
        $this->time += $seconds;
    }
}