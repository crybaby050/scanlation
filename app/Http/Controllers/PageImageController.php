<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Page;
use App\Models\Work;
use App\Services\Storage\PageStorage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PageImageController extends Controller
{
    public function image(Work $work, Chapter $chapter, Page $page, PageStorage $storage): StreamedResponse
    {
        Gate::authorize('manage', $work);

        abort_unless($storage->disk()->exists($page->path), 404);

        return $storage->disk()->response($page->path, null, [
            'Content-Type' => $page->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}