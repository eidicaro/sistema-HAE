@extends('layouts.app')
@section('title', 'Revisar relatório')
@section('page-title', 'Revise a versão atual do relatório')
@section('page-subtitle', $hae->titulo)

@section('content')
    <section class="panel panel__body">
        <h2>Conteúdo vigente</h2>
        <p>A tentativa anterior não foi gravada. Confira o que está registrado antes de voltar à edição.</p>
        <dl>
            @foreach(['titulo' => 'Título', 'sumario' => 'Sumário', 'resultados_texto' => 'Principais resultados'] as $campo => $rotulo)
                <dt>{{ $rotulo }}</dt><dd>{{ $hae->relatorio?->$campo ?? 'Sem conteúdo registrado' }}</dd>
            @endforeach
        </dl>
        @if(($anterior['hae_formulario'] ?? null) === (string) $hae->id)
            <details><summary>Consultar rascunho da tentativa anterior</summary>
                @foreach(['titulo', 'sumario', 'resultados_texto'] as $campo)
                    @if(is_string($anterior[$campo] ?? null))<p>{{ $anterior[$campo] }}</p>@endif
                @endforeach
            </details>
        @endif
        <a href="{{ route('relatorio.create', $hae) }}" class="button">Revisei o conteúdo. Abrir edição atual</a>
    </section>
@endsection
