<?php

use App\Models\Haes;
use App\Models\Semestres;
use App\Models\TipoHae;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Cada invocação usa um schema local previamente criado, vazio e exclusivo.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $erro): never {
    fwrite(STDERR, $erro->getMessage().PHP_EOL);
    exit(1);
});

function conferir(bool $condicao, string $mensagem): void
{
    if (! $condicao) {
        throw new RuntimeException($mensagem);
    }
}

[$script, $cenario, $plano] = $argv;
conferir($app->environment('testing') && DB::getDriverName() === 'mysql'
    && ! config('database.connections.mysql.url') && config('database.connections.mysql.host') === '127.0.0.1'
    && str_ends_with(DB::connection()->getDatabaseName(), '_test')
    && ! Schema::getTables(DB::connection()->getDatabaseName()), 'Exige MySQL local de teste vazio.');
$arquivos = glob(database_path('migrations/*.php'));
$historico = database_path('migrations/2026_12_04_000001_preserve_report_history.php');
$anteriores = array_values(array_filter($arquivos, fn ($arquivo) => basename($arquivo) < basename($historico)));
conferir(Artisan::call('migrate', ['--path' => $anteriores, '--realpath' => true, '--force' => true]) === 0, 'Instalação anterior.');
$usuario = User::factory()->create();
$semestre = Semestres::create(['nome' => 'Histórico', 'data_inicio' => '2026-01-01', 'data_fim' => '2026-06-30', 'ativo' => true]);
$tipo = TipoHae::create(['nome' => 'Extensão', 'limite' => 20, 'ativo' => true]);
$hae = Haes::create(['user_id' => $usuario->id, 'semestre_id' => $semestre->id, 'tipo_hae_id' => $tipo->id,
    'edital_aceito' => true, 'curso' => Haes::CURSOS[0], 'titulo' => 'Histórico fictício', 'resumo' => 'Resumo',
    'justificativa' => 'Projeto', 'carga_horaria' => 4, 'status' => 'em_execucao']);
$rel = $hae->relatorios()->create(['titulo' => 'Anterior', 'sumario' => 'Oficinas', 'resultados_texto' => 'Atendimentos', 'status' => 'enviado']);
$rel->arquivos()->create(['tipo' => 'principal', 'caminho' => 'relatorios/ficticio.pdf']);
$rel->resultados()->create(['campo' => 'oficinas', 'previsto' => 3, 'realizado' => 4]);
if ($cenario === 'preparar') {
    echo "Base histórica fictícia pronta para backup.\n";
    exit(0);
}
$migration = require $historico;
$sql = array_column(DB::pretend(fn () => $migration->up()), 'query');
conferir(count($sql) === 7, 'Rever as etapas se o SQL mudar.');
$ddl = fn ($modo) => Artisan::call('hae:ddl-historico', ['modo' => $modo, 'plano' => $plano]);
if ($cenario === 'ensaiar') {
    conferir($ddl('ensaiar') === 0, 'Criação do manifesto.');
} elseif ($cenario === 'normal') {
    conferir(Artisan::call('migrate', ['--force' => true]) === 0, 'Upgrade normal.');
} else {
    $divergencias = [
        'tipo' => 'ALTER TABLE relatorio_arquivos MODIFY nome_original varchar(17) NULL',
        'nulo' => 'ALTER TABLE relatorio_eventos MODIFY orientacao text NOT NULL',
        'indice' => 'CREATE INDEX indice_inesperado ON relatorio_eventos(acao)',
        'fk' => 'ALTER TABLE relatorio_eventos DROP FOREIGN KEY relatorio_eventos_user_id_foreign',
    ];
    $passos = isset($divergencias[$cenario]) ? 7 : filter_var($cenario, FILTER_VALIDATE_INT);
    conferir($passos !== false && $passos >= 0 && $passos <= 7, 'Cenário desconhecido.');
    foreach (array_slice($sql, 0, $passos) as $instrucao) {
        DB::statement($instrucao);
    }
    if (isset($divergencias[$cenario])) {
        DB::statement($divergencias[$cenario]);
        try {
            $ddl('retomar');
        } catch (RuntimeException $e) {
            conferir(str_contains($e->getMessage(), 'DDL divergente'), $e->getMessage());
            conferir(DB::table('migrations')->count() === count($anteriores), 'Registro indevido.');
            echo "OK: $cenario recusado sem registrar migration.\n";
            exit(0);
        }
        throw new RuntimeException('Divergência aceita.');
    }
    conferir($ddl('conferir') === 0 && $ddl('retomar') === 0, 'Retomada.');
}
conferir($ddl('conferir') === 0 && $ddl('retomar') === 0, 'Verificação final e repetição.');
conferir(DB::table('migrations')->count() === count($anteriores) + 1 && $hae->fresh()->entregaFinal() === 'Sim', 'Histórico alterado.');
conferir($rel->arquivos()->count() === 1 && $rel->resultados()->value('realizado') === 4
    && (int) Haes::totaisCarga()->first()->comprometidas === 4, 'Vínculo ou carga divergente.');
if ($cenario === 'normal') {
    foreach (['relatores', 'parecer'] as $tabela) {
        Schema::table($tabela, fn ($table) => $table->index('hae_id', $tabela.'_hae_teste'));
        Schema::table($tabela, fn ($table) => $table->dropUnique(['hae_id', 'user_id']));
        $linha = ['hae_id' => $hae->id, 'user_id' => $usuario->id];
        if ($tabela === 'parecer') {
            $linha += ['tipo' => 'relator', 'comentario' => 'Parecer histórico'];
        }
        DB::table($tabela)->insert([$linha, $linha]);
    }
    conferir(Artisan::call('hae:diagnosticar') === 0, 'Diagnóstico.');
    $saida = Artisan::output();
    foreach (['relatores', 'parecer'] as $tabela) {
        conferir(str_contains($saida, "Par duplicado em $tabela") && str_contains($saida, "Esquema legado: $tabela")
            && DB::table($tabela)->count() === 2, 'Diagnóstico de pares.');
    }
    conferir($hae->fresh()->status === 'em_execucao' && $rel->eventos()->count() === 0, 'Escrita no diagnóstico.');
    conferir(Artisan::call('hae:diagnosticar', ['--estrito' => true]) === 1, 'Cron deve parar nas pendências históricas.');
}
echo "OK: histórico, estrutura e idempotência em $cenario.\n";
