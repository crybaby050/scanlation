<?php

namespace App\Services\Import\Sources;

use App\Services\Import\ImageCandidate;
use App\Services\Import\PageSource;
use Illuminate\Http\UploadedFile;

/**
 * Source : fichiers envoyés par le navigateur.
 */
class UploadedFilesSource implements PageSource
{
    /** @param array<int, mixed> $files */
    public function __construct(private array $files)
    {
    }

    public function candidates(): iterable
    {
        foreach ($this->files as $file) {
            if (! $file instanceof UploadedFile) {
                yield ImageCandidate::failed('fichier inconnu', 'Élément reçu invalide.');

                continue;
            }

            if (! $file->isValid()) {
                yield ImageCandidate::failed($file->getClientOriginalName(), $this->uploadError($file->getError()));

                continue;
            }

            yield ImageCandidate::file((string) $file->getRealPath(), $file->getClientOriginalName());
        }
    }

    private function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Fichier trop volumineux pour la configuration du serveur.',
            UPLOAD_ERR_PARTIAL => 'Envoi interrompu avant la fin.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Le serveur n\'a pas pu enregistrer le fichier.',
            default => 'Échec de l\'envoi du fichier.',
        };
    }
}