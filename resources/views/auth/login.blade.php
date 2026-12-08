@extends('layouts.app')

@section('title', 'Connexion')

@section('content')
<div class="card narrow">
    <h1>Connexion</h1>

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <label for="email">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email') <p class="error">{{ $message }}</p> @enderror

        <label for="password">Mot de passe</label>
        <input id="password" type="password" name="password" required>

        <label class="inline">
            <input type="checkbox" name="remember" value="1"> Rester connecté
        </label>

        <button type="submit" class="btn">Se connecter</button>
    </form>
</div>
@endsection