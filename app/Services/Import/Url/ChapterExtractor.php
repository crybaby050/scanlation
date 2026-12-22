<?php

namespace App\Services\Import\Url;

interface ChapterExtractor
{
    /**
     * Identifiant de la stratégie utilisée par cet extracteur.
     */
    public function strategy(): string;

    /**
     * Analyse une page de chapitre et retourne les images trouvées.
     *
     * @param array<string, mixed> $profile
     */
    public function extract(
        string $chapterUrl,
        array $profile
    ): ChapterManifest;
}