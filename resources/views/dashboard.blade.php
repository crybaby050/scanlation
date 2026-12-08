@extends('layouts.app')

@section('title', 'Tableau de bord')

@section('content')
<div class="page-head">
    <h1>Tableau de bord</h1>
    <a href="{{ route('works.create') }}" class="btn">Nouvelle œuvre</a>
</div>

<div class="stats">
    <div class="card stat">
        <span class="stat-value">{{ $works->count() }}</span>
        <span class="stat-label">Œuvres</span>
    </div>
    <div class="card stat">
        <span class="stat-value">{{ $chaptersCount }}</span>
        <span class="stat-label">Chapitres</span>
    </div>
</div>

<h2>Œuvres enregistrées</h2>
@forelse ($works as $work)
    <a href="{{ route('works.show', $work) }}" class="card row-link">
        <strong>{{ $work->title }}</strong>
        <span class="muted">
            {{ $work->languageLabel() }} · {{ $work->chapters_count }} chapitre(s)
        </span>
    </a>
@empty
    <p class="muted">Aucune œuvre pour le moment. Crée ta première œuvre pour commencer.</p>
@endforelse

<h2>Derniers chapitres</h2>
@forelse ($latestChapters as $chapter)
    <a href="{{ route('works.show', $chapter->work) }}" class="card row-link">
        <strong>{{ $chapter->work->title }} : chapitre {{ $chapter->number }}</strong>
        <span class="muted">{{ $chapter->status->label() }}</span>
    </a>
@empty
    <p class="muted">Aucun chapitre pour le moment.</p>
@endforelse
@endsection