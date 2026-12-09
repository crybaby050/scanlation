<?php

namespace App\Services\Pages;

use App\Exceptions\ImportException;
use App\Models\Chapter;
use App\Models\Page;

class PageOrganizer
{
    public function __construct(private PageTransaction $transaction)
    {
    }

    /**
     * Supprime une page puis ferme le trou de numérotation, en une seule requête de décalage
     * (autorisée par la contrainte d'unicité différée). Les fichiers sont supprimés par
     * l'événement du modèle Page, après validation de la transaction.
     */
    public function deletePage(Chapter $chapter, Page $page): void
    {
        $this->transaction->run($chapter, function (Chapter $locked) use ($page) {
            $current = Page::query()
                ->where('chapter_id', $locked->id)
                ->whereKey($page->id)
                ->first();

            if ($current === null) {
                throw new ImportException('Cette page n\'existe plus.', 409);
            }

            $position = $current->position;
            $current->delete();

            Page::query()
                ->where('chapter_id', $locked->id)
                ->where('position', '>', $position)
                ->decrement('position');
        });
    }

    /**
     * Applique un nouvel ordre. La liste reçue doit contenir EXACTEMENT les pages du chapitre
     * (ni plus, ni moins, sans doublon) : sinon la page affichée est périmée (modification
     * faite ailleurs) et on refuse plutôt que de deviner.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(Chapter $chapter, array $orderedIds): void
    {
        $this->transaction->run($chapter, function (Chapter $locked) use ($orderedIds) {
            $ids = array_map('intval', $orderedIds);
            $existing = Page::query()->where('chapter_id', $locked->id)->pluck('position', 'id');

            $consistent = count($ids) === count(array_unique($ids))
                && count($ids) === $existing->count()
                && array_diff($ids, $existing->keys()->all()) === [];

            if (! $consistent) {
                throw new ImportException('La liste des pages ne correspond plus au chapitre (modifié ailleurs ?). Recharge la page.', 409);
            }

            foreach ($ids as $index => $id) {
                $newPosition = $index + 1;

                if ((int) $existing[$id] !== $newPosition) {
                    Page::query()->whereKey($id)->update(['position' => $newPosition]);
                }
            }
        });
    }
}