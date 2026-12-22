<?php

namespace App\Providers;

use App\Services\Net\Clock;
use App\Services\Net\CurlTransport;
use App\Services\Net\DnsHostResolver;
use App\Services\Net\HostResolver;
use App\Services\Net\HttpTransport;
use App\Services\Net\SystemClock;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);
        $this->app->bind(HttpTransport::class, CurlTransport::class);
        $this->app->bind(Clock::class, SystemClock::class);
    }

    public function boot(): void
    {
        //
    }
}