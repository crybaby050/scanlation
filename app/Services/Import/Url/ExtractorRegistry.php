<?php

namespace App\Services\Import\Url;

use DomainException;
use InvalidArgumentException;
use LogicException;

final class ExtractorRegistry
{
    /**
     * @var array<string, ChapterExtractor>
     */
    private array $extractors = [];

    public function register(ChapterExtractor $extractor): void
    {
        $strategy = $extractor->strategy();

        if (trim($strategy) === '') {
            throw new InvalidArgumentException(
                'La stratégie de l’extracteur ne peut pas être vide.'
            );
        }

        if (isset($this->extractors[$strategy])) {
            throw new LogicException(
                "Un extracteur utilise déjà la stratégie : {$strategy}"
            );
        }

        $this->extractors[$strategy] = $extractor;
    }

    /**
     * @param array<string, mixed> $profile
     */
    public function forProfile(array $profile): ChapterExtractor
    {
        $strategy = $profile['extraction']['strategy'] ?? null;

        if (! is_string($strategy) || trim($strategy) === '') {
            throw new InvalidArgumentException(
                'La stratégie du profil est absente ou invalide.'
            );
        }

        if (! isset($this->extractors[$strategy])) {
            throw new DomainException(
                "Aucun extracteur disponible pour la stratégie : {$strategy}"
            );
        }

        return $this->extractors[$strategy];
    }
}