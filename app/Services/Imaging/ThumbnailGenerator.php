<?php

namespace App\Services\Imaging;

use App\Models\Page;
use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use Throwable;

class ThumbnailGenerator
{
    public function __construct(
        private MemoryBudget $memory,
        private PageStorage $storage,
    ) {
    }

    /**
     * Mémoire estimée pour décoder une image avec GD.
     */
    public function estimateBytes(int $width, int $height): int
    {
        return (int) ceil($width * $height * 4 * (float) config('scanlation.thumbnail.memory_factor'));
    }

    /**
     * Peut-on décoder cette image sans risque pour la mémoire ?
     */
    public function canGenerate(int $width, int $height): bool
    {
        if (! function_exists('imagecreatetruecolor')) {
            return false;
        }

        $ceiling = (int) config('scanlation.thumbnail.max_memory_mb') * 1024 * 1024;
        $available = $this->memory->availableBytes();

        if ($available !== null) {
            $ceiling = min($ceiling, (int) floor($available * (float) config('scanlation.thumbnail.memory_fraction')));
        }

        return $this->estimateBytes($width, $height) <= $ceiling;
    }

    /**
     * Chemin (relatif au disque) du fichier à servir pour l'aperçu : la miniature si elle existe
     * ou peut être créée sans risque, sinon l'image d'origine.
     */
    public function pathFor(Page $page): string
    {
        $thumbnailPath = $this->storage->thumbnailPath($page->path);

        if ($this->storage->disk()->exists($thumbnailPath)) {
            return $thumbnailPath;
        }

        if (! $this->canGenerate($page->width, $page->height)) {
            return $page->path;
        }

        $staging = null;

        try {
            $staging = StagingArea::open();
            $temporary = $staging->filePath('thumbnail.jpg');

            if (! $this->generate($this->storage->disk()->path($page->path), $page->mime_type, $temporary)) {
                return $page->path;
            }

            $this->storage->moveIntoPlace($temporary, $thumbnailPath);

            return $thumbnailPath;
        } catch (Throwable $e) {
            report($e);

            return $page->path;
        } finally {
            $staging?->release();
        }
    }

    private function generate(string $source, string $mime, string $target): bool
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($source),
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            default => false,
        };

        if ($image === false) {
            return false;
        }

        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);

        // Jamais d'agrandissement : une petite image garde sa taille.
        $width = min($sourceWidth, (int) config('scanlation.thumbnail.width'));
        $height = max(1, (int) round($sourceHeight * $width / $sourceWidth));

        $thumbnail = imagecreatetruecolor($width, $height);

        if ($thumbnail === false) {
            return false;
        }

        // Fond blanc : le JPEG n'a pas de transparence.
        imagefill($thumbnail, 0, 0, imagecolorallocate($thumbnail, 255, 255, 255));

        if (! imagecopyresampled($thumbnail, $image, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight)) {
            return false;
        }

        return imagejpeg($thumbnail, $target, (int) config('scanlation.thumbnail.jpeg_quality'));
    }
}