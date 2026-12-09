<?php

namespace App\Console\Commands;

use App\Services\Storage\StagingSweeper;
use Illuminate\Console\Command;

class PurgeStaging extends Command
{
    protected $signature = "scanlation:purge-staging
                            {--dry-run : Affiche l'etat des dossiers sans rien supprimer}
                            {--now : Supprime aussi les dossiers abandonnes avant leur expiration (jamais les actifs)}";

    protected $description = 'Supprime les dossiers temporaires d\'import abandonnés ou expirés';

    public function handle(StagingSweeper $sweeper): int
    {
        $entries = $sweeper->sweep((bool) $this->option('dry-run'), (bool) $this->option('now'));

        if ($entries === null) {
            $this->warn('Un autre nettoyage est déjà en cours.');

            return self::SUCCESS;
        }

        if ($entries === []) {
            $this->info('Aucun dossier temporaire.');

            return self::SUCCESS;
        }

        $this->table(
            ['Dossier', 'Âge (min)', 'État', 'Supprimé'],
            array_map(fn (array $e) => [
                $e['name'],
                $e['age_minutes'],
                $e['state']->value,
                $e['deleted'] ? 'oui' : 'non',
            ], $entries)
        );

        return self::SUCCESS;
    }
}