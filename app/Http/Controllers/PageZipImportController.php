<?php

namespace App\Http\Controllers;

use App\Exceptions\ImportException;
use App\Models\Chapter;
use App\Models\Work;
use App\Services\Import\ImageImporter;
use App\Services\Import\Sources\ZipArchiveSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PageZipImportController extends Controller
{
    public function __invoke(Request $request, Work $work, Chapter $chapter, ImageImporter $importer): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage', $work);

        $maxKb = (int) config('scanlation.import.zip.max_archive_mb') * 1024;

        $request->validate([
            'archive' => ['required', 'file', 'mimes:zip', 'max:'.$maxKb],
            'allow_duplicates' => ['nullable', 'boolean'],
        ], [
            'archive.required' => 'Aucune archive reçue. Elle dépasse peut-être la taille maximale acceptée par le serveur.',
            'archive.uploaded' => 'Le serveur n\'a pas pu recevoir l\'archive (taille supérieure aux limites PHP ?).',
            'archive.mimes' => 'Le fichier doit être une archive ZIP.',
            'archive.max' => 'L\'archive dépasse la taille maximale autorisée ('.config('scanlation.import.zip.max_archive_mb').' Mo).',
        ]);

        try {
            $report = $importer->import(
                $chapter,
                new ZipArchiveSource((string) $request->file('archive')->getRealPath()),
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

    private function failure(Request $request, ImportException $e): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $e->getMessage()], $e->httpStatus());
        }

        return back()->withErrors(['pages' => $e->getMessage()]);
    }
}