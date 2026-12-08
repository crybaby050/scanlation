<?php

namespace App\Enums;

enum ChapterStatus: string
{
    // Les statuts suivants (importé, OCR terminé, traduit, validé...)
    // seront ajoutés au fil des phases, sans migration.
    case Created = 'created';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Créé',
        };
    }
}