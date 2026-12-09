@extends('layouts.app')

@section('title', 'Pages : '.$work->title.', chapitre '.$chapter->number)

@section('content')
<div class="page-head">
    <div>
        <h1>{{ $work->title }} : chapitre {{ $chapter->number }}</h1>
        <p class="muted">
            {{ $chapter->status->label() }} · <span id="pages-count">{{ $pages->count() }}</span> page(s)
            · <a href="{{ route('works.show', $work) }}">Retour à l'œuvre</a>
        </p>
    </div>
    @if ($pages->isNotEmpty())
        <button type="button" id="toggle-reading" class="btn btn-secondary">Mode lecture</button>
    @endif
</div>

@if ($errors->any())
    <div class="alert alert-error">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

@php($report = session('import_report'))
@if ($report)
    <div class="card" id="server-report">
        <p>
            <strong>{{ $report['imported_count'] }}</strong> image(s) importée(s),
            <strong>{{ $report['skipped_count'] }}</strong> ignorée(s).
        </p>
        @if ($report['skipped_count'] > 0)
            <ul class="report-list">
                @foreach ($report['skipped'] as $item)
                    <li><strong>{{ $item['name'] }}</strong> : {{ $item['reason'] }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif

@if ($canEdit)
    <section class="card" id="import-panel">
        <h2>Importer des images</h2>

        <form id="import-form" method="POST" enctype="multipart/form-data"
              action="{{ route('works.chapters.pages.store', [$work, $chapter]) }}"
              data-url="{{ route('works.chapters.pages.store', [$work, $chapter]) }}">
            @csrf

            <div id="drop-zone" class="drop-zone">
                <p>Glisse des images ici, ou</p>
                <label for="import-files" class="btn btn-secondary">Choisir des fichiers</label>
                <input type="file" id="import-files" class="visually-hidden" name="images[]"
                       accept="image/jpeg,image/png,image/webp" multiple>
                <p class="muted">JPG, PNG ou WebP, {{ $maxImageMb }} Mo maximum par image.</p>
                <p id="selection-summary" class="muted" aria-live="polite"></p>
                <button type="button" id="clear-selection" class="link-button" hidden>Vider la sélection</button>
            </div>

            <label class="inline">
                <input type="checkbox" name="allow_duplicates" value="1"> Autoriser les doublons
            </label>

            <button type="submit" class="btn" id="import-submit">Importer</button>
        </form>

        <div class="progress" id="import-progress" hidden>
            <div class="progress-bar" id="import-bar"></div>
        </div>
        <p id="import-status" class="muted" aria-live="polite"></p>

        <div class="zip-panel">
            <h3>Importer une archive ZIP</h3>

            <form id="zip-form" method="POST" enctype="multipart/form-data"
                  action="{{ route('works.chapters.pages.zip', [$work, $chapter]) }}"
                  data-url="{{ route('works.chapters.pages.zip', [$work, $chapter]) }}">
                @csrf

                <input type="file" id="zip-file" name="archive" accept=".zip,application/zip">
                <p class="muted">
                    Un seul fichier ZIP, {{ config('scanlation.import.zip.max_archive_mb') }} Mo maximum.
                    Les images sont triées par nom (ordre naturel : page2 avant page10).
                </p>

                <label class="inline">
                    <input type="checkbox" name="allow_duplicates" value="1"> Autoriser les doublons
                </label>

                <button type="submit" class="btn" id="zip-submit">Importer l'archive</button>
            </form>

            <div class="progress" id="zip-progress" hidden>
                <div class="progress-bar" id="zip-bar"></div>
            </div>
            <p id="zip-status" class="muted" aria-live="polite"></p>
        </div>

        <div id="import-results"></div>
    </section>
@else
    <p class="alert">Les pages de ce chapitre ne peuvent plus être modifiées.</p>
@endif

@if ($pages->isEmpty())
    <p class="muted">Aucune page pour le moment.</p>
@else
    @if ($canEdit)
        <div class="card reorder-bar" id="reorder-bar" hidden>
            <span>L'ordre a été modifié, mais pas encore enregistré.</span>
            <button type="button" class="btn" id="save-order">Enregistrer l'ordre</button>
            <button type="button" class="btn btn-secondary" id="cancel-order">Annuler</button>
        </div>
        <p id="order-status" class="muted" aria-live="polite"></p>
    @endif

    <ul id="pages-grid" class="pages-grid"
        data-editable="{{ $canEdit ? '1' : '0' }}"
        data-reorder-url="{{ route('works.chapters.pages.reorder', [$work, $chapter]) }}">
        @foreach ($pages as $page)
            @php($thumbnailUrl = route('works.chapters.pages.thumbnail', [$work, $chapter, $page]))
            @php($imageUrl = route('works.chapters.pages.image', [$work, $chapter, $page]))
            <li class="page-card" data-id="{{ $page->id }}" @if ($canEdit) draggable="true" @endif>
                <a class="page-thumb" href="{{ $imageUrl }}" target="_blank" rel="noopener" draggable="false">
                    <img src="{{ $thumbnailUrl }}" data-thumb="{{ $thumbnailUrl }}" data-full="{{ $imageUrl }}"
                         alt="Page {{ $page->position }}" width="{{ $page->width }}" height="{{ $page->height }}"
                         loading="lazy" draggable="false">
                </a>

                <div class="page-meta">
                    <strong class="page-number">Page {{ $page->position }}</strong>
                    <span class="muted page-name" title="{{ $page->original_name }}">{{ $page->original_name }}</span>
                    <span class="muted">{{ $page->width }} x {{ $page->height }} px · {{ $page->humanSize() }}</span>
                    @if (($hashCounts[$page->sha256] ?? 0) > 1)
                        <span class="badge">Doublon possible</span>
                    @endif
                </div>

                @if ($canEdit)
                    <div class="page-actions">
                        <button type="button" class="btn btn-secondary" data-move="up">Monter</button>
                        <button type="button" class="btn btn-secondary" data-move="down">Descendre</button>
                        <form method="POST" action="{{ route('works.chapters.pages.destroy', [$work, $chapter, $page]) }}"
                              data-confirm="Supprimer cette page ?">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-danger">Supprimer</button>
                        </form>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@endif
@endsection

@push('scripts')
    @if ($canEdit)
        <script src="{{ asset('js/pages-upload.js') }}" defer></script>
        <script src="{{ asset('js/pages-zip.js') }}" defer></script>
        <script src="{{ asset('js/pages-reorder.js') }}" defer></script>
    @endif
    <script src="{{ asset('js/pages-view.js') }}" defer></script>
@endpush