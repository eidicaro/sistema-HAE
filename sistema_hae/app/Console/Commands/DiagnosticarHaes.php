<?php

namespace App\Console\Commands;

use App\Models\Haes;
use App\Models\RelatorioArquivo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DiagnosticarHaes extends Command
{
    protected $signature = 'hae:diagnosticar {--aplicar : Converte apenas entregas legadas inequívocas}
        {--lote=200 : HAEs por leitura} {--arquivos : Confere arquivos privados inclusive arquivados}';

    protected $description = 'Confere etapas e horas. Registra cada conversão no histórico do relatório.';

    public function handle(): int
    {
        $lote = filter_var($this->option('lote'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2000]]);
        if (! $lote) {
            $this->error('Informe um lote entre 1 e 2000.');

            return self::INVALID;
        }
        $antes = $this->totais();
        $this->line('Antes '.json_encode($antes));
        $candidatas = $alteradas = $pendencias = 0;
        Haes::comEntrega()->chunkById($lote, function ($haes) use (&$candidatas, &$alteradas, &$pendencias) {
            foreach ($haes as $hae) {
                if ($hae->etapa() === 'a_verificar') {
                    $pendencias++;
                    $this->warn("Revisar HAE {$hae->id} | estado {$hae->status} | relatórios {$hae->relatorios_count} | vigente ".($hae->relatorio?->status ?? 'ausente'));
                } elseif ($hae->status === Haes::STATUS_EM_EXECUCAO && $hae->etapa() === Haes::STATUS_RELATORIO_ENVIADO) {
                    $candidatas++;
                    if ($this->option('aplicar')) {
                        $alteradas += DB::transaction(function () use ($hae) {
                            $atual = Haes::lockForUpdate()->find($hae->id);
                            if (! $atual) {
                                return 0;
                            }
                            $atual->carregarEntregaParaEscrita();
                            if ($atual->status !== Haes::STATUS_EM_EXECUCAO || $atual->etapa() !== Haes::STATUS_RELATORIO_ENVIADO) {
                                return 0;
                            }
                            $atual->relatorio->eventos()->create([
                                'acao' => 'reconciliacao', 'estado_anterior' => $atual->status, 'estado_novo' => Haes::STATUS_RELATORIO_ENVIADO,
                            ]);
                            $atual->update(['status' => Haes::STATUS_RELATORIO_ENVIADO]);

                            return 1;
                        }, 3);
                    }
                }
            }
        });
        foreach ([['relatorios', 'hae_id', 'haes'], ['relatorio_arquivos', 'relatorio_id', 'relatorios'],
            ['relatorio_resultados', 'relatorio_id', 'relatorios'], ['relatores', 'hae_id', 'haes'],
            ['relatores', 'user_id', 'users'], ['haes', 'user_id', 'users'], ['haes', 'semestre_id', 'semestres'],
            ['parecer', 'hae_id', 'haes'], ['parecer', 'user_id', 'users']] as [$filho,$fk,$pai]) {
            $orfaos = DB::table($filho)->leftJoin($pai, "$filho.$fk", '=', "$pai.id")->whereNull("$pai.id")
                ->select("$filho.id")->orderBy("$filho.id")->cursor();
            foreach ($orfaos as $orfao) {
                $pendencias++;
                $this->warn("Vínculo órfão {$filho}.{$fk} #{$orfao->id}");
            }
        }
        if ($this->option('arquivos')) {
            $disco = Storage::disk('local');
            foreach (RelatorioArquivo::withTrashed()->lazyById() as $arquivo) {
                if (! $arquivo->caminho || ! $disco->exists($arquivo->caminho)) {
                    $pendencias++;
                    $this->warn("Arquivo ausente #{$arquivo->id}");
                }
            }
            foreach (array_chunk($disco->allFiles('relatorios'), $lote) as $paths) {
                $vinculados = RelatorioArquivo::withTrashed()->whereIn('caminho', $paths)->pluck('caminho')->all();
                foreach (array_diff($paths, $vinculados) as $path) {
                    $pendencias++;
                    $this->warn('Arquivo físico sem vínculo: '.$path);
                }
            }
        }
        $depois = $this->totais();
        $this->line('Depois '.json_encode($depois));
        $this->info("Candidatas: $candidatas | Alteradas: $alteradas | Pendências: $pendencias");
        if ($antes !== $depois) {
            $this->error('Contagens ou horas divergiram. Confira se houve escritas concorrentes.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function totais(): array
    {
        return Haes::totaisCarga()->orderBy('semestre_id')->orderBy('tipo_hae_id')->get()->toArray();
    }
}
