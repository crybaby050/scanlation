<?php

namespace App\Console\Commands;

use App\Services\Storage\StorageAuditor;
use Illuminate\Console\Command;

class StorageAudit extends Command
{
    protected $signature = "scanlation:storage-audit
                            {--delete-orphans : Supprime les fichiers orphelins assez anciens}
                            {--force : Ne demande pas de confirmation}
                            {--min-age-hours=24 : Age minimal des orphelins supprimes}
                            {--all : Affiche toutes les lignes (20 par defaut)}";

    protected $description = 'Compare les fichiers du disque privé avec les pages en base';

    public function handle(StorageAuditor $auditor): int
    {
        $result = $auditor->audit();
        $limit = $this->option('all') ? PHP_INT_MAX : 20;

        $this->line($result['files_on_disk'].' fichier(s) sur le disque, '.$result['pages_in_database'].' page(s) en base.');

        if ($result['missing'] === [] && $result['orphans'] === []) {
            $this->info('Aucune incohérence : chaque page a son fichier et chaque fichier a sa page.');

            return self::SUCCESS;
        }

        if ($result['missing'] !== []) {
            $count = count($result['missing']);

            $this->error($count.' page(s) sans fichier sur le disque :');
            $this->table(
                ['Page', 'Chapitre', 'Position', 'Chemin attendu'],
                array_map(
                    fn (array $m) => [$m['page_id'], $m['chapter_id'], $m['position'], $m['path']],
                    array_slice($result['missing'], 0, $limit)
                )
            );
            $this->showRemaining($count, $limit);
        }

        if ($result['orphans'] !== []) {
            $count = count($result['orphans']);

            $this->warn($count.' fichier(s) orphelin(s) (sans page en base) :');
            $this->table(
                ['Type', 'Âge (h)', 'Chemin'],
                array_map(
                    fn (array $o) => [$o['kind'], $o['age_hours'], $o['path']],
                    array_slice($result['orphans'], 0, $limit)
                )
            );
            $this->showRemaining($count, $limit);

            if ($this->option('delete-orphans')) {
                $this->deleteOrphans($auditor, $result['orphans']);
            }
        }

        // Le code de sortie reflète l'état APRÈS une éventuelle suppression.
        $after = $auditor->audit();

        return $after['missing'] === [] && $after['orphans'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<int, array{path: string, kind: string, age_hours: int}>  $orphans
     */
    private function deleteOrphans(StorageAuditor $auditor, array $orphans): void
    {
        $hours = max(0, (int) $this->option('min-age-hours'));
        $eligible = count(array_filter($orphans, fn (array $o) => $o['age_hours'] >= $hours));

        if ($eligible === 0) {
            $this->line("Aucun orphelin de plus de {$hours} h : rien n'est supprimé (un import récent peut être en cours).");

            return;
        }

        $question = "Supprimer {$eligible} fichier(s) orphelin(s) de plus de {$hours} h ?";

        if (! $this->option('force') && ! $this->confirm($question)) {
            $this->line('Aucune suppression.');

            return;
        }

        $outcome = $auditor->deleteOrphans($orphans, $hours);

        $this->info(count($outcome['deleted']).' fichier(s) supprimé(s).');

        if ($outcome['kept'] !== []) {
            $this->line(count($outcome['kept']).' conservé(s) (trop récents ou suppression impossible).');
        }
    }

    private function showRemaining(int $total, int $limit): void
    {
        if ($total > $limit) {
            $this->line('... et '.($total - $limit).' autre(s). Utilise --all pour tout afficher.');
        }
    }
}