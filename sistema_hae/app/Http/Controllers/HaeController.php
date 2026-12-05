<?php

namespace App\Http\Controllers;

use App\Exports\HaesExport;
use App\Models\Haes;
use App\Models\Semestres;
use App\Models\SubtipoHae;
use App\Models\TipoHae;
use App\Rules\TextoInstitucional;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class HaeController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $semestreAtual = Semestres::where('ativo', true)->first();
        $haes = collect();
        $haesRelator = collect();
        $dadosLimites = [];
        if ($semestreAtual) {
            $query = Haes::select('id', 'user_id', 'curso', 'titulo', 'status', 'created_at')
                ->comEntrega()->with('user:id,name')->where('semestre_id', $semestreAtual->id)->latest();
            if ($user->role === 'professor') {
                $query->where('user_id', $user->id);
            } elseif ($user->role === 'coordenador') {
                $query->where('curso', $user->curso);
            }
            $haes = $query->get();
            if ($user->role === 'direcao') {
                $horas = Haes::totaisCarga()->where('semestre_id', $semestreAtual->id)->get()->keyBy('tipo_hae_id');
                $dadosLimites = TipoHae::where('ativo', true)->orderBy('nome')->get()->map(function ($tipo) use ($horas) {
                    $total = $horas->get($tipo->id);

                    return ['tipo' => $tipo->nome, 'limite' => $tipo->limite, 'usado' => $total?->comprometidas ?? 0,
                        'reservadas' => $total?->reservadas ?? 0, 'restante' => $tipo->limite - ($total?->reservadas ?? 0)];
                });
            } else {
                $haesRelator = Haes::select('id', 'user_id', 'titulo', 'created_at')->with('user:id,name')
                    ->whereHas('relatores', fn ($q) => $q->whereKey($user->id))
                    ->withExists(['pareceres as parecer_emitido' => fn ($q) => $q->where('user_id', $user->id)])
                    ->where('semestre_id', $semestreAtual->id)->latest()->get();
            }
        }
        $etapas = $haes->groupBy(fn (Haes $hae) => $hae->etapa());

        return view($user->role, [
            'semestreAtual' => $semestreAtual, 'dadosLimites' => $dadosLimites, 'haesRelator' => $haesRelator,
            'pendentes' => $etapas->get(Haes::STATUS_PENDENTE, collect()),
            'diligencia' => $etapas->get(Haes::STATUS_DILIGENCIA, collect()),
            'emExecucao' => $etapas->get(Haes::STATUS_EM_EXECUCAO, collect()),
            'enviados' => $etapas->get(Haes::STATUS_RELATORIO_ENVIADO, collect()),
            'correcoes' => $etapas->get('correcao_solicitada', collect()),
            'verificar' => $etapas->get('a_verificar', collect()),
            'finalizadas' => $etapas->get(Haes::STATUS_FINALIZADA, collect()),
            'recusadas' => $etapas->get(Haes::STATUS_RECUSADA, collect()),
        ]);
    }

    public function create()
    {
        return view('formulario', [
            'semestreFormulario' => Semestres::where('ativo', true)->first(),
            'nomes' => $this->tiposDisponiveis(),
            'cursos' => Haes::CURSOS,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->regrasValidacao());

        DB::transaction(function () use ($request, $validated): void {
            $semestre = Semestres::where('ativo', true)->lockForUpdate()->first();

            if (! $semestre) {
                throw ValidationException::withMessages([
                    'semestre' => 'Nenhum semestre ativo encontrado.',
                ]);
            }

            $tipo = TipoHae::whereKey($validated['tipo_hae_id'])
                ->where('ativo', true)
                ->lockForUpdate()
                ->firstOrFail();
            $subtipo = $this->obterSubtipoAtivo($tipo, $validated['subtipo_hae_id'] ?? null);

            $horasUsadas = Haes::where('tipo_hae_id', $tipo->id)
                ->where('semestre_id', $semestre->id)
                ->whereIn('status', Haes::STATUS_QUE_RESERVAM_CARGA)
                ->sum('carga_horaria');

            $this->validarLimite($tipo, $horasUsadas, $validated['carga_horaria']);

            if ($request->has('semestre_exibido') && ((int) $request->input('semestre_exibido') !== $semestre->id
                || $request->input('edital_exibido') !== $semestre->edital_referencia)) {
                throw ValidationException::withMessages(['edital' => 'O período ou edital mudou. Reabra o formulário.']);
            }
            Haes::create([
                'edital_referencia' => $request->has('semestre_exibido') ? $semestre->edital_referencia : null,
                'user_id' => auth()->id(),
                'tipo_hae_id' => $validated['tipo_hae_id'],
                'subtipo_hae_id' => $subtipo?->id,
                'edital_aceito' => $request->boolean('edital'),
                'curso' => $validated['curso'],
                'titulo' => $validated['titulo'],
                'carga_horaria' => $validated['carga_horaria'],
                'resumo' => $validated['resumo'],
                'justificativa' => $validated['justificativa'],
                'resultados_esperados' => $validated['resultados_esperados'] ?? null,
                'indicadores' => $validated['indicadores'] ?? null,
                'mes_1' => $validated['mes_1'] ?? null,
                'mes_2' => $validated['mes_2'] ?? null,
                'mes_3' => $validated['mes_3'] ?? null,
                'mes_4' => $validated['mes_4'] ?? null,
                'mes_5' => $validated['mes_5'] ?? null,
                'horarios_hae' => $validated['horarios_hae'] ?? null,
                'status' => Haes::STATUS_PENDENTE,
                'semestre_id' => $semestre->id,
            ]);
        }, 3);

        return redirect()->route('professor')->with('success', 'HAE enviada com sucesso!');
    }

    public function show($id)
    {
        $hae = Haes::withCount('relatorios')->with([
            'user',
            'pareceres.user',
            'relatores',
            'decisoes',
            'relatorio.eventos.autor:id,name',
            'relatorio.resultados',
            'relatorio.arquivos',
            'tipoHae',
            'subtipoHae',
            'semestre',
        ])->findOrFail($id);

        $user = auth()->user();

        abort_unless($hae->podeSerVistaPor($user), 403);

        $relatorio = $hae->relatorio;

        return view('hae.show', compact('hae', 'relatorio'));
    }

    public function edit($id)
    {
        $hae = Haes::findOrFail($id);

        abort_unless($hae->user_id === auth()->id(), 403);
        abort_unless($hae->etapa() === Haes::STATUS_DILIGENCIA, 403);

        return view('formulario', [
            'hae' => $hae,
            'semestreFormulario' => $hae->semestre,
            'nomes' => $this->tiposDisponiveis(),
            'cursos' => Haes::CURSOS,
        ]);
    }

    public function update(Request $request, $id)
    {
        $hae = Haes::findOrFail($id);

        abort_unless($hae->user_id === auth()->id(), 403);

        if ($hae->etapa() !== Haes::STATUS_DILIGENCIA) {
            return back()->with('error', 'Só é possível editar HAE com diligência.');
        }

        $validated = $request->validate($this->regrasValidacao());

        DB::transaction(function () use ($id, $request, $validated): void {
            $hae = Haes::lockForUpdate()->findOrFail($id);

            abort_unless($hae->user_id === auth()->id(), 403);

            $hae->carregarEntregaParaEscrita();
            if ($hae->etapa() !== Haes::STATUS_DILIGENCIA) {
                throw ValidationException::withMessages([
                    'status' => 'Só é possível editar HAE com diligência.',
                ]);
            }

            $tipo = TipoHae::whereKey($validated['tipo_hae_id'])
                ->where('ativo', true)
                ->lockForUpdate()
                ->firstOrFail();
            $subtipo = $this->obterSubtipoAtivo($tipo, $validated['subtipo_hae_id'] ?? null);

            $horasUsadas = Haes::where('tipo_hae_id', $tipo->id)
                ->where('semestre_id', $hae->semestre_id)
                ->where('id', '!=', $hae->id)
                ->whereIn('status', Haes::STATUS_QUE_RESERVAM_CARGA)
                ->sum('carga_horaria');

            $this->validarLimite($tipo, $horasUsadas, $validated['carga_horaria']);

            $hae->update([
                ...$validated,
                'subtipo_hae_id' => $subtipo?->id,
                'edital_aceito' => $request->boolean('edital'),
                'status' => Haes::STATUS_PENDENTE,
            ]);
        }, 3);

        return redirect()->route('professor')->with('success', 'HAE atualizada com sucesso!');
    }

    public function exportarcsv()
    {
        $semestreAtual = Semestres::where('ativo', true)->first();

        if (! $semestreAtual) {
            return back()->with('erro', 'Nenhum semestre ativo encontrado');
        }

        $semestreArquivo = Str::slug(str_replace(['/', '\\'], '-', $semestreAtual->nome), '-');
        $nomeArquivo = 'relatorio_HAEs_'.($semestreArquivo ?: $semestreAtual->id).'.xlsx';

        return Excel::download(
            new HaesExport($semestreAtual->id),
            $nomeArquivo
        );
    }

    public function downloadPdf($id)
    {
        $hae = Haes::comEntrega()->with(['user', 'semestre', 'tipoHae', 'subtipoHae'])
            ->findOrFail($id);

        abort_unless($hae->podeSerVistaPor(auth()->user()), 403);

        $tituloArquivo = Str::slug(Str::limit($hae->titulo, 80, ''), '-');
        $nomeArquivo = 'hae-'.$hae->id.'-'.($tituloArquivo ?: 'proposta').'.pdf';

        return Pdf::loadView('hae.pdf', compact('hae'))
            ->setPaper('a4')
            ->download($nomeArquivo);
    }

    private function regrasValidacao(): array
    {
        return [
            'tipo_hae_id' => [
                'required',
                Rule::exists('tipo_haes', 'id')->where('ativo', true),
            ],
            'subtipo_hae_id' => [
                'nullable',
                'integer',
                Rule::exists('subtipo_haes', 'id')->where('ativo', true),
            ],
            'edital' => ['required', 'accepted'],
            'titulo' => ['required', 'string', 'max:255'],
            'curso' => ['required', 'string', Rule::in(Haes::CURSOS)],
            'carga_horaria' => ['required', 'integer', 'min:1'],
            'resumo' => ['required', 'string', 'max:60000', new TextoInstitucional],
            'justificativa' => ['required', 'string', 'max:60000', new TextoInstitucional],
            'resultados_esperados' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'indicadores' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'mes_1' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'mes_2' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'mes_3' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'mes_4' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'mes_5' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
            'horarios_hae' => ['nullable', 'string', 'max:60000', new TextoInstitucional],
        ];
    }

    private function validarLimite(TipoHae $tipo, int $horasUsadas, int $horasSolicitadas): void
    {
        if (($horasUsadas + $horasSolicitadas) <= $tipo->limite) {
            return;
        }

        throw ValidationException::withMessages([
            'carga_horaria' => 'A carga horária solicitada excede o limite disponível para este tipo de HAE.',
        ]);
    }

    private function obterSubtipoAtivo(TipoHae $tipo, ?int $subtipoId): ?SubtipoHae
    {
        if ($subtipoId === null) {
            if ($tipo->subtipos()->where('ativo', true)->exists()) {
                throw ValidationException::withMessages([
                    'subtipo_hae_id' => 'Selecione um subtipo ativo para o tipo de HAE informado.',
                ]);
            }

            return null;
        }

        $subtipo = SubtipoHae::whereKey($subtipoId)
            ->where('tipo_hae_id', $tipo->id)
            ->where('ativo', true)
            ->lockForUpdate()
            ->first();

        if (! $subtipo) {
            throw ValidationException::withMessages([
                'subtipo_hae_id' => 'Selecione um subtipo ativo pertencente ao tipo de HAE informado.',
            ]);
        }

        return $subtipo;
    }

    private function tiposDisponiveis()
    {
        return TipoHae::where('ativo', true)
            ->with(['subtipos' => fn ($query) => $query->where('ativo', true)->orderBy('nome')])
            ->orderBy('nome')
            ->get();
    }
}
