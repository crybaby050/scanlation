<?php

namespace App\Services\Pages;

use App\Exceptions\ImportException;
use App\Models\Chapter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PageTransaction
{
    /**
     * Exécute $callback dans une transaction, avec la ligne du chapitre verrouillée.
     * Le callback reçoit le chapitre fraîchement relu SOUS verrou.
     */
    public function run(Chapter $chapter, callable $callback): mixed
    {
        return DB::transaction(function () use ($chapter, $callback) {
            $milliseconds = (int) config('scanlation.import.lock_timeout_seconds') * 1000;
            DB::statement('SET LOCAL lock_timeout = '.$milliseconds);

            try {
                $locked = Chapter::query()->whereKey($chapter->getKey())->lockForUpdate()->first();
            } catch (QueryException $e) {
                // 55P03 : lock_not_available (délai dépassé)
                if (($e->errorInfo[0] ?? null) === '55P03') {
                    throw new ImportException('Une autre opération est en cours sur ce chapitre, réessaie dans un instant.', 409);
                }

                throw $e;
            }

            if ($locked === null) {
                throw new ImportException('Ce chapitre n\'existe plus.', 409);
            }

            // Vérifié SOUS verrou : le statut a pu changer depuis le début de la requête.
            if (! $locked->canEditPages()) {
                throw new ImportException('Les pages de ce chapitre ne peuvent plus être modifiées.', 409);
            }

            $result = $callback($locked);

            $locked->syncStatusWithPages();

            return $result;
        });
    }
}