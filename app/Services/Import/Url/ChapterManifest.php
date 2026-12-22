<?php

namespace App\Services\Import\Url;

use InvalidArgumentException;

final class ChapterManifest
{
    /**
     * @param list<ManifestImage> $images
     */
    public function __construct(
        public readonly string $siteKey,
        public readonly string $sourceUrl,
        public readonly ?string $title,
        public readonly array $images,
    ) {
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/', $siteKey)) {
            throw new InvalidArgumentException(
                'Identifiant de site invalide.'
            );
        }

        if (trim($sourceUrl) === '') {
            throw new InvalidArgumentException(
                'L’URL source ne peut pas être vide.'
            );
        }

        if (! array_is_list($images)) {
            throw new InvalidArgumentException(
                'Les images doivent être dans une liste ordonnée.'
            );
        }

        foreach ($images as $image) {
            if (! $image instanceof ManifestImage) {
                throw new InvalidArgumentException(
                    'Chaque élément doit être un ManifestImage.'
                );
            }
        }
    }

    public function imageCount(): int
    {
        return count($this->images);
    }
}