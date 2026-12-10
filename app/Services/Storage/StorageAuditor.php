<?php

namespace App\Services\Storage;

use App\Models\Page;
use Throwable;

/**
 * Compare le contenu du disque privé "chapters" avec la table "pages".
 */
class StorageAuditor
{
    public function __construct(private PageStorage $storage)
    {
    }

    /**
     * @return array{
     *     files_on_disk: int,
     *     pages_in_database: int,
     *     orphans: array<int, array{path: string, kind: string, age_hours: int}>,
     *     missing: array<int, array{page_id: int, chapter_id: int, position: int, path: string}>
     * }
     */
    public function audit(): array
    {
        $disk = $this->storage->disk();

        // Seule l'arborescence "users/" est auditée : le dossier temporaire "_staging" a son propre nettoyage.
        $files = $disk->allFiles('users');
        $onDisk = array_flip($files);

        $known = [];
        $missing = [];
        $pageCount = 0;

        foreach (Page::query()->select(['id', 'chapter_id', 'position', 'path'])->cursor() as $page) {
            $pageCount++;

            // Une page connaît son image et sa miniature (qui peut ne pas exister encore).
            $known[$page->path] = true;
            $known[$this->storage->thumbnailPath($page->path)] = true;

            if (! isset($onDisk[$page->path])) {
                $missing[] = [
                    'page_id' => $page->id,
                    'chapter_id' => $page->chapter_id,
                    'position' => $page->position,
                    'path' => $page->path,
                ];
            }
        }

        $orphans = [];

        foreach ($files as $file) {
            if (isset($known[$file])) {
                continue;
            }

            $orphans[] = [
                'path' => $file,
                'kind' => str_contains($file, '/thumbs/') ? 'miniature' : 'fichier',
                'age_hours' => $this->ageInHours($file),
            ];
        }

        return [
            'files_on_disk' => count($files),
            'pages_in_database' => $pageCount,
            'orphans' => $orphans,
            'missing' => $missing,
        ];
    }

    /**
     * Supprime les orphelins d'au moins $minAgeHours heures. Les autres sont conservés.
     *
     * @param  array<int, array{path: string, kind: string, age_hours: int}>  $orphans
     * @return array{deleted: array<int, string>, kept: array<int, string>}
     */
    public function deleteOrphans(array $orphans, int $minAgeHours): array
    {
        $deleted = [];
        $kept = [];

        foreach ($orphans as $orphan) {
            $path = $orphan['path'];

            // La liste vient du disque ("users/..."), mais on vérifie quand même : en cas de doute, on ne supprime pas.
            $safe = str_starts_with($path, 'users/') && ! str_contains($path, '..');

            if (! $safe || $orphan['age_hours'] < $minAgeHours) {
                $kept[] = $path;

                continue;
            }

            try {
                $this->storage->disk()->delete($path);
                $deleted[] = $path;
            } catch (Throwable $e) {
                report($e);
                $kept[] = $path;
            }
        }

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    private function ageInHours(string $file): int
    {
        return max(0, intdiv(time() - $this->storage->disk()->lastModified($file), 3600));
    }
}