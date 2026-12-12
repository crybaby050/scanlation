<?php

namespace Tests\Support;

use App\Services\Net\HostResolver;

class FakeHostResolver implements HostResolver
{
    /** @var list<string> noms demandés, dans l'ordre */
    public array $calls = [];

    /**
     * @param  array<string, list<string>>  $map  réponse fixe par nom d'hôte
     * @param  array<string, list<list<string>>>  $sequences  réponses successives par nom d'hôte (une par appel)
     */
    public function __construct(private array $map = [], private array $sequences = [])
    {
    }

    public function resolve(string $host): array
    {
        $this->calls[] = $host;

        if (isset($this->sequences[$host]) && $this->sequences[$host] !== []) {
            return array_shift($this->sequences[$host]);
        }

        return $this->map[$host] ?? [];
    }
}