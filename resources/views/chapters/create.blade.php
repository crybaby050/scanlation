@extends('layouts.app')

@section('title', 'Nouveau chapitre')

@section('content')
<div class="card narrow">
    <h1>Nouveau chapitre : {{ $work->title }}</h1>
    <form method="POST" action="{{ route('works.chapters.store', $work) }}">
        @include('chapters._form')
    </form>
</div>
@endsection