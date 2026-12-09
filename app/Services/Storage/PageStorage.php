<?php

namespace App\Services\Storage;

use App\Models\Chapter;
use App\Models\Work;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Seul endroit qui connaît l'organisation des fichiers sur le disque privé "chapters" :
 *
 *   users/{user_id}/works/{work_id}/chapters/{chapter_id}/pages/{uuid}.{ext}
 *   users/{user_id}/works/{work_id}/chapters/{chapter_id}/thumbs/{uuid}.jpg
 */
class PageStorage
{
    public const DISK = 'chapters';

    public const EXTENSIONS = ['jpg', 'png', 'webp'];

    public function disk(): FilesystemAdapter
    {
        return Storage::disk(self::DISK);
    }

    public function workDirectory(Work $work): string
    {
        return 'users/'.$work->user_id.'/works/'.$work->id;
    }

    public function chapterDirectory(Chapter $chapter): string
    {
        return $this->workDirectory($chapter->work).'/chapters/'.$chapter->id;
    }

    /**
     * Chemin d'un nouveau fichier de page. Le nom est un UUID : on n'utilise jamais
     * un nom fourni par l'utilisateur pour écrire sur le disque.
     */
    public function newPagePath(Chapter $chapter, string $extension): string
    {
        $extension = strtolower($extension);

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new InvalidArgumentException("Extension non autorisée : {$extension}");
        }

        return $this->chapterDirectory($chapter).'/pages/'.Str::uuid().'.'.$extension;
    }

    /**
     * Le chemin de la miniature se déduit de celui de la page (aucune colonne en base).
     */
    public function thumbnailPath(string $pagePath): string
    {
        $chapterDirectory = dirname(dirname($pagePath));
        $name = pathinfo($pagePath, PATHINFO_FILENAME);

        return $chapterDirectory.'/thumbs/'.$name.'.jpg';
    }

    /**
     * Déplace un fichier temporaire (chemin absolu) vers son emplacement définitif
     * (chemin relatif au disque). Renommage atomique ; repli copie + suppression si
     * le renommage est impossible. Lève une exception en cas d'échec.
     */
    public function moveIntoPlace(string $absoluteSource, string $relativeTarget): void
    {
        $this->assertSafePath($relativeTarget);

        $target = $this->disk()->path($relativeTarget);
        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Impossible de créer le dossier de destination.');
        }

        if (@rename($absoluteSource, $target)) {
            return;
        }

        if (! @copy($absoluteSource, $target)) {
            @unlink($target);

            throw new RuntimeException('Impossible de déplacer le fichier vers son emplacement définitif.');
        }

        @unlink($absoluteSource);
    }

    public function deleteDirectory(string $directory): void
    {
        $this->assertSafePath($directory);

        $this->quietly(fn () => $this->disk()->deleteDirectory($directory));
    }

    public function deletePageFiles(string $pagePath): void
    {
        $this->assertSafePath($pagePath);

        $this->quietly(fn () => $this->disk()->delete([$pagePath, $this->thumbnailPath($pagePath)]));
    }

    /**
     * Programme la suppression après validation de la transaction en cours. Si la
     * transaction est annulée, rien n'est supprimé. Hors transaction, c'est immédiat.
     */
    public function deleteDirectoryAfterCommit(string $directory): void
    {
        $this->assertSafePath($directory);

        DB::afterCommit(fn () => $this->deleteDirectory($directory));
    }

    public function deletePageFilesAfterCommit(string $pagePath): void
    {
        $this->assertSafePath($pagePath);

        DB::afterCommit(fn () => $this->deletePageFiles($pagePath));
    }

    /**
     * Garde-fou : on ne touche jamais en dehors de l'arborescence "users/".
     */
    private function assertSafePath(string $path): void
    {
        if (! str_starts_with($path, 'users/') || str_contains($path, '..')) {
            throw new InvalidArgumentException("Chemin de stockage non autorisé : {$path}");
        }
    }

    /**
     * Une suppression de fichier qui échoue après la validation ne doit pas faire planter
     * la requête (les données sont déjà supprimées) : on journalise.
     */
    private function quietly(callable $operation): void
    {
        try {
            $operation();
        } catch (Throwable $e) {
            report($e);
        }
    }
}