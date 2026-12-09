<?php

namespace App\Http\Controllers;

use App\Models\Work;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WorkController extends Controller
{
    public function create()
    {
        return view('works.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $work = $request->user()->works()->create($this->validated($request));

        return redirect()->route('works.show', $work)->with('status', 'Œuvre créée.');
    }

    public function show(Work $work)
    {
        Gate::authorize('manage', $work);

        return view('works.show', [
            'work' => $work,
            'chapters' => $work->chapters()->withCount('pages')->get(),
        ]);
    }

    public function edit(Work $work)
    {
        Gate::authorize('manage', $work);

        return view('works.edit', ['work' => $work]);
    }

    public function update(Request $request, Work $work): RedirectResponse
    {
        Gate::authorize('manage', $work);

        $work->update($this->validated($request));

        return redirect()->route('works.show', $work)->with('status', 'Œuvre mise à jour.');
    }

    public function destroy(Work $work): RedirectResponse
    {
        Gate::authorize('manage', $work);

        $work->delete();

        return redirect()->route('dashboard')->with('status', 'Œuvre supprimée.');
    }

    private function validated(Request $request): array
    {
        $pairs = config('scanlation.language_pairs');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'source_lang' => ['required', Rule::in(array_keys($pairs))],
            'target_lang' => ['required', 'string'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        // La langue cible doit être autorisée pour la langue source choisie.
        if (! in_array($data['target_lang'], $pairs[$data['source_lang']] ?? [], true)) {
            abort(422, 'Combinaison de langues non prise en charge.');
        }

        return $data;
    }
}