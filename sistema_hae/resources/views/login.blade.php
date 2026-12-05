@extends('layouts.public')

@php
    $nomePerfil = match($tipo) { 'direcao' => 'Direção', 'coordenador' => 'Coordenação', default => 'Professor' };
@endphp

@section('title', "Acesso da {$nomePerfil}")

@section('content')
    <section class="login-page">
        <div class="login-card">
            <a href="{{ route('home') }}" class="login-card__back"><span aria-hidden="true">←</span> Voltar para seleção de perfil</a>
            <span class="login-card__badge">Acesso · {{ $nomePerfil }}</span>
            <h1>Bem-vindo de volta</h1>
            <p>Informe suas credenciais institucionais para continuar.</p>

            <form method="POST" action="{{ route('login.authenticate', $tipo) }}">
                @csrf
                <div class="field">
                    <label for="email">E-mail</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required @if(!$errors->any()) autofocus @endif>
                </div>
                <div class="field">
                    <label for="password">Senha</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="button">Entrar no sistema</button>
            </form>
        </div>
    </section>
@endsection
