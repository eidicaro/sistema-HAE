param([Parameter(Mandatory)][string]$Destino)
$ErrorActionPreference = 'Stop'
function Verificar([string]$passo) {
    if ($LASTEXITCODE -ne 0) { throw "$passo falhou ($LASTEXITCODE)." }
}
if ($Destino -notmatch '^[A-Za-z]:[\\/]' -or $Destino -match '(?:^|[\\/])\.\.(?:[\\/]|$)') { throw 'Informe um caminho local absoluto para o pacote.' }
$destinoFinal = [IO.Path]::GetFullPath($Destino)
if (!(Test-Path -LiteralPath $destinoFinal -PathType Container)) { throw 'Informe uma pasta existente para o pacote.' }
Push-Location (Join-Path $PSScriptRoot '..')
try {
    $versao = php -r 'echo PHP_VERSION;'
    Verificar 'PHP'
    if ($versao -ne '8.3.37') { throw 'Use o PHP CLI 8.3.37 no PATH do build.' }
    $branch = git branch --show-current
    Verificar 'Branch'
    if ($branch -ne 'feat/final-system-update') { throw 'Confira a branch candidata.' }
    $revisao = git rev-parse HEAD
    Verificar 'Commit'
    $saida = Join-Path $destinoFinal "sistema-hae-$($revisao.Substring(0,12)).zip"
    if (Test-Path -LiteralPath $saida) { throw 'O arquivo de destino já existe.' }
    $tempBuild = New-Item -ItemType Directory (Join-Path ([IO.Path]::GetTempPath()) ('hae-pacote-'+[guid]::NewGuid()))
    $arvore = New-Item -ItemType Directory (Join-Path $tempBuild.FullName 'release')
    $tar = Join-Path $tempBuild.FullName 'fonte.tar'
    git -C .. archive --format=tar -o $tar "${revisao}:sistema_hae" app artisan bootstrap composer.json composer.lock config database/migrations database/seeders/DatabaseSeeder.php public resources/views routes storage ops/cron.php
    Verificar 'Exportação Git'
    tar -xf $tar -C $arvore.FullName
    Verificar 'Extração'
    Push-Location $arvore.FullName
    try {
        composer validate --strict
        Verificar 'Lock'
        composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-scripts --no-plugins
        Verificar 'Vendor de produção'
        composer check-platform-reqs --no-dev
        Verificar 'Plataforma real'
        composer audit --locked --no-dev
        Verificar 'Auditoria'
        if (!(Test-Path -LiteralPath 'public/.htaccess') -or !(Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Pacote incompleto.' }
        $zip = Join-Path $tempBuild.FullName 'release.zip'
        tar -a -cf $zip .
        Verificar 'Compressão'
        [IO.File]::Copy($zip, $saida, $false)
        Get-FileHash -Algorithm SHA256 -LiteralPath $saida | Format-List
    } finally { Pop-Location }
} finally { Pop-Location }
