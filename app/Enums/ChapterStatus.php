<?php

namespace App\Enums;

enum ChapterStatus: string
{
    // Les statuts suivants (OCR terminé, traduit, validé...) seront ajoutés
    // au fil des phases, sans migration (la colonne est une chaîne).
    case Created = 'created';
    case Imported = 'imported';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Créé',
            self::Imported => 'Pages importées',
        };
    }
}