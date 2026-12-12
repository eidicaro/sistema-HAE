<?php

namespace App\Services;

use App\Models\Haes;
use App\Models\Relatorio;
use App\Models\RelatorioArquivo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class EntregaRelatorio
{
    public function enviar(Haes $hae, int $autor, array $dados): void
    {
        $arquivos = [];
        try {
            // I/O ocorre uma vez, fora da transação que pode ser repetida.
            if (isset($dados['arquivo_principal'])) {
                $this->armazenar($dados['arquivo_principal'], 'principal', $arquivos);
            }
            foreach ($dados['comprovacoes'] ?? [] as $arquivo) {
                $this->armazenar($arquivo, 'comprovacao', $arquivos);
            }

            DB::transaction(function () use ($hae, $autor, $dados, $arquivos) {
                $atividade = Haes::lockForUpdate()->findOrFail($hae->id);
                $atividade->carregarEntregaParaEscrita();
                abort_unless($atividade->user_id === $autor, 403);
                if (! $atividade->aceitaRelatorio()) {
                    throw ValidationException::withMessages(['relatorio' => 'A etapa da HAE mudou. Atualize a página.']);
                }

                $relatorio = $atividade->relatorio ?? new Relatorio(['hae_id' => $atividade->id]);
                $reenvio = $relatorio->exists;
                if ($reenvio) {
                    $this->validarVersao($relatorio, $dados['versao'] ?? null);
                }
                $relatorio->fill([
                    'titulo' => $dados['titulo'],
                    'sumario' => $dados['sumario'],
                    'resultados_texto' => $dados['resultados_texto'],
                    'status' => Relatorio::STATUS_ENVIADO,
                ])->save();

                foreach ($dados['resultados'] ?? [] as $campo => $valores) {
                    $relatorio->resultados()->updateOrCreate(['campo' => $campo], $valores);
                }

                foreach ($dados['indicadores'] ?? [] as $id => $valores) {
                    $indicador = $relatorio->resultados()->find($id);
                    if (! $indicador) {
                        throw ValidationException::withMessages(['indicadores' => 'Indicador não pertence ao relatório.']);
                    }
                    $indicador->update($valores);
                }
                $remover = $dados['remover_arquivos'] ?? [];
                $ativos = $relatorio->arquivos()->get();
                if (array_diff($remover, $ativos->modelKeys())) {
                    throw ValidationException::withMessages(['remover_arquivos' => 'Seleção de arquivos desatualizada.']);
                }
                if (isset($dados['arquivo_principal'])) {
                    $remover = array_merge($remover, $ativos->where('tipo', 'principal')->modelKeys());
                }
                $mantidos = $ativos->whereNotIn('id', $remover)->where('tipo', 'comprovacao')->count();
                if ($mantidos + count($dados['comprovacoes'] ?? []) > 10) {
                    throw ValidationException::withMessages(['comprovacoes' => 'Mantenha no máximo dez comprovantes ativos.']);
                }
                $relatorio->arquivos()->whereKey($remover)->delete();
                $relatorio->arquivos()->createMany($arquivos);
                $this->transicao($atividade, $relatorio, Haes::STATUS_RELATORIO_ENVIADO,
                    $reenvio ? 'reenvio' : 'envio', $autor);
            }, 3);
        } catch (Throwable $erro) {
            $this->descartarNovosSemVinculo($arquivos);
            throw $erro;
        }
    }

    public function avaliar(Relatorio $alvo, int $autor, bool $aprovar, ?string $orientacao, ?int $versao, ?string $parecer = null): void
    {
        DB::transaction(function () use ($alvo, $autor, $aprovar, $orientacao, $versao, $parecer) {
            $hae = Haes::lockForUpdate()->findOrFail($alvo->hae_id);
            $hae->carregarEntregaParaEscrita();
            $relatorio = $hae->relatorio;
            abort_unless($hae->etapa() === Haes::STATUS_RELATORIO_ENVIADO && $relatorio->is($alvo), 422);
            // Aceita clientes antigos na primeira avaliação. Versões reenviadas exigem o token da tela.
            if ($versao !== null || $relatorio->eventos()->where('acao', 'reenvio')->exists()) {
                $this->validarVersao($relatorio, $versao);
            }
            $relatorio->update(['status' => $aprovar ? Relatorio::STATUS_APROVADO : Relatorio::STATUS_RECUSADO]);
            $this->transicao($hae, $relatorio, $aprovar ? Haes::STATUS_FINALIZADA : Haes::STATUS_EM_EXECUCAO,
                $aprovar ? 'aprovacao' : 'correcao', $autor, $orientacao, $parecer);
        }, 3);
    }

    private function validarVersao(Relatorio $relatorio, ?int $versao): void
    {
        $atual = (int) $relatorio->eventos()->max('id');
        if ($versao !== $atual && ! ($versao === null && $atual === 0)) {
            throw ValidationException::withMessages(['relatorio' => 'Este relatório mudou. Reabra a HAE antes de continuar.']);
        }
    }

    private function transicao(Haes $hae, Relatorio $relatorio, string $destino, string $acao, int $autor, ?string $orientacao = null, ?string $parecer = null): void
    {
        $relatorio->eventos()->create([
            'acao' => $acao, 'user_id' => $autor, 'orientacao' => $orientacao,
            'estado_anterior' => $hae->status, 'estado_novo' => $destino, 'parecer' => $parecer,
        ]);
        $hae->update(['status' => $destino]);
    }

    private function armazenar(UploadedFile $arquivo, string $tipo, array &$arquivos): void
    {
        $nome = $arquivo->hashName();
        $caminho = 'relatorios/'.$nome;
        $arquivos[] = ['caminho' => $caminho, 'tipo' => $tipo,
            'nome_original' => mb_substr(basename(str_replace('\\', '/', $arquivo->getClientOriginalName())), 0, 255)];
        $disco = Storage::disk('local');
        try {
            if ($disco->putFileAs('relatorios', $arquivo, $nome) === $caminho && $disco->size($caminho) === $arquivo->getSize()) {
                return;
            }
        } catch (Throwable $erro) {
            report($erro);
        }
        throw ValidationException::withMessages(['arquivos' => 'Falha ao gravar o arquivo privado. Tente novamente.']);
    }

    private function descartarNovosSemVinculo(array $arquivos): void
    {
        foreach ($arquivos as $arquivo) {
            try {
                // Um erro durante o commit pode deixar o resultado desconhecido. Preservar na dúvida.
                if (! RelatorioArquivo::withTrashed()->useWritePdo()->where('caminho', $arquivo['caminho'])->exists()
                    && ! Storage::disk('local')->delete($arquivo['caminho'])) {
                    Log::warning('Falha ao limpar upload sem vínculo. Execute o diagnóstico de arquivos.');
                }
            } catch (Throwable $erro) {
                report($erro);
            }
        }
    }
}
