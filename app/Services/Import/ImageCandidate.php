<?php

namespace App\Services\Import;

/**
 * Une image proposée à l'import : un fichier temporaire et un nom d'origine.
 * Une source peut aussi signaler un candidat déjà en échec (envoi interrompu...).
 */
final class ImageCandidate
{
    private function __construct(
        public readonly string $originalName,
        public readonly ?string $path,
        public readonly ?string $error,
    ) {
    }

    public static function file(string $path, string $originalName): self
    {
        return new self(self::cleanName($originalName), $path, null);
    }

    public static function failed(string $originalName, string $reason): self
    {
        return new self(self::cleanName($originalName), null, $reason);
    }

    /**
     * Le nom d'origine ne sert qu'à l'affichage : on garde le nom de fichier seul,
     * sans caractères de contrôle, en UTF-8 valide, limité à 255 caractères.
     */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';
        $name = mb_convert_encoding($name, 'UTF-8', 'UTF-8');
        $name = mb_substr($name, 0, 255);

        return $name === '' ? 'image' : $name;
    }
}