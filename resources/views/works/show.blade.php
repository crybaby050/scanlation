@extends('layouts.app')

@section('title', $work->title)

@section('content')
<div class="page-head">
    <div>
        <h1>{{ $work->title }}</h1>
        <p class="muted">{{ $work->languageLabel() }}</p>
    </div>
    <div class="actions">
        <a href="{{ route('works.edit', $work) }}" class="btn btn-secondary">Modifier</a>
        <form method="POST" action="{{ route('works.destroy', $work) }}"
              data-confirm="Supprimer cette œuvre, tous ses chapitres et toutes leurs images ?">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger">Supprimer</button>
        </form>
    </div>
</div>

@if ($work->description)
    <p>{{ $work->description }}</p>
@endif

<div class="page-head">
    <h2>Chapitres</h2>
    <a href="{{ route('works.chapters.create', $work) }}" class="btn">Nouveau chapitre</a>
</div>

@forelse ($chapters as $chapter)
    <div class="card row-link">
        <div>
            <strong>Chapitre {{ $chapter->number }}</strong>
            @if ($chapter->title) : {{ $chapter->title }} @endif
            <span class="muted"> · {{ $chapter->status->label() }}</span>
        </div>
        <div class="actions">
            <a href="{{ route('works.chapters.pages.index', [$work, $chapter]) }}" class="btn">Pages ({{ $chapter->pages_count }})</a>
            <a href="{{ route('works.chapters.edit', [$work, $chapter]) }}" class="btn btn-secondary">Modifier</a>
            <form method="POST" action="{{ route('works.chapters.destroy', [$work, $chapter]) }}"
                  data-confirm="Supprimer ce chapitre et toutes ses pages ?">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger">Supprimer</button>
            </form>
        </div>
    </div>
@empty
    <p class="muted">Aucun chapitre pour cette œuvre.</p>
@endforelse
@endsection