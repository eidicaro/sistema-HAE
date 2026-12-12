<?php

namespace App\Http\Controllers;

use App\Models\Haes;
use App\Models\Relatorio;
use App\Models\RelatorioArquivo;
use App\Rules\TextoInstitucional;
use App\Services\EntregaRelatorio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class RelatorioController extends Controller
{
    public function create(Request $request, $id)
    {
        $hae = DB::transaction(function () use ($id) {
            $hae = Haes::lockForUpdate()->findOrFail($id);
            $hae->carregarEntregaParaEscrita();
            $this->autorizarEnvio($hae);
            $hae->relatorio?->load('arquivos', 'eventos', 'resultados');

            return $hae;
        }, 3);

        $versao = (string) ($hae->relatorio?->eventos->max('id') ?? 0);
        $anterior = $request->session()->getOldInput();
        if ($anterior && (($anterior['hae_formulario'] ?? null) !== (string) $hae->id
            || ! is_scalar($anterior['versao'] ?? null) || (string) $anterior['versao'] !== $versao)) {
            return view('relatorio.conflito', compact('hae', 'anterior'));
        }

        return view('relatorio.create', compact('hae', 'versao'));
    }

    public function store(Request $request, EntregaRelatorio $entrega, $id)
    {
        $hae = Haes::comEntrega()->findOrFail($id);
        $this->autorizarEnvio($hae);
        $request->merge(['hae_formulario' => (string) $hae->id]);

        $validated = $request->validate([
            'remover_arquivos' => ['nullable', 'array', 'max:11'],
            'remover_arquivos.*' => ['integer', 'distinct'],
            'versao' => ['nullable', 'integer', 'min:0'],
            'titulo' => ['required', 'string', 'max:255'],
            'sumario' => ['required', 'string', 'max:60000', new TextoInstitucional],
            'resultados_texto' => ['required', 'string', 'max:60000', new TextoInstitucional],
            'indicadores' => ['nullable', 'array', 'max:50'],
            'indicadores.*' => ['array:previsto,realizado'],
            'indicadores.*.previsto' => ['nullable', 'integer', 'between:0,1000000000'],
            'indicadores.*.realizado' => ['nullable', 'integer', 'between:0,1000000000'],
            'resultados' => ['nullable', 'array', 'max:50'],
            'resultados.*' => ['array:previsto,realizado'],
            'resultados.*.previsto' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'resultados.*.realizado' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'arquivo_principal' => ['nullable', $this->regraArquivo()],
            'comprovacoes' => ['nullable', 'array', 'max:10'],
            'comprovacoes.*' => [$this->regraArquivo()],
        ]);

        foreach (array_keys($validated['resultados'] ?? []) as $campo) {
            if (! is_string($campo) || mb_strlen($campo) > 255) {
                throw ValidationException::withMessages([
                    'resultados' => 'Um dos indicadores informados é inválido.',
                ]);
            }
        }

        $entrega->enviar($hae, auth()->id(), $validated);

        return redirect()->route('hae.show', $hae)->with('success', 'Relatório enviado para avaliação.');
    }

    public function aprovar(Request $request, EntregaRelatorio $entrega, $id)
    {
        $dados = $request->validate([
            'parecer' => ['bail', 'nullable', 'string', 'max:10000'],
            'versao' => ['nullable', 'integer', 'min:0'],
        ], [
            'parecer.string' => 'O parecer deve ser um texto.',
            'parecer.max' => 'O parecer deve conter no máximo :max caracteres.',
        ]);
        $entrega->avaliar(
            Relatorio::findOrFail($id), auth()->id(), true, null, $dados['versao'] ?? null,
            parecer: $dados['parecer'] ?? null,
        );

        return back()->with('sucesso', 'Relatório aprovado!');
    }

    public function reprovar(Request $request, EntregaRelatorio $entrega, $id)
    {
        $dados = $request->validate([
            'orientacao' => ['nullable', 'string', 'max:10000'],
            'versao' => ['nullable', 'integer', 'min:0'],
        ]);
        $entrega->avaliar(Relatorio::findOrFail($id), auth()->id(), false, $dados['orientacao'] ?? null, $dados['versao'] ?? null);

        return back()->with('sucesso', 'Correção solicitada ao professor.');
    }

    public function download($id)
    {
        $arquivo = RelatorioArquivo::with('relatorio.hae.relatores')->findOrFail($id);
        abort_unless($arquivo->relatorio?->hae?->podeSerVistaPor(auth()->user()), 403);
        abort_unless(Storage::disk('local')->exists($arquivo->caminho), 404);

        Log::info('Anexo de relatório baixado', [
            'arquivo_id' => $arquivo->id,
            'user_id' => auth()->id(),
        ]);

        return Storage::disk('local')->download($arquivo->caminho);
    }

    public function ver($id)
    {
        $arquivo = RelatorioArquivo::with('relatorio.hae.relatores')->findOrFail($id);
        abort_unless($arquivo->relatorio?->hae?->podeSerVistaPor(auth()->user()), 403);
        abort_unless(Storage::disk('local')->exists($arquivo->caminho), 404);

        Log::info('Anexo de relatório consultado', [
            'arquivo_id' => $arquivo->id,
            'user_id' => auth()->id(),
        ]);

        $extensao = strtolower(pathinfo($arquivo->caminho, PATHINFO_EXTENSION));

        if (! in_array($extensao, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            return Storage::disk('local')->download($arquivo->caminho);
        }

        return response()->file(Storage::disk('local')->path($arquivo->caminho));
    }

    private function autorizarEnvio(Haes $hae): void
    {
        abort_unless($hae->user_id === auth()->id(), 403);
        abort_unless($hae->aceitaRelatorio(), 422);
    }

    private function regraArquivo(): File
    {
        $tiposPermitidos = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'odt', 'xls', 'xlsx'];

        return File::types($tiposPermitidos)
            ->extensions($tiposPermitidos)
            ->max(10 * 1024);
    }
}
