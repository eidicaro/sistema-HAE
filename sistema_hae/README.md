# Aplicação de HAE

Professores submetem propostas e entregam relatórios. A coordenação acompanha seu curso e emite pareceres. A direção decide as propostas, administra limites e avalia entregas.

## Instalação local

Use PHP CLI 8.3.37 de 64 bits ou uma versão compatível com o lock, Composer 2, PDO MySQL e um banco local dedicado. O Composer verifica as extensões de PDF e XLSX. Em XAMPP, o Apache pode carregar um PHP e um `php.ini` diferentes do executável do terminal. Confira `where.exe php`, `php -v`, `php --ini` e `php -m`. Um PHP standalone pode servir a aplicação com Artisan mesmo quando o Apache do XAMPP usa outra versão.

1. Entre em `sistema_hae` e execute `composer run setup`. O script instala o lock e cria o arquivo local de ambiente quando necessário.
2. Ajuste a conexão para um banco de desenvolvimento vazio e exclusivo. Gere uma chave com `php artisan key:generate` somente na criação de um ambiente sem chave.
3. Execute `php artisan migrate`. Para o primeiro acesso de direção, configure as variáveis `SEED_DIRECAO_*` privadamente, rode `php artisan db:seed` e remova o segredo do ambiente. A conta já existente mantém senha e papel.
4. Inicie com `composer run dev`, ou aponte o Apache para `sistema_hae/public`. Configure `APP_URL` com o prefixo completo se o sistema for montado em subdiretório.

## Verificação

```sh
composer validate --strict
composer check-platform-reqs --lock --no-dev
composer test
vendor/bin/pint --test
composer audit --locked
npm ci
npm audit
npm run build
```

No Windows, o executável do Pint é `vendor\bin\pint.bat`. Os layouts carregam diretamente `public/css/app.css` e `public/js/app.js`. O build opcional usa essas mesmas fontes. Veja os testes em InnoDB, o contrato da exportação e o roteiro para cPanel no [índice técnico](docs/INDEX.md).
