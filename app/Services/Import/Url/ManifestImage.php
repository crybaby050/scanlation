<?php

namespace App\Services\Import\Url;

use InvalidArgumentException;

final class ManifestImage
{
    public readonly string $url;

    public readonly string $originalName;

    public function __construct(string $url, string $originalName)
    {
        if (trim($url) === '') {
            throw new InvalidArgumentException(
                'L’URL de l’image ne peut pas être vide.'
            );
        }

        $originalName = basename(
            str_replace('\\', '/', $originalName)
        );

        $originalName = preg_replace(
            '/[\x00-\x1F\x7F]/',
            '',
            $originalName
        ) ?? '';

        $originalName = mb_convert_encoding(
            $originalName,
            'UTF-8',
            'UTF-8'
        );

        $originalName = mb_substr($originalName, 0, 255);

        $this->url = $url;
        $this->originalName = $originalName !== ''
            ? $originalName
            : 'image';
    }
}