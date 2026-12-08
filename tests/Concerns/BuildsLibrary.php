<?php

namespace Tests\Concerns;

use App\Models\Chapter;
use App\Models\Page;
use App\Models\User;
use App\Models\Work;
use App\Services\Storage\PageStorage;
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
     * Crée une page en base ET ses fichiers (image + miniature) sur le disque simulé.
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
}