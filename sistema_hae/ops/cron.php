<?php

use Illuminate\Contracts\Console\Kernel;

// Instalar somente na release privada. O document root aponta exclusivamente para public/.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
umask(0077);
[$script, $diretorio, $etapa, $sha] = array_pad($argv, 4, '');
$controle = realpath($diretorio);
$release = realpath(__DIR__.'/..');
$windows = PHP_OS_FAMILY === 'Windows';
$admin = $windows ? dirname($release, 2) : '/home1/fatec347/hae_admin';
$revisao = basename($release);
$controleEsperado = $admin.DIRECTORY_SEPARATOR.'controle';
$releaseEsperada = $admin.DIRECTORY_SEPARATOR.'releases'.DIRECTORY_SEPARATOR.$revisao;
$scriptEsperado = str_replace('\\', '/', $releaseEsperada).'/ops/cron.php';
$etapas = ['preflight', 'migrar', 'reconciliar', 'verificar', 'caches'];
if (! $diretorio || $controle !== $controleEsperado || str_replace('\\', '/', $diretorio) !== str_replace('\\', '/', $controleEsperado)
    || ! is_dir($controle) || ! is_writable($controle) || $release !== $releaseEsperada
    || str_replace('\\', '/', $script) !== $scriptEsperado || ! preg_match('/^[a-f0-9]{12}$/D', $revisao)
    || (! $windows && (realpath(PHP_BINARY) !== realpath('/opt/cpanel/ea-php83/root/usr/bin/php') || (fileperms($controle) & 0077) !== 0))
    || ! in_array($etapa, $etapas, true) || ! preg_match('/^[a-f0-9]{64}$/D', $sha)) {
    fwrite(STDERR, "Uso: php cron.php DIRETORIO_PRIVADO ETAPA SHA256_DO_PLANO [DE ATE]\n");
    exit(2);
}
$faixa = '';
if ($etapa === 'reconciliar') {
    $de = filter_var($argv[4] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $ate = filter_var($argv[5] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (! $de || ! $ate || $de > $ate || count($argv) !== 6) {
        exit(2);
    }
    $faixa = "-$de-$ate";
} elseif (count($argv) !== 4) {
    exit(2);
}
$lock = fopen($controle.'/hae.lock', 'c');
if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
    exit(75);
}
$base = $controle.'/'.substr(hash('sha256', $release.'|'.$sha), 0, 16);
$prefixo = "$base-$etapa$faixa";
if (is_file("$prefixo.ok")) {
    exit(0);
}
// A marca persiste em falha ou morte do processo e exige conferência humana.
if (is_file("$prefixo.falhou") || ! ($marca = fopen("$prefixo.iniciada", 'x'))) {
    exit(1);
}
fclose($marca);
$log = fopen("$prefixo.log", 'ab');
if (! $log) {
    exit(1);
}
$plano = "$controle/plano-$sha.json";
$codigo = 1;
try {
    foreach (['storage', 'bootstrap/cache', 'artisan', 'vendor/autoload.php', ...($windows ? [] : ['.env'])] as $item) {
        $caminho = realpath("$release/$item");
        if (! $caminho || ! str_starts_with($caminho, $admin.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("Caminho fora da árvore administrativa da HAE ou ausente: $item.");
        }
    }
    if (! is_file($plano) || ! hash_equals($sha, hash_file('sha256', $plano))) {
        throw new RuntimeException('Manifesto ausente ou com hash divergente.');
    }
    $anterior = match ($etapa) {
        'migrar' => 'preflight',
        'reconciliar', 'verificar' => 'migrar',
        'caches' => 'verificar',
        default => null,
    };
    if ($anterior && ! is_file("$base-$anterior.ok")) {
        throw new RuntimeException("Etapa prévia pendente: $anterior.");
    }
    if (PHP_INT_SIZE !== 8 || PHP_VERSION !== '8.3.37') {
        throw new RuntimeException('O executor exige PHP CLI 8.3.37 de 64 bits.');
    }
    foreach (['curl', 'dom', 'fileinfo', 'gd', 'iconv', 'libxml', 'mbstring', 'openssl', 'pdo_mysql', 'simplexml', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'] as $ext) {
        if (! extension_loaded($ext)) {
            throw new RuntimeException("Extensão ausente: $ext.");
        }
    }
    $alvo = "$controle/banco-hae.txt";
    if (! is_file($alvo) || is_link($alvo) || ! ($banco = trim(file_get_contents($alvo)))) {
        throw new RuntimeException('Identificação privada do banco HAE ausente.');
    }
    require "$release/vendor/autoload.php";
    $app = require "$release/bootstrap/app.php";
    $app->make(Kernel::class)->bootstrap();
    foreach ([config('view.compiled'), config('filesystems.disks.local.root'), $app->bootstrapPath('cache')] as $pasta) {
        if (! is_string($pasta) || ! str_starts_with((string) realpath($pasta), $admin.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Cache ou armazenamento fora da árvore administrativa da HAE.');
        }
    }
    $conexao = $app->make('db')->connection();
    if ($conexao->getDriverName() !== 'mysql' || $conexao->selectOne('SELECT DATABASE() AS nome', [], false)->nome !== $banco) {
        throw new RuntimeException('O banco da conexão de escrita diverge do alvo HAE aprovado.');
    }
    $diagnostico = ['hae:diagnosticar', '--arquivos', '--estrito'];
    $conferir = ['hae:ddl-historico', 'conferir', $plano];
    $comandos = match ($etapa) {
        'preflight' => [['migrate:status'], $conferir, $diagnostico],
        'migrar' => [$diagnostico, ['hae:ddl-historico', 'retomar', $plano], $conferir, ['migrate:status']],
        'reconciliar' => [$conferir, $diagnostico, ['hae:diagnosticar', '--aplicar', "--de-id=$de", "--ate-id=$ate"], $diagnostico],
        'verificar' => [$conferir, $diagnostico],
        'caches' => [['config:cache'], ['route:cache'], ['view:cache']],
    };
    fwrite($log, gmdate('c')." release=$release PHP=".PHP_VERSION." etapa=$etapa$faixa\n");
    foreach ($comandos as $args) {
        fwrite($log, implode(' ', $args)."\n");
        $processo = proc_open([PHP_BINARY, "$release/artisan", ...$args, '--no-interaction'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $release);
        if (! is_resource($processo)) {
            throw new RuntimeException('Falha ao iniciar Artisan.');
        }
        fclose($pipes[0]);
        $bytes = stream_copy_to_stream($pipes[1], $log);
        fclose($pipes[1]);
        $retorno = proc_close($processo);
        fwrite($log, "Saída: $retorno\n");
        if ($retorno !== 0 || $bytes === false || ! fflush($log)) {
            throw new RuntimeException('Etapa interrompida.');
        }
    }
    $codigo = 0;
} catch (Throwable $erro) {
    fwrite($log, $erro->getMessage()."\n");
}
fwrite($log, gmdate('c')." código final=$codigo\n");
fclose($log);
if (! rename("$prefixo.iniciada", $prefixo.($codigo === 0 ? '.ok' : '.falhou'))) {
    exit(1);
}
exit($codigo);
