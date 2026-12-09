<?php

namespace App\Services\Import\Sources;

use App\Exceptions\ImportException;
use App\Services\Import\ImageCandidate;
use App\Services\Import\PageSource;
use App\Services\Storage\StagingArea;
use ZipArchive;

/**
 * Source : archive ZIP. Les entrées ne sont JAMAIS extraites avec extractTo() : chacune est lue
 * comme un flux et copiée dans un fichier temporaire dont le nom est généré par nous.
 */
class ZipArchiveSource implements PageSource
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const JUNK_NAMES = ['.ds_store', 'thumbs.db', 'desktop.ini'];

    // Type de fichier Unix, stocké dans les 16 bits de poids fort des attributs externes.
    private const S_IFMT = 0170000;

    private const S_IFREG = 0100000;

    private const S_IFDIR = 0040000;

    private const CHUNK_SIZE = 65536;

    public function __construct(private string $archivePath)
    {
    }

    public function candidates(): iterable
    {
        $zip = new ZipArchive;
        $opened = false;
        $staging = null;

        try {
            $result = $zip->open($this->archivePath, ZipArchive::RDONLY);

            if ($result !== true) {
                throw new ImportException($this->openError($result));
            }

            $opened = true;

            // Tous les contrôles de sécurité ont lieu ici, avant la moindre extraction.
            [$images, $skipped] = $this->plan($zip);

            foreach ($skipped as $item) {
                yield ImageCandidate::failed($item['name'], $item['reason']);
            }

            $staging = StagingArea::open();
            $remaining = $this->maxTotalBytes();

            foreach ($images as $position => $entry) {
                $target = $staging->filePath('entry-'.$position.'.tmp');
                $remaining -= $this->extract($zip, $entry, $target, $remaining);

                yield ImageCandidate::file($target, $entry['name']);

                // L'importateur a copié le fichier dans son propre dossier : on libère la place.
                @unlink($target);
            }
        } finally {
            if ($opened) {
                $zip->close();
            }

            $staging?->release();
        }
    }

    /**
     * Examine toutes les entrées sans rien extraire.
     *
     * @return array{0: array<int, array{index: int, name: string, size: int, crc: int}>, 1: array<int, array{name: string, reason: string}>}
     *
     * @throws ImportException si l'archive est dangereuse ou inutilisable
     */
    private function plan(ZipArchive $zip): array
    {
        $count = $zip->numFiles;
        $maxEntries = (int) config('scanlation.import.zip.max_entries');

        if ($count > $maxEntries) {
            throw new ImportException("Archive refusée : trop de fichiers ({$count}, maximum {$maxEntries}).");
        }

        $maxImageBytes = (int) config('scanlation.import.max_image_kb') * 1024;
        $maxTotal = $this->maxTotalBytes();
        $maxRatio = (int) config('scanlation.import.zip.max_ratio');
        $ratioFloor = (int) config('scanlation.import.zip.ratio_floor_kb') * 1024;

        $declaredTotal = 0;
        $images = [];
        $skipped = [];

        for ($index = 0; $index < $count; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                throw new ImportException('Archive corrompue : une entrée est illisible.');
            }

            $name = (string) $stat['name'];
            $size = (int) $stat['size'];
            $compressed = (int) $stat['comp_size'];

            // Contrôles appliqués à TOUTES les entrées, y compris celles qu'on ignorera ensuite.
            $this->assertSafeName($name);
            $this->assertSafeType($zip, $index, $stat, $name);

            $declaredTotal += $size;

            if ($declaredTotal > $maxTotal) {
                throw new ImportException('Archive refusée : taille totale décompressée trop grande.');
            }

            if ($size > 0 && $size >= $ratioFloor && ($compressed === 0 || $size / $compressed > $maxRatio)) {
                throw new ImportException('Archive refusée : taux de compression suspect (risque de bombe de décompression).');
            }

            if (str_ends_with($name, '/') || $this->isJunk($name)) {
                continue;
            }

            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (! in_array($extension, self::IMAGE_EXTENSIONS, true)) {
                $skipped[] = ['name' => $name, 'reason' => 'Extension non prise en charge (seuls JPG, PNG et WebP sont acceptés).'];

                continue;
            }

            if ($size === 0) {
                $skipped[] = ['name' => $name, 'reason' => 'Fichier vide.'];

                continue;
            }

            if ($size > $maxImageBytes) {
                $skipped[] = [
                    'name' => $name,
                    'reason' => sprintf('Fichier trop volumineux (%s, maximum %s).', $this->format($size), $this->format($maxImageBytes)),
                ];

                continue;
            }

            $images[] = ['index' => $index, 'name' => $name, 'size' => $size, 'crc' => (int) $stat['crc']];
        }

        if ($images === [] && $skipped === []) {
            throw new ImportException('Aucune image trouvée dans l\'archive.');
        }

        // Tri naturel sur le chemin complet : page2 avant page10, dossier a/ avant dossier b/.
        usort($images, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        return [$images, $skipped];
    }

    /**
     * Refuse tout nom qui pourrait sortir d'un dossier. Même si le nom n'est jamais utilisé comme
     * chemin ici, une archive qui en contient est considérée comme hostile.
     */
    private function assertSafeName(string $name): void
    {
        $dangerous = $name === ''
            || strlen($name) > 1024
            || preg_match('/[\x00-\x1F\x7F]/', $name) === 1
            || str_starts_with($name, '/')
            || str_contains($name, '\\')
            || preg_match('/^[A-Za-z]:/', $name) === 1
            || in_array('..', explode('/', $name), true);

        if ($dangerous) {
            throw new ImportException('Archive refusée : chemin dangereux détecté ('.$this->display($name).').');
        }
    }

    /**
     * Refuse les entrées chiffrées, les liens symboliques et les fichiers spéciaux.
     *
     * @param  array<string, mixed>  $stat
     */
    private function assertSafeType(ZipArchive $zip, int $index, array $stat, string $name): void
    {
        if ((int) ($stat['encryption_method'] ?? 0) !== 0) {
            throw new ImportException('Archive refusée : archive chiffrée (mot de passe), non prise en charge.');
        }

        $opsys = 0;
        $attributes = 0;

        if ($zip->getExternalAttributesIndex($index, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
            $type = ($attributes >> 16) & self::S_IFMT;

            if (! in_array($type, [0, self::S_IFREG, self::S_IFDIR], true)) {
                throw new ImportException('Archive refusée : lien symbolique ou fichier spécial détecté ('.$this->display($name).').');
            }
        }
    }

    private function isJunk(string $name): bool
    {
        $basename = basename($name);

        return str_starts_with($name, '__MACOSX/')
            || str_contains($name, '/__MACOSX/')
            || in_array(strtolower($basename), self::JUNK_NAMES, true)
            || str_starts_with($basename, '._');
    }

    /**
     * Copie une entrée vers un fichier temporaire en comptant les octets RÉELLEMENT lus
     * (la taille annoncée par l'archive peut mentir) et en vérifiant le CRC.
     *
     * @param  array{index: int, name: string, size: int, crc: int}  $entry
     * @return int octets écrits
     */
    private function extract(ZipArchive $zip, array $entry, string $target, int $budget): int
    {
        $label = $this->display($entry['name']);
        $stream = $zip->getStreamIndex($entry['index']);

        if ($stream === false) {
            throw new ImportException("Archive corrompue : impossible de lire « {$label} ».");
        }

        $out = @fopen($target, 'wb');

        if ($out === false) {
            fclose($stream);

            throw new ImportException('Impossible d\'écrire les fichiers temporaires (disque plein ?).', 500);
        }

        $hash = hash_init('crc32b');
        $written = 0;

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, self::CHUNK_SIZE);

                if ($chunk === false) {
                    throw new ImportException("Archive corrompue : impossible de lire « {$label} ».");
                }

                if ($chunk === '') {
                    break;
                }

                $written += strlen($chunk);

                if ($written > $entry['size']) {
                    throw new ImportException("Archive refusée : la taille réelle de « {$label} » dépasse celle annoncée (archive suspecte).");
                }

                if ($written > $budget) {
                    throw new ImportException('Archive refusée : taille totale décompressée trop grande.');
                }

                hash_update($hash, $chunk);

                if (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new ImportException('Impossible d\'écrire les fichiers temporaires (disque plein ?).', 500);
                }
            }
        } finally {
            fclose($stream);
            fclose($out);
        }

        if ($written !== $entry['size']) {
            throw new ImportException("Archive corrompue : la taille de « {$label} » ne correspond pas à celle annoncée.");
        }

        if (hexdec(hash_final($hash)) !== $entry['crc']) {
            throw new ImportException("Archive corrompue : le contrôle d'intégrité de « {$label} » a échoué.");
        }

        return $written;
    }

    private function openError(int $code): string
    {
        return match ($code) {
            ZipArchive::ER_NOZIP => 'Ce fichier n\'est pas une archive ZIP valide.',
            ZipArchive::ER_INCONS, ZipArchive::ER_CRC => 'Archive corrompue ou incohérente.',
            ZipArchive::ER_MEMORY => 'Archive trop complexe pour être lue.',
            default => 'Impossible d\'ouvrir l\'archive (code '.$code.').',
        };
    }

    private function maxTotalBytes(): int
    {
        return (int) config('scanlation.import.zip.max_total_mb') * 1024 * 1024;
    }

    /**
     * Nom prêt à être affiché dans un message : sans caractères de contrôle, tronqué.
     */
    private function display(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/', '', mb_convert_encoding($name, 'UTF-8', 'UTF-8')) ?? '';

        return mb_substr($clean, 0, 80);
    }

    private function format(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', ' ').' Mo';
        }

        return number_format($bytes / 1024, 0, ',', ' ').' Ko';
    }
}