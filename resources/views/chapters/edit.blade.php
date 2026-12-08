@extends('layouts.app')

@section('title', 'Modifier le chapitre')

@section('content')
<div class="card narrow">
    <h1>Chapitre {{ $chapter->number }} : {{ $work->title }}</h1>
    <form method="POST" action="{{ route('works.chapters.update', [$work, $chapter]) }}">
        @method('PUT')
        @include('chapters._form')
    </form>
</div>
@endsection