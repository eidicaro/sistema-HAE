<?php

namespace App\Console\Commands;

use App\Models\Haes;
use App\Models\RelatorioArquivo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;

class DiagnosticarHaes extends Command
{
    protected $signature = 'hae:diagnosticar {--aplicar : Converte apenas entregas legadas inequívocas}
        {--lote=200 : HAEs por leitura} {--de-id=1 : Primeira HAE incluída} {--ate-id= : Última HAE incluída} {--arquivos : Confere arquivos privados inclusive arquivados}
        {--estrito : Retorna falha quando restarem pendências}';

    protected $description = 'Confere etapas e horas. Registra cada conversão no histórico do relatório.';

    public function handle(): int
    {
        $lote = filter_var($this->option('lote'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2000]]);
        if (! $lote) {
            $this->error('Informe um lote entre 1 e 2000.');

            return self::INVALID;
        }
        $de = filter_var($this->option('de-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ate = $this->option('ate-id');
        if (! $de || ($ate !== null && ! filter_var($ate, FILTER_VALIDATE_INT, ['options' => ['min_range' => $de]]))) {
            $this->error('A faixa de IDs deve conter inteiros positivos em ordem crescente.');

            return self::INVALID;
        }
        $temEventos = Schema::hasTable('relatorio_eventos');
        if (! $temEventos) {
            $this->warn('Tabela de eventos ausente. Confira a etapa física do DDL antes da reconciliação.');
            if ($this->option('aplicar')) {
                return self::FAILURE;
            }
        }
        $antes = $this->totais();
        $this->line('Antes '.json_encode($antes));
        $candidatas = $alteradas = $pendencias = 0;
        $consulta = Haes::comEntrega()->where('haes.id', '>=', $de);
        if ($ate !== null) {
            $consulta->where('haes.id', '<=', $ate);
        }
        $consulta->chunkById($lote, function ($haes) use (&$candidatas, &$alteradas, &$pendencias) {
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
            ['parecer', 'hae_id', 'haes'], ['parecer', 'user_id', 'users'],
            ['decisoes', 'hae_id', 'haes'], ['decisoes', 'avaliador_id', 'users'], ['haes', 'tipo_hae_id', 'tipo_haes'],
            ['haes', 'subtipo_hae_id', 'subtipo_haes'], ['relatorio_eventos', 'user_id', 'users'], ['relatorio_eventos', 'relatorio_id', 'relatorios']] as [$filho,$fk,$pai]) {
            if ($filho === 'relatorio_eventos' && ! $temEventos) {
                continue;
            }
            $orfaos = DB::table($filho)->leftJoin($pai, "$filho.$fk", '=', "$pai.id")->whereNotNull("$filho.$fk")->whereNull("$pai.id")
                ->select("$filho.id")->orderBy("$filho.id")->cursor();
            foreach ($orfaos as $orfao) {
                $pendencias++;
                $this->warn("Vínculo órfão {$filho}.{$fk} #{$orfao->id}");
            }
        }
        foreach (['relatores', 'parecer'] as $tabela) {
            $par = ['hae_id', 'user_id'];
            if (! Schema::hasIndex($tabela, $par, 'unique') && ! Schema::hasIndex($tabela, array_reverse($par), 'unique')) {
                $pendencias++;
                $this->warn("Esquema legado: $tabela sem unicidade do par HAE/usuário.");
            }
            foreach (DB::table($tabela)->select($par)->selectRaw('COUNT(*) AS quantidade')
                ->groupBy(...$par)->havingRaw('COUNT(*) > 1')->orderBy('hae_id')->orderBy('user_id')->cursor() as $parDuplicado) {
                $pendencias++;
                $this->warn("Par duplicado em $tabela: HAE $parDuplicado->hae_id, usuário $parDuplicado->user_id, registros $parDuplicado->quantidade.");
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
            $arquivos = LazyCollection::make(function () use ($disco) {
                foreach ($disco->getDriver()->listContents('relatorios', true) as $entrada) {
                    if ($entrada->isFile()) {
                        yield $entrada->path();
                    }
                }
            });
            foreach ($arquivos->chunk($lote) as $grupo) {
                $paths = $grupo->values()->all();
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

        return $pendencias && $this->option('estrito') ? self::FAILURE : self::SUCCESS;
    }

    private function totais(): array
    {
        return Haes::totaisCarga()->orderBy('semestre_id')->orderBy('tipo_hae_id')->get()->toArray();
    }
}
