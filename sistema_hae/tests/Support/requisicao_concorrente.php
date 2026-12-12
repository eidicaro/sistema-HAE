<?php

use App\Models\Haes;
use App\Models\Relatorio;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.url')
    || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
    || ! str_ends_with(config('database.connections.mysql.database'), '_test')) {
    exit(2);
}
[, $uri, $userId, $sinal, $acao] = $argv;
$dados = match ($acao) {
    'envio' => ['titulo' => 'Teste', 'sumario' => 'Teste', 'resultados_texto' => 'Teste'],
    'aprovacao' => [
        'parecer' => 'Conferido pela Direção.',
        'versao' => Relatorio::findOrFail(basename(dirname($uri)))->eventos()->max('id'),
    ],
    'decisao' => ['acao' => 'aprovada', 'revisao_proposta' => Haes::findOrFail(basename($uri))->revisaoProposta()],
};
Auth::guard('web')->setUser(User::findOrFail($userId));
$request = Request::create($uri, 'POST', $dados, [], [], ['HTTP_ACCEPT' => 'application/json']);
touch($sinal);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
echo $response->getStatusCode();
$kernel->terminate($request, $response);
