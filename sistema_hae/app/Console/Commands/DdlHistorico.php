<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DdlHistorico extends Command
{
    protected $signature = 'hae:ddl-historico {modo : ensaiar, conferir ou retomar} {plano : Caminho privado do manifesto}';

    protected $description = 'Confere o DDL da migration de histórico e retoma apenas estados idênticos aos do ensaio.';

    private const MIGRATION = '2026_12_04_000001_preserve_report_history';

    private const TABELAS = ['haes', 'semestres', 'relatorios', 'users', 'relatorio_arquivos', 'relatorio_eventos'];

    public function handle(): int
    {
        $modo = $this->argument('modo');
        if (DB::getDriverName() !== 'mysql' || ! in_array($modo, ['ensaiar', 'conferir', 'retomar'], true)) {
            $this->error('Informe um modo válido e uma conexão MySQL.');

            return self::INVALID;
        }
        $arquivo = $this->argument('plano');
        $pasta = realpath(dirname($arquivo));
        if (! $pasta || is_link($arquivo)
            || str_replace('\\', '/', $arquivo) !== str_replace('\\', '/', $pasta.DIRECTORY_SEPARATOR.basename($arquivo))) {
            $this->error('Informe o caminho absoluto e canônico do manifesto privado.');

            return self::INVALID;
        }
        $base = DB::connection()->getDatabaseName();
        $lock = 'hae-ddl-'.substr(hash('sha256', $base), 0, 48);
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 0) AS obtido', [$lock])->obtido !== 1) {
            $this->error('Outro processo mantém o bloqueio de DDL.');

            return self::FAILURE;
        }
        try {
            $migration = require database_path('migrations/'.self::MIGRATION.'.php');
            $sql = array_column(DB::pretend(fn () => $migration->up()), 'query');
            $assinatura = hash('sha256', json_encode($sql, JSON_THROW_ON_ERROR));
            $repositorio = app('migration.repository');
            $executadas = $repositorio->getRan();
            foreach (glob(database_path('migrations/*.php')) as $caminho) {
                $nome = basename($caminho, '.php');
                if ($nome < self::MIGRATION && ! in_array($nome, $executadas, true)) {
                    throw new RuntimeException("Migration anterior pendente: $nome.");
                }
            }
            $registrada = in_array(self::MIGRATION, $executadas, true);
            if ($modo === 'ensaiar') {
                if (! app()->environment(['testing', 'homologacao', 'local']) || ! preg_match('/_(test|homologacao)$/D', $base)
                    || $registrada || Schema::hasTable('relatorio_eventos') || Schema::hasColumn('relatorio_arquivos', 'deleted_at')
                    || Schema::hasColumn('relatorio_arquivos', 'nome_original') || Schema::hasColumn('semestres', 'edital_referencia')
                    || Schema::hasColumn('haes', 'edital_referencia')) {
                    throw new RuntimeException('O ensaio exige clone anterior íntegro e dedicado, com sufixo _test ou _homologacao.');
                }
                // O modo exclusivo também impede sobrescrever um ensaio existente.
                $saida = fopen($arquivo, 'xb');
                if (! $saida) {
                    throw new RuntimeException('Não foi possível criar o manifesto privado.');
                }
                try {
                    $etapas = [$this->assinaturaFisica()];
                    foreach ($sql as $ddl) {
                        DB::statement($ddl);
                        $etapas[] = $this->assinaturaFisica();
                    }
                    $json = json_encode(compact('assinatura', 'etapas'), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
                    if (fwrite($saida, $json) !== strlen($json) || ! fflush($saida)) {
                        throw new RuntimeException('Manifesto incompleto. Repita o ensaio em outro clone.');
                    }
                } finally {
                    fclose($saida);
                }
                $repositorio->log(self::MIGRATION, $repositorio->getNextBatchNumber());
                $this->info('Ensaio concluído. Confira e preserve o SHA-256 do manifesto: '.hash_file('sha256', $arquivo));

                return self::SUCCESS;
            }
            $plano = json_decode(file_get_contents($arquivo), true, flags: JSON_THROW_ON_ERROR);
            $etapas = $plano['etapas'] ?? [];
            if (($plano['assinatura'] ?? null) !== $assinatura || ! is_array($etapas) || ! array_is_list($etapas)
                || count($etapas) !== count($sql) + 1 || count(array_unique($etapas)) !== count($etapas)) {
                throw new RuntimeException('O manifesto não corresponde ao DDL desta release.');
            }
            $etapa = array_search($this->assinaturaFisica(), $etapas, true);
            if ($etapa === false || ($registrada && $etapa !== count($sql))) {
                throw new RuntimeException('DDL divergente do ensaio ou do registro da migration. Interrompa para conferência.');
            }
            $this->info('Etapa física '.$etapa.'/'.count($sql).($registrada ? ' registrada.' : ' pendente de registro.'));
            if ($modo === 'conferir' || $registrada) {
                return self::SUCCESS;
            }
            for ($i = $etapa; $i < count($sql); $i++) {
                DB::statement($sql[$i]);
                if ($this->assinaturaFisica() !== $etapas[$i + 1]) {
                    throw new RuntimeException('DDL inesperado após a instrução '.($i + 1).'. Mantenha a manutenção.');
                }
            }
            $repositorio->log(self::MIGRATION, $repositorio->getNextBatchNumber());
            $this->info('Esquema final conferido e migration registrada.');

            return self::SUCCESS;
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS liberado', [$lock]);
        }
    }

    private function assinaturaFisica(): string
    {
        $estrutura = [];
        foreach (self::TABELAS as $tabela) {
            if ($tabela === 'relatorio_eventos' && ! Schema::hasTable($tabela)) {
                continue;
            }
            $ddl = DB::selectOne("SHOW CREATE TABLE `$tabela`")->{'Create Table'};
            // A próxima identidade varia com os dados. Colunas, chaves, índices e opções ficam integrais.
            $estrutura[$tabela] = preg_replace('/^\) ENGINE=(\w+) AUTO_INCREMENT=\d+ /m', ') ENGINE=$1 ', $ddl);
        }

        return hash('sha256', json_encode($estrutura, JSON_THROW_ON_ERROR));
    }
}
