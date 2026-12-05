# Operação na HostGator

## Ambiente e critérios de entrada

Fatec Tatuí utiliza hospedagem compartilhada com cPanel no domínio **fatectatui.com.br**. Foram informados PHP web **8.3.37** e banco MySQL compatível **5.7.44-48**. Extensões confirmadas: ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, pdo_mysql, session, tokenizer, xml, gd, zip, iconv, simplexml, xmlreader e xmlwriter. A autenticação SSH funciona, mas o shell está desabilitado. Esta publicação usa FTPS, File Manager, Backup Wizard, phpMyAdmin e Cron Jobs. Confirme com o provedor o caminho do PHP CLI disponível ao cron e a montagem privada de `/hae/`.

O lock foi resolvido com `config.platform.php=8.3.37`. O Composer verificou localmente as dependências de produção no PHP **real** 8.3.37 de 64 bits. No servidor, confirme a correspondência do PHP web e do executor administrativo, arquitetura de 64 bits, JSON, libxml, zlib e as extensões acima. O build do provedor pode diferir do MySQL comunitário 5.7.44 usado nos testes. Confira `SELECT VERSION(), @@sql_mode, @@character_set_database, @@collation_database`, InnoDB, privilégios de DDL e limites de recursos em homologação.

Confirme o subdiretório efetivo antes de definir `APP_URL` e o caminho do cookie. Aponte o domínio ou o alias exclusivamente para `sistema_hae/public`. Mantenha o restante fora da raiz web. Verifique HTTPS, reescrita do Apache, permissão de escrita em `storage` e `bootstrap/cache`, espaço e inodes para o artefato, histórico, anexos e backup. Valide `upload_max_filesize`, `post_max_size`, `max_file_uploads`, memória, tempo de execução e limites do proxy para o conjunto de anexos suportado. Verifique como o provedor restringe e remove caches de opcode durante a troca.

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

1. Use uma conta FTPS restrita à pasta privada de transferência. Confirme servidor, certificado e TLS para controle e dados. Transfira o ZIP em modo binário. Verifique o SHA-256 no destino (ou baixe a cópia enviada e compare localmente). Extraia com File Manager em **nova pasta imutável por revisão**, fora de `public_html`. O caminho do script será `RELEASE/ops/cron.php`. O operador deve limitar leitura de credenciais, logs e backups à conta responsável. [Contas FTP no cPanel](https://docs.cpanel.net/cpanel/files/ftp-accounts/).
2. Prepare a configuração existente e o armazenamento privado persistente para a candidata. Preserve a chave, sessão, nomes de cookies, logs e arquivos históricos. Confira `APP_URL` com o prefixo, path de cookie, TLS e cache isolado por release. Só `public` deve ficar acessível em `/hae/`. Valide com o provedor o mecanismo de troca do alias ou montagem. Não altere o document root dos outros sistemas.
3. Crie um diretório de controle privado e estável para todas as releases deste sistema, fora da árvore da aplicação e da raiz web (permissão 0700). Nele coloque o manifesto conferido com o nome `plano-SHA256.json`, substituindo SHA256 pelo hash completo, em minúsculas. O cron precisa de PHP CLI com as extensões do lock, `proc_open`, lock de arquivo, acesso ao storage e privilégios de banco adequados. Valide essas condições em homologação.
4. Cadastre **somente a etapa autorizada** em Cron Jobs. Use os caminhos absolutos efetivos, com aspas se necessário. O comando abaixo é um modelo. Use intervalo superior à duração esperada e confira o fuso indicado pelo painel. Redirecione a saída de bootstrap para um arquivo privado já criado com permissão 0600. O log interno registra os comandos e códigos de saída. Consulte o arquivo pelo File Manager e remova a entrada Cron ao concluir cada etapa. [Cron Jobs no cPanel](https://docs.cpanel.net/cpanel/advanced/cron-jobs/).

```sh
/CAMINHO/PHP /home/CONTA/releases/REVISAO/ops/cron.php /home/CONTA/controle-hae preflight HASH_DO_PLANO >> /home/CONTA/controle-hae/cron-bootstrap.log 2>&1
```

| Etapa | Ação e aprovação |
|---|---|
| `preflight` | Verifica runtime, histórico de migrations, estado físico esperado e inventário dos vínculos e arquivos. Pode ler a estrutura anterior à tabela de eventos. Revise inclusive avisos com saída zero. |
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
