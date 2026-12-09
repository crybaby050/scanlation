<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Page;
use App\Models\Work;
use App\Services\Imaging\ThumbnailGenerator;
use App\Services\Storage\PageStorage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PageImageController extends Controller
{
    public function image(Work $work, Chapter $chapter, Page $page, PageStorage $storage): StreamedResponse
    {
        Gate::authorize('manage', $work);

        abort_unless($storage->disk()->exists($page->path), 404);

        return $this->stream($storage, $page->path, $page->mime_type);
    }

    public function thumbnail(
        Work $work,
        Chapter $chapter,
        Page $page,
        PageStorage $storage,
        ThumbnailGenerator $thumbnails
    ): StreamedResponse {
        Gate::authorize('manage', $work);

        abort_unless($storage->disk()->exists($page->path), 404);

        $path = $thumbnails->pathFor($page);

        // Repli : si on sert l'original, on garde son type MIME.
        return $this->stream($storage, $path, $path === $page->path ? $page->mime_type : 'image/jpeg');
    }

    /**
     * Le type MIME vient de la base ou de notre propre fabrication (liste fermée), pas du fichier.
     */
    private function stream(PageStorage $storage, string $path, string $mime): StreamedResponse
    {
        return $storage->disk()->response($path, null, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}