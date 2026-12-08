@extends('layouts.app')

@section('title', 'Nouvelle œuvre')

@section('content')
<div class="card narrow">
    <h1>Nouvelle œuvre</h1>
    <form method="POST" action="{{ route('works.store') }}">
        @include('works._form')
    </form>
</div>
@endsection