<?php

namespace Tests\Concerns;

use App\Models\Chapter;
use App\Models\Page;
use App\Models\User;
use App\Models\Work;
use App\Services\Storage\PageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

trait BuildsLibrary
{
    protected function disk()
    {
        return Storage::disk(PageStorage::DISK);
    }

    protected function makeWork(?User $user = null, string $title = 'Mon manhwa'): Work
    {
        $user ??= User::factory()->create();

        return $user->works()->create([
            'title' => $title,
            'source_lang' => 'en',
            'target_lang' => 'fr',
        ]);
    }

    protected function makeChapter(?Work $work = null, int $number = 1): Chapter
    {
        $work ??= $this->makeWork();

        return $work->chapters()->create(['number' => $number]);
    }

    /**
     * Crée une page en base ET ses fichiers factices (image + miniature) sur le disque simulé.
     */
    protected function makePage(Chapter $chapter, int $position = 1): Page
    {
        $storage = app(PageStorage::class);
        $path = $storage->newPagePath($chapter, 'jpg');

        $this->disk()->put($path, 'contenu-image');
        $this->disk()->put($storage->thumbnailPath($path), 'contenu-miniature');

        return $chapter->pages()->create([
            'position' => $position,
            'original_name' => 'page-'.$position.'.jpg',
            'path' => $path,
            'mime_type' => 'image/jpeg',
            'size_bytes' => 13,
            'width' => 800,
            'height' => 1200,
            'sha256' => hash('sha256', $path),
        ]);
    }

    /**
     * Octets d'une vraie image unie. Même $shade = même contenu = même empreinte.
     *
     * @param  'png'|'jpg'|'webp'|'gif'  $format
     */
    protected function imageBytes(string $format = 'png', int $width = 20, int $height = 20, int $shade = 0): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, $shade % 256, ($shade * 7) % 256, ($shade * 13) % 256));

        ob_start();

        match ($format) {
            'png' => imagepng($image),
            'jpg' => imagejpeg($image),
            'webp' => imagewebp($image),
            'gif' => imagegif($image),
        };

        return (string) ob_get_clean();
    }

    protected function uploadedImage(string $name, string $format = 'png', int $shade = 0, int $width = 20, int $height = 20): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->imageBytes($format, $width, $height, $shade));
    }

    /**
     * Crée une page avec une VRAIE image sur le disque simulé.
     *
     * @param  'png'|'jpg'|'webp'  $format
     */
    protected function makeImagePage(Chapter $chapter, int $position = 1, string $format = 'png', int $shade = 0, int $width = 20, int $height = 20): Page
    {
        $bytes = $this->imageBytes($format, $width, $height, $shade);
        $path = app(PageStorage::class)->newPagePath($chapter, $format);

        $this->disk()->put($path, $bytes);

        return $chapter->pages()->create([
            'position' => $position,
            'original_name' => 'page-'.$position.'.'.$format,
            'path' => $path,
            'mime_type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$format],
            'size_bytes' => strlen($bytes),
            'width' => $width,
            'height' => $height,
            'sha256' => hash('sha256', $bytes),
        ]);
    }
}