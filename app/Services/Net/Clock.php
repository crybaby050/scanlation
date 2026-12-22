<?php

namespace App\Services\Net;

interface Clock
{
    public function now(): float;

    public function sleep(float $seconds): void;
}