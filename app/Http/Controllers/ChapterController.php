<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Work;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ChapterController extends Controller
{
    public function create(Work $work)
    {
        Gate::authorize('manage', $work);

        $next = ($work->chapters()->max('number') ?? 0) + 1;

        return view('chapters.create', ['work' => $work, 'nextNumber' => $next]);
    }

    public function store(Request $request, Work $work): RedirectResponse
    {
        Gate::authorize('manage', $work);

        $work->chapters()->create($this->validated($request, $work));

        return redirect()->route('works.show', $work)->with('status', 'Chapitre ajouté.');
    }

    public function edit(Work $work, Chapter $chapter)
    {
        Gate::authorize('manage', $work);
        abort_unless($chapter->work_id === $work->id, 404);

        return view('chapters.edit', ['work' => $work, 'chapter' => $chapter]);
    }

    public function update(Request $request, Work $work, Chapter $chapter): RedirectResponse
    {
        Gate::authorize('manage', $work);
        abort_unless($chapter->work_id === $work->id, 404);

        $chapter->update($this->validated($request, $work, $chapter));

        return redirect()->route('works.show', $work)->with('status', 'Chapitre mis à jour.');
    }

    public function destroy(Work $work, Chapter $chapter): RedirectResponse
    {
        Gate::authorize('manage', $work);
        abort_unless($chapter->work_id === $work->id, 404);

        $chapter->delete();

        return redirect()->route('works.show', $work)->with('status', 'Chapitre supprimé.');
    }

    private function validated(Request $request, Work $work, ?Chapter $chapter = null): array
    {
        return $request->validate([
            'number' => [
                'required', 'integer', 'min:1', 'max:99999',
                Rule::unique('chapters', 'number')
                    ->where('work_id', $work->id)
                    ->ignore($chapter?->id),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url', 'max:2048'],
        ]);
    }
}