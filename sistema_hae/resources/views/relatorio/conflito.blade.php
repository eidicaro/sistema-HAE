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
        @foreach($hae->relatorio?->resultados ?? [] as $indicador)
            <p>{{ $indicador->campo }} · Previsto: {{ $indicador->previsto ?? '—' }} · Realizado: {{ $indicador->realizado ?? '—' }}</p>
        @endforeach
        @foreach($hae->relatorio?->arquivos ?? [] as $arquivo)
            <p><a href="{{ route('arquivo.download', $arquivo) }}">{{ $arquivo->nome_original ?? ucfirst($arquivo->tipo).' #'.$arquivo->id }}</a></p>
        @endforeach
        @if(($anterior['hae_formulario'] ?? null) === (string) $hae->id)
            <details><summary>Consultar rascunho da tentativa anterior</summary>
                @foreach(['titulo' => 'Título', 'sumario' => 'Sumário', 'resultados_texto' => 'Principais resultados'] as $campo => $rotulo)
                    @if(is_string($anterior[$campo] ?? null))<p><strong>{{ $rotulo }}</strong> {{ $anterior[$campo] }}</p>@endif
                @endforeach
                @foreach($hae->relatorio?->resultados ?? [] as $indicador)
                    @foreach(['previsto' => 'Previsto', 'realizado' => 'Realizado'] as $campo => $rotulo)
                        @php($valor = data_get($anterior, 'indicadores.'.$indicador->id.'.'.$campo))
                        @if(is_scalar($valor))<p>{{ $indicador->campo }} · {{ $rotulo }}: {{ $valor }}</p>@endif
                    @endforeach
                @endforeach
            </details>
        @endif
        <a href="{{ route('relatorio.create', $hae) }}" class="button">Revisei o conteúdo. Abrir edição atual</a>
    </section>
@endsection
