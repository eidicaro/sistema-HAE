# Operação na HostGator

## Ambiente e critérios de entrada

O responsável confirmou o servidor `br382.hostgator.com.br`, PHP Web e CLI **8.3.37**, binário `/opt/cpanel/ea-php83/root/usr/bin/php`, MySQL **5.7.44-48**, Cron Jobs com intervalo adotado de **15 minutos** e FTPS explícito com TLS na porta **21**. A URL da aplicação é `https://fatectatui.com.br/hae/`. O procedimento usa apenas FTPS e ferramentas do cPanel.

| Área | Caminho e uso |
|---|---|
| Recebimento FTPS confirmado | `/home1/fatec347/hae_deploy/`. A conta restrita recebe somente o ZIP. Obter a credencial localmente pelo mecanismo seguro acordado. |
| Área pública atual | `/home1/fatec347/public_html/hae/`. O Laravel atual está em `/home1/fatec347/public_html/hae/sistema_hae/`. Inventariar pelo File Manager o index, as regras de reescrita e a montagem antes de planejar a troca. |
| Administração proposta | `/home1/fatec347/hae_admin/`, fora da área FTPS e da web. Em janela autorizada, criar pelo File Manager `releases/REVISAO`, `controle/`, `backups/` e armazenamento persistente exclusivo da HAE. REVISAO corresponde aos primeiros 12 dígitos hexadecimais do commit. A pasta administrativa e a de controle exigem modo 0700. |
| Controle | Em `/home1/fatec347/hae_admin/controle/banco-hae.txt` registrar somente o nome do banco HAE confirmado pelo gestor no cPanel. Usar modo 0600. O executor compara esse valor com o banco da conexão efetiva de escrita antes de chamar Artisan. |


O lock foi resolvido com `config.platform.php=8.3.37`. O Composer verificou localmente as dependências de produção no PHP **real** 8.3.37 de 64 bits. No servidor, confirme a correspondência do PHP web e do executor administrativo, arquitetura de 64 bits, JSON, libxml, zlib e as extensões acima. O build do provedor pode diferir do MySQL comunitário 5.7.44 usado nos testes. Confira `SELECT VERSION(), @@sql_mode, @@character_set_database, @@collation_database`, InnoDB, privilégios de DDL e limites de recursos em homologação.

Preserve `APP_URL=https://fatectatui.com.br/hae` e confira o escopo do cookie da HAE. Homologue a montagem que expõe exclusivamente o `public/` da candidata sob `/hae/`. A configuração global do domínio, o PHP geral da conta, outros bancos, crons, diretórios irmãos e o `.htaccess` de `public_html` estão fora do escopo. Se o painel só permitir alterar o document root de todo o domínio, interrompa antes da ativação. Confirme quotas, HTTPS, reescrita, limites de upload/POST, permissões, isolamento de sessão/cache e o procedimento para invalidar opcache apenas para a HAE.

## Configuração e preparação do pacote

Preserve o arquivo de ambiente, a chave e os parâmetros de conexão já utilizados. Deixe `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_SERIALIZATION=php` e `FILESYSTEM_DISK=local`. Confira o driver e a criptografia de sessão em uso antes de mudar configurações. Em instalações com canal diário, use `LOG_CHANNEL=daily`, `LOG_LEVEL=info` e `LOG_DAILY_DAYS=14`. A configuração padrão usa `utf8mb4_unicode_ci`, compatível com MySQL 5.7. Preserve o charset/collation já validado da base.

1. Registre a revisão atual e a candidata. Homologue o patch em Laravel 12, a leitura dos estados históricos, o fluxo de relatórios, a interface e o upgrade em etapas. As mudanças de leitura e gravação de estados em `a112ee5` devem entrar juntas em janela de manutenção. Consolide publicações somente após validar o conjunto.
2. Monte o artefato a partir de uma cópia limpa do commit no ambiente de build compatível com o servidor, preferencialmente Linux e PHP 8.3.37 de 64 bits. Na pasta da aplicação execute `composer validate --strict`, `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`, `composer check-platform-reqs --lock --no-dev` e `composer audit --locked --no-dev`. Use o lock versionado e revise a saída. Os assets públicos já fazem parte da versão.
3. Empacote código, `vendor`, assets e arquivos ocultos necessários como `public/.htaccess`. Exclua `.env*`, `.git`, `node_modules`, dados privados, sessões, logs e caches de configuração, views e rotas gerados no build. Preserve os diretórios graváveis necessários. Registre o hash SHA-256 do pacote e do lock para conferência.
4. Valide em homologação uma restauração conjunta de banco e armazenamento. Bloqueie novas escritas na janela, aguarde requisições pendentes, registre a versão, contagens por semestre/estado, soma por tipo e o número de arquivos/metadados. Faça dump consistente e cópia completa de `storage/app/private` incluindo arquivados, além de cópia protegida da configuração atual. Anote tamanho e hash e mantenha os backups fora da raiz web.
5. Compare `migrate:status`, `SHOW CREATE TABLE` e `SHOW INDEX` de HAEs, relatórios, arquivos, decisões, usuários, eventos e pivôs com a cópia homologada. Confira nulabilidade, chaves, pares duplicados e tabelas legadas. A migration de dezembro é aditiva. DDL do MySQL 5.7 pode confirmar parte das alterações. Em falha, mantenha a manutenção, inspecione a tabela `migrations` e o esquema físico antes de retomar.

## Pacote local, restauração e manifesto de DDL

1. No Windows de build, aponte o PATH para o PHP 8.3.37 de 64 bits e o Composer 2. Na branch candidata execute `./ops/empacotar.ps1 -Destino PASTA_PRIVADA_EXISTENTE`. O script obtém os arquivos do commit HEAD, inclui `vendor` de produção, valida os requisitos e audita o lock. Anote commit, SHA-256 do ZIP e SHA-256 do lock. Os caches da release são gerados no destino. Guarde o ZIP e o relatório fora da raiz pública.
2. Em homologação autorizada, restaure **em base distinta** o dump correspondente à versão anterior e a árvore de arquivos privados, incluindo arquivados. Verifique contagens, pares HAE/relatório, somas por semestre/tipo e hashes dos documentos. Confirme também que consegue abrir o material restaurado. Sem essa evidência, suspenda a janela. Para dados institucionais, use ambiente, acesso e retenção aprovados pelo gestor.
3. Em clone íntegro anterior a dezembro, configure ambiente `homologacao`, banco exclusivo de sufixo `_homologacao` e o mesmo MySQL, DDL, charset, collation e modo SQL do destino. No executor de homologação, use `php artisan hae:ddl-historico ensaiar /caminho/privado/plano.json`. Essa operação **escreve no clone**: executa as sete instruções da migration original e registra a migration. Exige que as anteriores tenham sido executadas, que o manifesto seja novo e que os objetos de dezembro estejam ausentes. Uma falha no ensaio exige outro clone íntegro e um novo manifesto.
4. Guarde o hash do manifesto por canal independente e preserve o original. O manifesto contém assinaturas das oito estruturas físicas possíveis, inclusive a inicial. A assinatura usa SHOW CREATE TABLE das tabelas de HAEs, semestres, usuários, relatórios, arquivos e eventos. Compara definições de colunas, nulabilidade, índices e FKs. O próximo valor de AUTO_INCREMENT fica fora da comparação. O executor deriva o SQL da migration versionada. Um esquema inesperado exige análise e novo ensaio autorizado, sem edição de hashes ou marcação manual de migrations.

## Transferência e execução pelo cPanel

1. Configure o cliente para `br382.hostgator.com.br:21`, FTPS explícito, modo passivo e TLS obrigatório em controle e dados. Valide o certificado e envie o ZIP em binário à raiz da conta restrita. Pelo File Manager, **copie o ZIP fechado** para uma pasta privada em `hae_admin`. Baixe a cópia administrativa e compare seu SHA-256 com o valor aprovado por canal independente. Revise o inventário e confira `ops/cron.php` com o commit aprovado. Depois extraia a cópia verificada em `/home1/fatec347/hae_admin/releases/REVISAO/`. A conta FTPS deve ficar sem acesso a essa árvore. Execute apenas a cópia administrativa. [Contas FTP no cPanel](https://docs.cpanel.net/cpanel/files/ftp-accounts/).
2. Preserve o `.env`, a APP_KEY e o acervo atuais sob guarda privada. Na candidata, mantenha a configuração e o armazenamento em caminhos privados exclusivos dentro de `hae_admin`. Confira o banco HAE de forma independente, o usuário com privilégios limitados a esse banco, o disco privado e o cache de views exclusivo da release. Preserve as sessões da HAE segundo o driver vigente e a decisão de A4. Valide leitura/escrita pelo usuário efetivo do PHP web e CLI. Use backup e restauração limitados ao banco e aos arquivos da HAE. Se o painel oferecer somente restauração global da conta, interrompa e solicite restauração seletiva ao provedor.
3. Crie um diretório de controle privado e estável para todas as releases deste sistema, fora da árvore da aplicação e da raiz web (permissão 0700). Nele coloque o manifesto conferido com o nome `plano-SHA256.json`, substituindo SHA256 pelo hash completo, em minúsculas. O cron precisa de PHP CLI com as extensões do lock, `proc_open`, lock de arquivo, acesso ao storage e privilégios de banco adequados. Valide essas condições em homologação.
4. Cadastre **somente a etapa autorizada** em Cron Jobs, com agendamento `*/15 * * * *` ou intervalo maior. Nos campos do cPanel, agendamento e comando são separados. No comando abaixo substitua REVISAO pelos 12 caracteres e HASH_DO_PLANO pelos 64 caracteres hexadecimais aprovados. Crie previamente o log privado com modo 0600. Remova a entrada temporária assim que o log e o marcador da etapa forem conferidos. [Cron Jobs no cPanel](https://docs.cpanel.net/cpanel/advanced/cron-jobs/).

```sh
/opt/cpanel/ea-php83/root/usr/bin/php /home1/fatec347/hae_admin/releases/REVISAO/ops/cron.php /home1/fatec347/hae_admin/controle preflight HASH_DO_PLANO >> /home1/fatec347/hae_admin/controle/cron-bootstrap.log 2>&1
```

| Etapa | Ação e aprovação |
|---|---|
| `preflight` | Confere runtime, banco aprovado, migrations, DDL e vínculos/arquivos. O diagnóstico estrito retorna falha para pendências. Na base histórica, a ausência prevista da tabela de eventos é informada e conferida contra o manifesto. |
| `migrar` | Após autorizar DDL, suspender todas as escritas da HAE e comprovar backup final restaurável, trocar somente o argumento da etapa. O executor retoma o prefixo de DDL reconhecido e confere o esquema após cada instrução. O registro em migrations ocorre após provar o estado final. |
| `reconciliar HASH_DO_PLANO DE ATE` | Opcional, por faixa expressamente aprovada após análise dos pares. O identificador da execução inclui a faixa. Casos contraditórios, duplicados ou sem arquivo exigem decisão individual. |
| `verificar` | Ao concluir todas as faixas, conferir novamente DDL, contagens, horas, eventos, duplicatas e arquivos contra o inventário anterior. |
| `caches` | Após aprovação das conferências, compilar configuração, rotas e views nessa release. Testar na montagem definitiva ainda em manutenção. |

5. O script usa `umask 077`, bloqueio exclusivo compartilhado entre releases e marcadores por release, manifesto, etapa e faixa. Uma etapa concluída é ignorada se o agendador a disparar de novo. Código 75 indica disputa pelo lock. Falha mantém marca `.falhou` e queda pode deixar `.iniciada`. Remova o cron, preserve logs e marcadores e confirme término do processo, estado físico e efeitos já persistidos. Somente depois de autorizar a recuperação, arquive o marcador da etapa sob outro nome e agende aquela etapa novamente. Não altere linhas da tabela migrations para avançar. Evite qualquer DDL concorrente por phpMyAdmin ou outro executor.
6. Interrompa em caso de hash divergente, PHP/CLI incompatível, falta de privilégios ou espaço, DDL inesperado, lock prolongado, backup não restaurável, diferença de horas, arquivos ou eventos ou pendência A4 sem tratamento atestado. O gestor autoriza separadamente a ativação após os testes. Use o mecanismo de troca ensaiado pelo painel em manutenção. Libere apenas a HAE, remova crons temporários e revogue o acesso temporário de transferência.
7. Em caso de falha, mantenha o bloqueio de escritas, preserve também uma cópia do estado após a falha e compare-o com o ponto de corte. Um DDL parcial reconhecido pode ser retomado. Para regressão funcional, selecione apenas uma release que compreenda o esquema e os dados já gravados. O fallback Laravel 12 também antecede as correções A1–A3. Avalie esses riscos antes de reabrir o serviço. A restauração de banco e arquivos deve ocorrer em conjunto, com preservação e reconciliação das escritas posteriores. Ensaie o tempo de recuperação. [Backup Wizard do cPanel](https://docs.cpanel.net/cpanel/files/backup-wizard/).

## Credenciais históricas · A4 pendente de confirmação humana

O responsável pelas contas deve inventariar privadamente os usuários potencialmente afetados a partir da revisão histórica, restringindo as cópias e registrando apenas identificador interno, responsável, data e situação. Verifique registros de rotação posteriores à exposição. Para cada conta afetada sem evidência suficiente, faça rotação individual por canal institucional autenticado, entregue o novo acesso de modo reservado e confirme a recuperação de acesso pelo titular. Revogue as sessões existentes da conta conforme o driver efetivo. Com sessões em banco, confronte os registros por user_id e valide a revogação após autorização. Para driver sem índice por usuário, combine uma estratégia de expiração controlada com o gestor e documente o alcance. Confirme que as sessões anteriores perderam acesso e registre o aceite do responsável. Mantenha senhas, dumps e cópias de credenciais fora de logs, relatórios, tickets e Git. O encerramento de A4 depende dessa evidência institucional.

## Reconciliação e critérios de parada

Primeiro execute `php artisan hae:diagnosticar --arquivos` sem `--aplicar`. A saída identifica candidatas, pares ambíguos, referências órfãs, arquivos ausentes e arquivos sem metadados. O inventário de arquivos é global e pode demorar. O estado e a contagem de cada grupo de horas aparecem antes e depois. Mesmo com retorno zero, toda pendência precisa de avaliação do responsável.

Após aprovação, escolha intervalos de IDs existentes. Por exemplo, `php artisan hae:diagnosticar --aplicar --de-id=1 --ate-id=500 --lote=100` limita as HAEs convertidas. `--lote` controla o tamanho da leitura. As verificações de vínculos e os totais são globais. Repita sem `--aplicar` para a mesma faixa e depois para a base inteira. Apenas o par inequívoco `em_execucao` com um único relatório `enviado` muda. O evento registra ID do relatório, estados e instante da operação. A comparação por meio de `relatorio_id → relatorios.hae_id` identifica as HAEs afetadas. A data de reconciliação não corresponde à data histórica da entrega.

Interrompa se houver divergência de horas ou contagens, DDL inesperado, perda de acesso a arquivos, lock prolongado, falha de espaço, permissões insuficientes ou resultado diferente do ensaio. Compare antes e depois por semestre e tipo. Não avance para as faixas seguintes até esclarecer a diferença.

## Homologação e retorno

- Professor: login por e-mail, área própria, diligência, submissão sem saldo visível, primeira entrega, devolução com orientação, reenvio de texto e confirmação do anexo anterior.
- Coordenação: curso e atribuições, total atribuído e pendências, um parecer por pessoa e HAE. Confira o bloqueio fora do escopo.
- Direção: decisão com limite, fila de enviados, aprovação, PDF, XLSX com A–Y, busca sem correspondências e cadastro de edital. Valide negações de acesso e a volta do foco no menu móvel.
- Confira HTTPS, cookie, CSRF, login/logout, arquivos ativos e arquivados, prefixo do domínio, logs, espaço e cache. Use registros de homologação para operações com escrita.
- Para regressão exclusiva do framework, suspenda escritas e retorne código e `vendor` juntos à referência `release/hae-laravel12` (`73056be`), mantendo esquema, chave, banco e arquivos atuais. Recrie caches da release e repita os controles. Essa versão entende o novo status, os eventos e os arquivos arquivados.
- Antes de reverter para qualquer versão anterior ao novo fluxo, inventarie entregas, decisões e documentos posteriores ao corte. Código antigo pode voltar a expor anexos arquivados ou calcular horas incorretamente. Priorize uma correção compatível ou retorno ao Laravel 12 compatível. Uma restauração integral exige reconciliar e preservar as escritas posteriores, backup atual adicional e autorização da instituição.
- O método `down()` da migration de dezembro bloqueia a retirada do histórico. Nenhuma publicação rotineira deve usar `migrate:fresh`, `db:wipe` ou rollback de dados.

## Diagnóstico rápido

| Sintoma | Conferência |
|---|---|
| 419 ou volta ao login | HTTPS, token, domínio e path do cookie, nome/driver de sessão, APP_KEY e relógio |
| CSS ou rotas quebrados | prefixo completo em APP_URL, document root, .htaccess e reescrita |
| Upload recusado ou vazio | quota, permissões, extensão fileinfo, limites de upload/POST e timeout |
| PDF ou XLSX falha | pacote vendor do lock, módulos do PHP web, diretórios temporários, memória e logs privados |
| Falha em DDL | código de erro, privilégios, espaço, tabelas efetivamente criadas e histórico de migrations |
| Entrega em A verificar | IDs do diagnóstico, contagem de relatórios e par de estados, depois conferência com acervo |

## Atualização incremental de 12/12/2026

### Conferência inicial

1. Confirme no cPanel o commit da aplicação em uso e o diretório Laravel apontado pelo `index.php` público. A lista incremental parte de `f2d90646082abe879dc318d95f9f11f23ab3d018`. Confira o registro da publicação. Se a revisão for outra, obtenha o diff contra a revisão efetiva antes de usar a lista.
2. Use a raiz Laravel ativa, onde estão `artisan`, `app/` e `resources/`. Na montagem privada documentada acima, essa raiz é `/home1/fatec347/hae_admin/releases/REVISAO/`. `/home1/fatec347/public_html/hae/` é o ponto de entrada web documentado. Use o Gerenciador de Arquivos para a cópia privada se a conta FTPS for restrita à pasta de recebimento.
3. Ensaie em uma cópia isolada. Na janela da HAE, suspenda escritas e guarde fora da web os arquivos a substituir e um backup do banco HAE. Selecione esse banco no phpMyAdmin e siga os blocos abaixo em ordem.

### SQL manual no phpMyAdmin

**1. Conferir antes.** Confirme o banco, a versão 5.7, a tabela InnoDB com charset `utf8mb4` e as referências de `relatorio_eventos` para `relatorios` e `users`. A consulta de migrations deve mostrar uma linha de `2026_12_04_000001_preserve_report_history` e a consulta de coluna deve retornar zero linhas para uma primeira aplicação. Guarde as contagens para comparação.

```sql
SELECT DATABASE() AS banco, VERSION() AS versao;
SHOW CREATE TABLE `relatorio_eventos`;
SELECT `migration`, `batch`
FROM `migrations`
WHERE `migration` IN (
    '2026_12_04_000001_preserve_report_history',
    '2026_12_12_000001_add_parecer_to_relatorio_eventos_table'
);
SHOW COLUMNS FROM `relatorio_eventos` LIKE 'parecer';
SELECT `acao`, COUNT(*) AS eventos, MIN(`id`) AS primeiro_id, MAX(`id`) AS ultimo_id
FROM `relatorio_eventos` GROUP BY `acao` ORDER BY `acao`;
```

**2. Acrescentar a coluna.** Execute este bloco quando a migration anterior estiver registrada e a coluna e o novo registro em `migrations` estiverem ausentes. O MySQL 5.7 confirma o DDL implicitamente. Se uma tentativa tiver sido interrompida depois de adicionar a coluna, prossiga na etapa 3 após conferir sua definição. Se já houver registro da nova migration, confira as etapas 3 e 5.

```sql
ALTER TABLE `relatorio_eventos` ADD COLUMN `parecer` TEXT NULL;
```

**3. Conferir o esquema e os dados.** Confirme `DATA_TYPE = text`, `IS_NULLABLE = YES` e charset `utf8mb4`. Na primeira aplicação, as contagens e os IDs devem coincidir com o bloco 1 e `com_parecer` deve ser zero. Em caso de divergência, mantenha a janela e apure o estado antes de registrar a migration.

```sql
SELECT `COLUMN_NAME`, `DATA_TYPE`, `IS_NULLABLE`, `CHARACTER_SET_NAME`
FROM `information_schema`.`COLUMNS`
WHERE `TABLE_SCHEMA` = DATABASE()
  AND `TABLE_NAME` = 'relatorio_eventos' AND `COLUMN_NAME` = 'parecer';
SELECT `acao`, COUNT(*) AS eventos, MIN(`id`) AS primeiro_id, MAX(`id`) AS ultimo_id,
       COUNT(`parecer`) AS com_parecer
FROM `relatorio_eventos` GROUP BY `acao` ORDER BY `acao`;
```

**4. Registrar a migration manual.** Execute depois da conferência, sem outro executor de migrations ativo. O comando usa o próximo lote e acrescenta a linha uma única vez.

```sql
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_12_000001_add_parecer_to_relatorio_eventos_table',
       COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
HAVING COUNT(CASE WHEN `migration` = '2026_12_12_000001_add_parecer_to_relatorio_eventos_table' THEN 1 END) = 0
   AND COUNT(CASE WHEN `migration` = '2026_12_04_000001_preserve_report_history' THEN 1 END) = 1
   AND EXISTS (
       SELECT 1 FROM `information_schema`.`COLUMNS`
       WHERE `TABLE_SCHEMA` = DATABASE()
         AND `TABLE_NAME` = 'relatorio_eventos' AND `COLUMN_NAME` = 'parecer'
         AND `DATA_TYPE` = 'text' AND `IS_NULLABLE` = 'YES' AND `CHARACTER_SET_NAME` = 'utf8mb4'
   );
```

**5. Conferir o registro.** Deve haver exatamente uma linha, com o nome sem `.php`. Após enviar a migration, o Artisan passa a exibi-la como executada.

```sql
SELECT `migration`, `batch`
FROM `migrations`
WHERE `migration` = '2026_12_12_000001_add_parecer_to_relatorio_eventos_table';
```

### Arquivos, cache e testes no cPanel

1. Com o banco conferido, envie os arquivos de produção do diff para os caminhos correspondentes na raiz Laravel ativa, retirando o prefixo de repositório `sistema_hae/`. Envie também a migration cujo registro foi conferido. Os assets públicos e o pacote `vendor` da versão ativa continuam adequados.
2. Recompile o cache das views com um Cron Job temporário no cPanel. Confirme a raiz ativa, substitua `REVISAO` pelos 12 caracteres do diretório em uso e prepare o log privado com modo 0600. Use `*/15 * * * *` no agendamento e o comando abaixo no campo separado. `view:cache` limpa a compilação anterior como parte da recompilação. Esta revisão requer apenas cache de views. O comando chama o Artisan diretamente porque o manifesto do executor `ops/cron.php` valida a assinatura exata do esquema de 04/12, anterior à nova coluna. [Cron Jobs no cPanel](https://docs.cpanel.net/cpanel/advanced/cron-jobs/), [Caminho do PHP na HostGator](https://suporte.hostgator.com.br/hc/pt-br/articles/30812660878867-Quais-s%C3%A3o-os-caminhos-para-a-execu%C3%A7%C3%A3o-de-comandos-em-um-Cron-Job).

```sh
(cd '/home1/fatec347/hae_admin/releases/REVISAO' && /opt/cpanel/ea-php83/root/usr/bin/php artisan migrate:status --no-interaction && /opt/cpanel/ea-php83/root/usr/bin/php artisan view:cache --no-interaction && echo 'Cache de views concluído') >> '/home1/fatec347/hae_admin/controle/cron-parecer-views.log' 2>&1
```

3. Confira o status da migration e a conclusão da compilação no log. Remova o Cron Job temporário. Se o PHP web usar OPcache sem revalidação de timestamps, aplique o mecanismo já adotado para invalidar apenas a HAE.
4. Na cópia isolada, aprove um relatório com parecer e outro sem. Confira decisão, autor, data, texto e ID no detalhe e tente repetir a primeira aprovação. Confira o bloqueio com perfil professor, a leitura de um relatório antigo, a orientação de correção e a decisão sobre proposta de HAE. Cadastre e edite um professor com senha de seis caracteres e teste cinco caracteres e confirmação diferente. Na montagem definitiva faça consultas com cada perfil e valide as operações de escrita apenas com registros autorizados para teste.
5. Se houver regressão, suspenda escritas e restaure pelo Gerenciador de Arquivos as versões anteriores dos arquivos substituídos. Mantenha `parecer` e sua linha em `migrations`, além do arquivo de migration da atualização, para preservar os eventos registrados e manter o esquema rastreável. Recompile as views da aplicação restaurada e verifique login, detalhe e fila da Direção antes de liberar acesso. A cópia do banco serve como ponto de recuperação para avaliação separada caso haja perda de dados.
