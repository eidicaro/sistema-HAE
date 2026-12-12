<?php

namespace Tests\Feature;

use App\Models\Haes;
use App\Models\Semestres;
use App\Models\TipoHae;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcorrenciaMariaDbTest extends TestCase
{
    use DatabaseTruncation;

    public function test_duas_conexoes_disputam_a_mesma_carga_entrega_e_aprovacao_do_relatorio(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Locks InnoDB são exercitados em MySQL ou MariaDB.');
        }
        $this->beforeApplicationDestroyed(fn () => $this->truncateDatabaseTables());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $autor = User::factory()->create(['role' => 'professor']);
        $direcao = User::factory()->create(['role' => 'direcao']);
        $semestre = Semestres::create(['nome' => 'Teste', 'data_inicio' => '2026-01-01', 'data_fim' => '2026-12-01', 'ativo' => true]);
        $tipo = TipoHae::create(['nome' => 'Tipo', 'limite' => 4, 'ativo' => true]);
        $dados = ['user_id' => $autor->id, 'semestre_id' => $semestre->id, 'tipo_hae_id' => $tipo->id,
            'edital_aceito' => true, 'titulo' => 'Teste', 'curso' => Haes::CURSOS[0], 'carga_horaria' => 4,
            'resumo' => 'Teste', 'justificativa' => 'Teste', 'status' => 'pendente'];
        $a = Haes::create($dados);
        $b = Haes::create($dados);

        $this->disputar(["/direcao/decisao/$a->id", "/direcao/decisao/$b->id"], $direcao, 'decisao',
            fn () => TipoHae::lockForUpdate()->findOrFail($tipo->id));
        $this->assertSame(1, Haes::where('status', 'em_execucao')->count());
        $ativa = Haes::where('status', 'em_execucao')->firstOrFail();
        $uri = "/hae/$ativa->id/relatorio";
        $this->disputar([$uri, $uri], $autor, 'envio', fn () => Haes::lockForUpdate()->findOrFail($ativa->id));
        $this->assertDatabaseCount('relatorios', 1);
        $this->assertDatabaseCount('relatorio_eventos', 1);
        $this->assertSame('relatorio_enviado', $ativa->fresh()->status);

        $relatorio = $ativa->relatorio()->firstOrFail();
        $uri = "/relatorio/$relatorio->id/aprovar";
        $this->disputar([$uri, $uri], $direcao, 'aprovacao', fn () => Haes::lockForUpdate()->findOrFail($ativa->id));
        $this->assertSame(Haes::STATUS_FINALIZADA, $ativa->fresh()->status);
        $this->assertSame(['envio', 'aprovacao'], $relatorio->eventos()->pluck('acao')->all());
        $this->assertDatabaseHas('relatorio_eventos', [
            'relatorio_id' => $relatorio->id, 'acao' => 'aprovacao', 'user_id' => $direcao->id, 'parecer' => 'Conferido pela Direção.',
        ]);
    }

    private function disputar(array $uris, User $usuario, string $acao, callable $bloquear): void
    {
        $processos = [];
        $sinais = [];
        DB::beginTransaction();
        try {
            $bloquear();
            foreach ($uris as $uri) {
                $sinal = sys_get_temp_dir().'/hae-worker-'.bin2hex(random_bytes(12));
                $processo = new Process([PHP_BINARY, base_path('tests/Support/requisicao_concorrente.php'), $uri, $usuario->id, $sinal, $acao], base_path());
                $processo->setTimeout(30);
                $processo->start();
                $processos[] = $processo;
                $sinais[] = $sinal;
            }
            $fim = microtime(true) + 18;
            while (count(array_filter($sinais, 'file_exists')) < 2 && microtime(true) < $fim) {
                usleep(20000);
            }
            $this->assertCount(2, array_filter($sinais, 'file_exists'), 'Workers devem alcançar a barreira.');
            DB::commit();
            $status = [];
            foreach ($processos as $processo) {
                $this->assertSame(0, $processo->wait(), $processo->getErrorOutput());
                $status[] = (int) trim($processo->getOutput());
            }
            sort($status);
            $this->assertSame([302, 422], $status);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach ($processos as $processo) {
                $processo->stop();
            }
            foreach ($sinais as $sinal) {
                if (is_file($sinal)) {
                    unlink($sinal);
                }
            }
        }
    }
}
