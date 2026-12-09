<?php

namespace App\Services\Imaging;

use App\Exceptions\ImportException;

class ImageInspector
{
    /** Type d'image PHP => [type MIME, extension] */
    private const TYPES = [
        IMAGETYPE_JPEG => ['image/jpeg', 'jpg'],
        IMAGETYPE_PNG => ['image/png', 'png'],
        IMAGETYPE_WEBP => ['image/webp', 'webp'],
    ];

    /**
     * @return array{mime: string, extension: string, width: int, height: int, size: int, sha256: string}
     *
     * @throws ImportException avec la raison du refus, en français
     */
    public function inspect(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ImportException('Fichier illisible.');
        }

        $size = (int) filesize($path);

        if ($size === 0) {
            throw new ImportException('Fichier vide.');
        }

        $maxBytes = (int) config('scanlation.import.max_image_kb') * 1024;

        if ($size > $maxBytes) {
            throw new ImportException(sprintf(
                'Fichier trop volumineux (%s, maximum %s).',
                $this->format($size),
                $this->format($maxBytes)
            ));
        }

        $info = @getimagesize($path);

        if ($info === false || ! isset(self::TYPES[$info[2]])) {
            throw new ImportException('Format non pris en charge : seuls les fichiers JPG, PNG et WebP sont acceptés.');
        }

        $width = (int) $info[0];
        $height = (int) $info[1];

        if ($width < 1 || $height < 1) {
            throw new ImportException('Dimensions invalides.');
        }

        $maxWidth = (int) config('scanlation.import.max_width');
        $maxHeight = (int) config('scanlation.import.max_height');

        if ($width > $maxWidth || $height > $maxHeight) {
            throw new ImportException(sprintf(
                'Dimensions trop grandes (%d x %d px, maximum %d x %d px).',
                $width, $height, $maxWidth, $maxHeight
            ));
        }

        [$mime, $extension] = self::TYPES[$info[2]];

        return [
            'mime' => $mime,
            'extension' => $extension,
            'width' => $width,
            'height' => $height,
            'size' => $size,
            'sha256' => hash_file('sha256', $path),
        ];
    }

    private function format(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', ' ').' Mo';
        }

        return number_format($bytes / 1024, 0, ',', ' ').' Ko';
    }
}