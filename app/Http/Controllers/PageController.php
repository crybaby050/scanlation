<?php

namespace App\Http\Controllers;

use App\Exceptions\ImportException;
use App\Models\Chapter;
use App\Models\Page;
use App\Models\Work;
use App\Services\Import\ImageImporter;
use App\Services\Import\Sources\UploadedFilesSource;
use App\Services\Pages\PageOrganizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PageController extends Controller
{
    public function index(Work $work, Chapter $chapter): View
    {
        Gate::authorize('manage', $work);

        $pages = $chapter->pages()->get();

        return view('pages.index', [
            'work' => $work,
            'chapter' => $chapter,
            'pages' => $pages,
            'hashCounts' => $pages->countBy('sha256'),
            'canEdit' => $chapter->canEditPages(),
            'maxImageMb' => (int) round(config('scanlation.import.max_image_kb') / 1024),
        ]);
    }

    public function store(Request $request, Work $work, Chapter $chapter, ImageImporter $importer): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage', $work);

        $request->validate([
            'images' => ['required', 'array', 'max:'.config('scanlation.import.max_files_per_request')],
            'allow_duplicates' => ['nullable', 'boolean'],
        ], [
            'images.required' => 'Aucune image reçue. Le lot dépasse peut-être la taille maximale acceptée par le serveur.',
            'images.array' => 'Envoi invalide.',
            'images.max' => 'Trop de fichiers dans un même envoi (maximum :max).',
        ]);

        try {
            $report = $importer->import(
                $chapter,
                new UploadedFilesSource($request->file('images', [])),
                $request->boolean('allow_duplicates')
            );
        } catch (ImportException $e) {
            return $this->failure($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json($report->toArray());
        }

        return back()->with('import_report', $report->toArray());
    }

    public function destroy(Request $request, Work $work, Chapter $chapter, Page $page, PageOrganizer $organizer): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage', $work);

        try {
            $organizer->deletePage($chapter, $page);
        } catch (ImportException $e) {
            return $this->failure($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Page supprimée.']);
        }

        return back()->with('status', 'Page supprimée.');
    }

    public function reorder(Request $request, Work $work, Chapter $chapter, PageOrganizer $organizer): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage', $work);

        $data = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer'],
        ]);

        try {
            $organizer->reorder($chapter, $data['order']);
        } catch (ImportException $e) {
            return $this->failure($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Ordre enregistré.']);
        }

        return back()->with('status', 'Ordre enregistré.');
    }

    private function failure(Request $request, ImportException $e): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus());
        }

        return back()->withErrors(['pages' => $e->getMessage()]);
    }
}