<?php

namespace App\Services\Import;

use App\Exceptions\ImportException;
use App\Models\Chapter;
use App\Models\Page;
use App\Services\Imaging\ImageInspector;
use App\Services\Pages\PageTransaction;
use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use App\Services\Storage\StagingSweeper;
use Throwable;

class ImageImporter
{
    public function __construct(
        private ImageInspector $inspector,
        private PageStorage $storage,
        private PageTransaction $transaction,
        private StagingSweeper $sweeper,
    ) {
    }

    public function import(Chapter $chapter, PageSource $source, bool $allowDuplicates = false): ImportReport
    {
        // Vérification rapide pour éviter un travail inutile ; la vérification qui fait foi
        // est refaite sous verrou dans PageTransaction.
        if (! $chapter->canEditPages()) {
            throw new ImportException('Les pages de ce chapitre ne peuvent plus être modifiées.', 409);
        }

        $this->sweepQuietly();

        $report = new ImportReport;
        $staging = StagingArea::open();
        $moved = [];

        try {
            $prepared = $this->prepare($source, $staging, $report);

            if ($prepared !== []) {
                $this->commit($chapter, $prepared, $allowDuplicates, $report, $moved);
            }

            return $report;
        } catch (Throwable $e) {
            // Compensation : fichiers déjà placés mais transaction annulée.
            foreach ($moved as $path) {
                $this->storage->deletePageFiles($path);
            }

            throw $e;
        } finally {
            $staging->release();
        }
    }

    /**
     * Phase A : inspection et copie temporaire. Un fichier invalide est ignoré avec sa raison ;
     * un problème technique (disque plein...) interrompt tout l'import.
     *
     * @return array<int, array<string, mixed>>
     */
    private function prepare(PageSource $source, StagingArea $staging, ImportReport $report): array
    {
        $prepared = [];

        foreach ($source->candidates() as $candidate) {
            if ($candidate->error !== null) {
                $report->addSkipped($candidate->originalName, $candidate->error);

                continue;
            }

            try {
                $info = $this->inspector->inspect((string) $candidate->path);
            } catch (ImportException $e) {
                $report->addSkipped($candidate->originalName, $e->getMessage());

                continue;
            }

            $stagedPath = $staging->filePath(bin2hex(random_bytes(8)).'.'.$info['extension']);

            if (! @copy((string) $candidate->path, $stagedPath)) {
                throw new ImportException('Impossible d\'écrire les fichiers temporaires (disque plein ?).', 500);
            }

            $prepared[] = ['name' => $candidate->originalName, 'staged' => $stagedPath] + $info;
        }

        return $prepared;
    }

    /**
     * Phase B : sous verrou. Les doublons et la limite de pages sont décidés ici, car ils
     * dépendent de l'état du chapitre au moment précis où l'on détient le verrou.
     *
     * @param  array<int, array<string, mixed>>  $prepared
     * @param  array<int, string>  $moved  chemins définitifs déjà créés (pour la compensation)
     */
    private function commit(Chapter $chapter, array $prepared, bool $allowDuplicates, ImportReport $report, array &$moved): void
    {
        $this->transaction->run($chapter, function (Chapter $locked) use ($prepared, $allowDuplicates, $report, &$moved) {
            $seen = Page::query()->where('chapter_id', $locked->id)->pluck('position', 'sha256')->all();
            $position = (int) Page::query()->where('chapter_id', $locked->id)->max('position');
            $count = Page::query()->where('chapter_id', $locked->id)->count();
            $limit = (int) config('scanlation.import.max_pages_per_chapter');

            foreach ($prepared as $item) {
                if (! $allowDuplicates && isset($seen[$item['sha256']])) {
                    $report->addSkipped($item['name'], 'Doublon : identique à la page '.$seen[$item['sha256']].'.');

                    continue;
                }

                if ($count >= $limit) {
                    $report->addSkipped($item['name'], "Limite de {$limit} pages par chapitre atteinte.");

                    continue;
                }

                $position++;
                $count++;

                $path = $this->storage->newPagePath($locked, $item['extension']);
                $this->storage->moveIntoPlace($item['staged'], $path);
                $moved[] = $path;

                $locked->pages()->create([
                    'position' => $position,
                    'original_name' => $item['name'],
                    'path' => $path,
                    'mime_type' => $item['mime'],
                    'size_bytes' => $item['size'],
                    'width' => $item['width'],
                    'height' => $item['height'],
                    'sha256' => $item['sha256'],
                ]);

                $seen[$item['sha256']] = $position;
                $report->addImported($item['name'], $position);
            }
        });
    }

    /**
     * Balayage opportuniste des dossiers temporaires abandonnés. Ne doit jamais faire échouer un import.
     */
    private function sweepQuietly(): void
    {
        try {
            $this->sweeper->sweep();
        } catch (Throwable $e) {
            report($e);
        }
    }
}