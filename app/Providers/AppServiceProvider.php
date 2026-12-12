<?php

namespace App\Providers;

use App\Services\Net\DnsHostResolver;
use App\Services\Net\HostResolver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);
    }

    public function boot(): void
    {
        //
    }
}