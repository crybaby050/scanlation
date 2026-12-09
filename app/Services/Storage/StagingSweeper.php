<?php

namespace App\Services\Storage;

use Illuminate\Filesystem\Filesystem;

/**
 * Nettoie les dossiers temporaires qui n'ont plus de propriétaire, sans jamais toucher
 * à un import actif. Règle de prudence : en cas de doute, on ne supprime pas.
 */
class StagingSweeper
{
    public const SWEEP_LOCK = '.sweep.lock';

    /**
     * @return array<int, array{name: string, age_minutes: int, state: StagingState, deleted: bool}>|null
     *         null si un autre balayage est déjà en cours.
     */
    public function sweep(bool $dryRun = false, bool $abandonedNow = false): ?array
    {
        $root = StagingArea::root();

        if (! is_dir($root)) {
            return [];
        }

        // Un seul balayage à la fois.
        $sweepLock = @fopen($root.DIRECTORY_SEPARATOR.self::SWEEP_LOCK, 'c');

        if ($sweepLock === false) {
            return null;
        }

        if (! flock($sweepLock, LOCK_EX | LOCK_NB)) {
            fclose($sweepLock);

            return null;
        }

        try {
            $entries = [];
            $names = scandir($root) ?: [];
            sort($names);

            foreach ($names as $name) {
                // Seuls les dossiers créés par StagingArea sont examinés.
                if (! preg_match('/^[0-9a-f]{32}$/', $name)) {
                    continue;
                }

                $path = $root.DIRECTORY_SEPARATOR.$name;

                if (is_link($path) || ! is_dir($path)) {
                    continue;
                }

                $entries[] = $this->examine($path, $name, $dryRun, $abandonedNow);
            }

            return $entries;
        } finally {
            flock($sweepLock, LOCK_UN);
            fclose($sweepLock);
        }
    }

    private function examine(string $path, string $name, bool $dryRun, bool $abandonedNow): array
    {
        $lockPath = $path.DIRECTORY_SEPARATOR.StagingArea::LOCK_FILE;
        $ageSeconds = max(0, time() - $this->createdAt($path, $lockPath));

        $entry = [
            'name' => $name,
            'age_minutes' => intdiv($ageSeconds, 60),
            'state' => StagingState::Creating,
            'deleted' => false,
        ];

        // 1. Trop récent : la création est peut-être en cours.
        if ($ageSeconds < (int) config('scanlation.import.staging_grace_minutes') * 60) {
            return $entry;
        }

        // 2. Preuve de vie : si le verrou est détenu (ou illisible), l'import est actif.
        $handle = null;

        if (is_file($lockPath)) {
            $handle = @fopen($lockPath, 'r+');

            if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
                if (is_resource($handle)) {
                    fclose($handle);
                }

                $entry['state'] = StagingState::Active;

                return $entry;
            }
        }

        // 3. Personne ne détient le verrou : abandonné, ou expiré si assez ancien.
        $expired = $ageSeconds >= (int) config('scanlation.import.staging_ttl_minutes') * 60;
        $entry['state'] = $expired ? StagingState::Expired : StagingState::Abandoned;

        // Le verrou est conservé pendant la suppression.
        if (! $dryRun && ($expired || $abandonedNow)) {
            (new Filesystem)->deleteDirectory($path);
            $entry['deleted'] = true;
        }

        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return $entry;
    }

    /**
     * Date de création : lue dans le fichier ".lock", sinon date de modification du fichier,
     * sinon du dossier, sinon "maintenant" (cas le plus prudent : dossier jugé récent).
     */
    private function createdAt(string $path, string $lockPath): int
    {
        if (is_file($lockPath)) {
            $meta = json_decode((string) @file_get_contents($lockPath), true);

            if (is_array($meta) && isset($meta['created_at']) && is_int($meta['created_at'])) {
                return $meta['created_at'];
            }
        }

        $mtime = @filemtime(is_file($lockPath) ? $lockPath : $path);

        return $mtime !== false ? $mtime : time();
    }
}