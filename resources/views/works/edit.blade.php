@extends('layouts.app')

@section('title', 'Modifier l\'œuvre')

@section('content')
<div class="card narrow">
    <h1>Modifier l'œuvre</h1>
    <form method="POST" action="{{ route('works.update', $work) }}">
        @method('PUT')
        @include('works._form')
    </form>
</div>
@endsection