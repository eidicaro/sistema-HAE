# Desenvolvimento e testes

Use a [instalação local](../README.md). O sistema renderiza Blade, usa Eloquent e mantém o CSS e JavaScript em `public`. O build Vite lê as mesmas fontes entregues pelos layouts. Node só é necessário para o build e a auditoria de desenvolvimento.

## Escolha do banco

`composer test` executa a suíte Feature e carrega o ambiente de testes. Por padrão, o SQLite fica em memória. O teste de integração concorrente precisa de duas conexões InnoDB independentes e é ignorado pelo SQLite. Para esta validação forneça ao processo as variáveis abaixo, usando um banco **descartável** no servidor local. A suíte aplica migrations e pode truncar esse banco. As variáveis de ambiente também precisam chegar aos processos PHP filhos.

```dotenv
APP_ENV=testing
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hae_test
DB_URL=
```

Defina usuário e senha exclusivos no ambiente do processo. O teste exige banco local com sufixo `_test` ou SQLite `:memory:`. Para conferir os dois destinos, execute a suíte separadamente. SQLite permite textos maiores e não reproduz `SELECT FOR UPDATE` do InnoDB. O teste concorrente usa duas requisições de aprovação disputando o limite e duas submissões da mesma entrega. A CI executa SQLite e MySQL 5.7.44.

## Cobertura e revisão

- `HaeWorkflowTest` cobre permissões, regras por curso e vínculo, limite por tipo/semestre, formulários institucionais, login, URLs em subdiretório, PDF e anexos.
- `AtualizacaoFinalTest` cobre o ciclo de relatórios, orientação, arquivos, falha de storage/transação, carga, credenciais, conflitos, histórico, diagnóstico e leitura do XLSX real.
- `ConcorrenciaMariaDbTest` usa o driver MySQL e InnoDB em MySQL ou MariaDB.
- Antes de entregar, valide os locks e os requisitos reais com `composer validate --strict`, `composer check-platform-reqs --lock --no-dev`, `composer audit --locked`, `npm ci`, `npm audit`, `npm run build`, `node --check public/js/app.js`, `vendor/bin/pint --test` e `php artisan route:list --except-vendor`.
- `php artisan route:cache` e `php artisan view:cache` verificam o cache usado na publicação. Faça isso no ambiente apropriado, sem transportar cache de caminhos de outra máquina.

## Ensaios históricos em InnoDB

Para ensaiar DDL em MySQL 5.7, use `tests/Support/ensaio_historico.php CENARIO PLANO` com o mesmo ambiente isolado e **um banco local vazio de sufixo _test por execução**. Comece por `ensaiar` para gerar o manifesto privado. Reutilize esse arquivo nos cenários `normal`, `0` até `7`, `tipo`, `nulo`, `indice` e `fk`. Cada cenário monta as migrations anteriores e dados fictícios. O cenário normal também testa duplicatas de pareceres e relatores. `preparar` deixa apenas a estrutura histórica povoada para ensaio de backup/restauração. O procedimento de operação está em [Operação e deploy](OPERACAO_E_DEPLOY.md).

## Contas locais

`DatabaseSeeder` cria o primeiro acesso de direção somente quando o e-mail ainda não existe. Senhas novas exigem ao menos seis caracteres. `UsuariosTesteSeeder` é exclusivo de local/testing e fornece exemplos sintéticos para percorrer os perfis. Não inclua contas de exemplo, dumps ou chaves locais em artefatos de publicação.
