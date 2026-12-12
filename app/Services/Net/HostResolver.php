<?php

namespace App\Services\Net;

interface HostResolver
{
    /**
     * Adresses IP (IPv4 et IPv6) d'un nom d'hôte. Liste vide si le nom ne se résout pas.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}