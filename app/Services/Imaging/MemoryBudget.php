<?php

namespace App\Services\Imaging;

class MemoryBudget
{
    /**
     * Limite mémoire de PHP en octets, ou null si elle est illimitée.
     */
    public function limitBytes(): ?int
    {
        return $this->parse((string) ini_get('memory_limit'));
    }

    /**
     * Mémoire encore disponible en octets, ou null si la limite est illimitée.
     */
    public function availableBytes(): ?int
    {
        $limit = $this->limitBytes();

        if ($limit === null) {
            return null;
        }

        return max(0, $limit - memory_get_usage(true));
    }

    /**
     * Convertit une valeur de php.ini ("128M", "1G", "512K", "-1"...) en octets.
     */
    public function parse(string $value): ?int
    {
        $value = trim($value);

        if (! preg_match('/^(-?\d+)\s*([KMG]?)B?$/i', $value, $matches)) {
            return null;
        }

        $number = (int) $matches[1];

        if ($number <= 0) {
            return null;
        }

        return $number * match (strtoupper($matches[2])) {
            'K' => 1024,
            'M' => 1024 ** 2,
            'G' => 1024 ** 3,
            default => 1,
        };
    }
}