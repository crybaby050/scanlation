<?php

namespace App\Services\Storage;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Dossier temporaire d'UN import. Il contient un fichier ".lock" sur lequel le processus
 * détient un verrou système (flock) pendant toute la durée de l'import. Le système
 * libère ce verrou si le processus meurt, même brutalement : c'est la preuve de vie
 * utilisée par StagingSweeper pour ne jamais supprimer un import encore actif.
 */
class StagingArea
{
    public const DIRECTORY = '_staging';

    public const LOCK_FILE = '.lock';

    private bool $released = false;

    /** @param resource|null $lock */
    private function __construct(private string $path, private $lock)
    {
    }

    public static function root(): string
    {
        return Storage::disk(PageStorage::DISK)->path(self::DIRECTORY);
    }

    public static function open(): self
    {
        $root = self::root();

        if (! is_dir($root) && ! @mkdir($root, 0775, true) && ! is_dir($root)) {
            throw new RuntimeException('Impossible de créer le dossier temporaire.');
        }

        $path = $root.DIRECTORY_SEPARATOR.bin2hex(random_bytes(16));

        if (! @mkdir($path, 0775)) {
            throw new RuntimeException('Impossible de créer le dossier temporaire de cet import.');
        }

        $lock = @fopen($path.DIRECTORY_SEPARATOR.self::LOCK_FILE, 'c+');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            (new Filesystem)->deleteDirectory($path);

            throw new RuntimeException('Impossible de verrouiller le dossier temporaire de cet import.');
        }

        fwrite($lock, json_encode(['created_at' => time(), 'pid' => getmypid()]));
        fflush($lock);

        $area = new self($path, $lock);

        // Couche 2 du nettoyage : s'exécute même après une erreur fatale PHP
        // (mémoire, temps maximum). release() est sans effet s'il a déjà été appelé.
        register_shutdown_function(static fn () => $area->release());

        return $area;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * Chemin d'un fichier à l'intérieur du dossier temporaire. Le nom doit être simple :
     * ni séparateur de dossier, ni nom caché (le fichier ".lock" est réservé).
     */
    public function filePath(string $name): string
    {
        if ($name === '' || $name !== basename($name) || str_starts_with($name, '.')) {
            throw new InvalidArgumentException('Nom de fichier temporaire invalide.');
        }

        return $this->path.DIRECTORY_SEPARATOR.$name;
    }

    /**
     * Supprime le dossier puis libère le verrou. Peut être appelé plusieurs fois.
     */
    public function release(): void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;

        (new Filesystem)->deleteDirectory($this->path);

        if (is_resource($this->lock)) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
        }

        $this->lock = null;
    }
}