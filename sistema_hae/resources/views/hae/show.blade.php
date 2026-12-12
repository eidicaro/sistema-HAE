@extends('layouts.app')

@php
    $user = auth()->user();
    $autorDaHae = $user->role === 'professor' && $hae->user_id === $user->id;
    $statusLabel = $hae->rotuloEtapa();
    $usuarioEhRelator = $hae->relatores->contains($user->id);
    $usuarioEhCoordenador = $user->role === 'coordenador';
    $podeDarParecer = $usuarioEhRelator || $usuarioEhCoordenador;
    $jaDeuParecer = $hae->pareceres->where('user_id', $user->id)->isNotEmpty();
@endphp

@section('title', $hae->titulo)
@section('eyebrow', 'Detalhes da atividade')
@section('page-title', 'Consulta da HAE')
@section('page-subtitle', 'Revise a proposta, os pareceres e o histórico de decisões.')

@section('header-actions')
    <a href="{{ route('hae.pdf', $hae->id) }}" class="button">Baixar PDF</a>
    <a href="{{ route($user->role) }}" class="button button--secondary">← Voltar ao painel</a>
@endsection

@section('content')
    <div class="detail-layout">
        <div class="detail-main">
            <section class="detail-hero">
                <div class="detail-hero__top">
                    <div><h2>{{ $hae->titulo }}</h2><p class="detail-hero__type">{{ $hae->tipoHae->nome ?? 'Tipo não definido' }}@if($hae->subtipoHae) · {{ $hae->subtipoHae->nome }}@endif</p></div>
                    <span class="status-pill status-pill--{{ $hae->etapa() }}">{{ $statusLabel }}</span>
                </div>
                <dl class="detail-meta">
                    <div><dt>Professor</dt><dd>{{ $hae->user?->name ?? 'Professor não informado' }}</dd></div>
                    <div><dt>Curso</dt><dd>{{ $hae->curso }}</dd></div>
                    <div><dt>Carga horária</dt><dd>{{ $hae->carga_horaria }}h semanais</dd></div>
                    <div><dt>Semestre</dt><dd>{{ $hae->semestre->nome ?? 'Não informado' }}</dd></div>
                    <div><dt>Submetida em</dt><dd>{{ $hae->created_at?->format('d/m/Y') ?? 'Data não informada' }}</dd></div>
                    <div><dt>Relatório final enviado?</dt><dd>{{ $hae->entregaFinal() }}</dd></div>
                    <div><dt>Edital</dt><dd>{{ $hae->edital_aceito ? 'Aceito' : 'Não aceito' }} {{ $hae->edital_referencia }}</dd></div>
                </dl>
            </section>

            <section class="content-block"><h3>Resumo</h3><p>{{ $hae->resumo }}</p></section>
            <section class="content-block"><h3>Justificativa</h3><p>{{ $hae->justificativa }}</p></section>
            <section class="content-block"><h3>Resultados esperados</h3><p>{{ $hae->resultados_esperados ?: 'Não informado.' }}</p></section>
            <section class="content-block"><h3>Indicadores</h3><p>{{ $hae->indicadores ?: 'Não informado.' }}</p></section>

            <section class="content-block">
                <h3>Cronograma</h3>
                <div class="table-wrap"><table class="data-table">
                    <thead><tr><th>Mês</th><th>Desenvolvimento previsto</th></tr></thead>
                    <tbody>
                        @for($i = 1; $i <= 5; $i++)
                            <tr><td><strong>Mês {{ $i }}</strong></td><td>{{ $hae->{'mes_'.$i} ?: 'Não informado.' }}</td></tr>
                        @endfor
                    </tbody>
                </table></div>
            </section>
            <section class="content-block"><h3>Horários da HAE</h3><p>{{ $hae->horarios_hae ?: 'Não informado.' }}</p></section>

            <section class="content-block">
                <h3>Pareceres</h3>
                <div class="timeline">
                    @forelse($hae->pareceres as $parecer)
                        <article class="timeline-item"><div class="timeline-item__head"><strong>{{ $parecer->user?->name ?? 'Autor não informado' }}</strong><span>{{ $parecer->tipo === 'coordenador' ? 'Coordenação' : 'Relator' }} · {{ $parecer->created_at?->format('d/m/Y') ?? 'Data não informada' }}</span></div><p>{{ $parecer->comentario }}</p></article>
                    @empty
                        <div class="empty-state"><p>Nenhum parecer registrado.</p></div>
                    @endforelse
                </div>

                @if($podeDarParecer && !$jaDeuParecer)
                    <form method="POST" action="{{ route('parecer.store', $hae->id) }}" class="decision-form" style="margin-top: 18px">
                        @csrf
                        <div class="field"><label for="comentario-parecer">Registrar parecer</label><textarea id="comentario-parecer" name="comentario" placeholder="Apresente sua análise da proposta..." required></textarea></div>
                        <div class="actions-row"><button type="submit" class="button">Enviar parecer</button></div>
                    </form>
                @endif
            </section>

            <section class="content-block">
                <h3>Histórico de decisões</h3>
                <div class="timeline">
                    @forelse($hae->decisoes as $decisao)
                        <article class="timeline-item"><div class="timeline-item__head"><strong>{{ ucfirst($decisao->decisao) }}</strong><span>{{ $decisao->created_at?->format('d/m/Y H:i') ?? 'Data não informada' }}</span></div><p>{{ $decisao->comentario ?: 'Sem comentário.' }}</p></article>
                    @empty
                        <div class="empty-state"><p>Nenhuma decisão registrada.</p></div>
                    @endforelse
                </div>
            </section>

            @if($relatorio)
                <section class="content-block">
                    <div class="section-heading" style="margin-bottom: 14px"><div><h3>Relatório do professor</h3><p>Situação: {{ $statusLabel }}</p></div></div>
                    <p><strong>{{ $relatorio->titulo }}</strong></p>
                    <div class="timeline" style="margin-top: 16px">
                        <article class="timeline-item"><div class="timeline-item__head"><strong>Sumário executivo</strong></div><p>{{ $relatorio->sumario }}</p></article>
                        <article class="timeline-item"><div class="timeline-item__head"><strong>Principais resultados</strong></div><p>{{ $relatorio->resultados_texto }}</p></article>
                    </div>
                </section>

                @if($relatorio->eventos->isNotEmpty())
                    <section class="content-block"><h3>Histórico do relatório #{{ $relatorio->id }}</h3>
                        @foreach($relatorio->eventos->reverse() as $evento)
                            <article class="timeline-item"><strong>{{ $evento->rotulo() }}</strong>
                                <small>{{ $evento->created_at?->format('d/m/Y H:i') ?? 'Data não informada' }} · {{ $evento->autor?->name ?? 'Reconciliação técnica' }}</small>
                                @if($evento->orientacao)<p>{{ $evento->orientacao }}</p>@endif
                                @if($evento->parecer !== null)
                                    <p style="white-space: pre-wrap; overflow-wrap: anywhere"><strong>Parecer da Direção</strong> — {{ $evento->parecer }}</p>
                                @endif
                            </article>
                        @endforeach
                    </section>
                @endif
                @include('relatorio.comparacao', ['relatorio' => $relatorio])

                <section class="content-block">
                    <h3>Arquivos do relatório</h3>
                    @php
                        $principal = $relatorio->arquivos->where('tipo', 'principal')->first();
                        $comprovacoes = $relatorio->arquivos->where('tipo', 'comprovacao');
                    @endphp
                    <div class="file-list">
                        @if($principal)
                            <div class="file-item"><span class="file-item__name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Zm0 2.5L17.5 8H14V4.5ZM6 20V4h6v6h6v10H6Z"/></svg>{{ $principal->nome_original ?? 'Arquivo principal' }}</span><span class="file-item__actions"><a href="{{ route('arquivo.ver', $principal->id) }}" target="_blank" class="text-link">Visualizar</a><a href="{{ route('arquivo.download', $principal->id) }}" class="text-link">Baixar</a></span></div>
                        @endif
                        @foreach($comprovacoes as $index => $arquivo)
                            <div class="file-item"><span class="file-item__name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16.5 6.5v11a4.5 4.5 0 0 1-9 0V5a3 3 0 0 1 6 0v11.5a1.5 1.5 0 0 1-3 0V6H12v10.5h.01L12 5a1.5 1.5 0 0 0-3 0v12.5a3 3 0 0 0 6 0v-11h1.5Z"/></svg>{{ $arquivo->nome_original ?? 'Comprovação '.($index + 1) }}</span><span class="file-item__actions"><a href="{{ route('arquivo.ver', $arquivo->id) }}" target="_blank" class="text-link">Visualizar</a><a href="{{ route('arquivo.download', $arquivo->id) }}" class="text-link">Baixar</a></span></div>
                        @endforeach
                        @if(!$principal && $comprovacoes->isEmpty())<div class="empty-state"><p>Nenhum arquivo enviado.</p></div>@endif
                    </div>
                </section>
            @endif
        </div>

        <aside class="detail-aside sticky-panel">
            @if($autorDaHae && ($hae->etapa() === 'com_diligencia' || $hae->aceitaRelatorio()))
                <section class="panel panel--accent">
                    <div class="panel__header"><h3>Próxima ação</h3></div>
                    <div class="panel__body">
                        @if($hae->etapa() === 'com_diligencia')
                            <a href="{{ route('hae.edit', $hae->id) }}" class="button">Editar e reenviar</a>
                        @else
                            <a href="{{ route('relatorio.create', $hae->id) }}" class="button">{{ $relatorio ? 'Corrigir e reenviar relatório' : 'Preencher relatório' }}</a>
                        @endif
                    </div>
                </section>
            @endif

            @if($user->role === 'direcao' && in_array($hae->etapa(), ['pendente', 'com_diligencia']))
                <section class="panel">
                    <div class="panel__header"><h3>Decisão da direção</h3></div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('direcao.decisao', $hae->id) }}" class="decision-form">
                            <input type="hidden" name="revisao_proposta" value="{{ $hae->revisaoProposta() }}">
                            @csrf
                            <div class="field"><label for="comentario-decisao">Comentário</label><textarea id="comentario-decisao" name="comentario" placeholder="Justificativa ou orientação para o professor..."></textarea></div>
                            <div class="decision-actions"><button name="acao" value="aprovada" class="button button--success">Aprovar proposta</button><button name="acao" value="diligencia" class="button button--warning">Solicitar diligência</button><button name="acao" value="recusada" class="button button--secondary">Recusar proposta</button></div>
                        </form>
                    </div>
                </section>
            @endif

            @if($user->role === 'direcao' && $hae->etapa() === 'relatorio_enviado')
                <section class="panel">
                    <div class="panel__header"><h3>Avaliar relatório</h3></div>
                    <div class="panel__body"><div class="decision-actions">
                        <form method="POST" action="{{ route('relatorio.aprovar', $relatorio->id) }}">
                            @csrf
                            <input type="hidden" name="versao" value="{{ $relatorio->eventos->max('id') ?? 0 }}">
                            <div class="field">
                                <label for="parecer-aprovacao">Parecer da Direção (opcional)</label>
                                <textarea id="parecer-aprovacao" name="parecer" maxlength="10000">{{ $errors->has('parecer') && is_string(old('parecer')) ? old('parecer') : '' }}</textarea>
                            </div>
                            <button class="button button--success" style="width: 100%">Aprovar relatório</button>
                        </form>
                        <form method="POST" action="{{ route('relatorio.reprovar', $relatorio->id) }}">@csrf<input type="hidden" name="versao" value="{{ $relatorio->eventos->max('id') ?? 0 }}"><div class="field"><label for="orientacao">Orientação para correção (opcional)</label><textarea id="orientacao" name="orientacao" maxlength="10000">{{ old('orientacao') }}</textarea></div><button class="button button--secondary" style="width: 100%">Solicitar correção</button></form>
                    </div></div>
                </section>
            @endif

            <section class="panel">
                <div class="panel__header"><h3>Relatores</h3><span class="count-badge">{{ $hae->relatores->count() }}</span></div>
                <div class="panel__body"><div class="reviewer-card__tags">@forelse($hae->relatores as $relator)<span class="tag">{{ $relator->name }}</span>@empty<span style="color: var(--ink-500)">Nenhum relator atribuído.</span>@endforelse</div></div>
            </section>
        </aside>
    </div>
@endsection
