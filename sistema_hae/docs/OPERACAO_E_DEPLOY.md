# Operação na HostGator

## Ambiente e critérios de entrada

Fatec Tatuí utiliza hospedagem compartilhada com cPanel no domínio **fatectatui.com.br**. Foram informados PHP web **8.3.37** e banco MySQL compatível **5.7.44-48**. Extensões confirmadas: ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, pdo_mysql, session, tokenizer, xml, gd, zip, iconv, simplexml, xmlreader e xmlwriter. Terminal, SSH e caminho do PHP CLI ainda dependem da conta de hospedagem.

O lock foi resolvido com `config.platform.php=8.3.37`. O Composer verificou localmente as dependências de produção no PHP **real** 8.3.37 de 64 bits. No servidor, confirme a correspondência do PHP web e do executor administrativo, arquitetura de 64 bits, JSON, libxml, zlib e as extensões acima. O build do provedor pode diferir do MySQL comunitário 5.7.44 usado nos testes. Confira `SELECT VERSION(), @@sql_mode, @@character_set_database, @@collation_database`, InnoDB, privilégios de DDL e limites de recursos em homologação.

Confirme o subdiretório efetivo antes de definir `APP_URL` e o caminho do cookie. Aponte o domínio ou o alias exclusivamente para `sistema_hae/public`. Mantenha o restante fora da raiz web. Verifique HTTPS, reescrita do Apache, permissão de escrita em `storage` e `bootstrap/cache`, espaço e inodes para o artefato, histórico, anexos e backup. Valide `upload_max_filesize`, `post_max_size`, `max_file_uploads`, memória, tempo de execução e limites do proxy para o conjunto de anexos suportado. Verifique como o provedor restringe e remove caches de opcode durante a troca.

## Configuração e preparação do pacote

Preserve o arquivo de ambiente, a chave e os parâmetros de conexão já utilizados. Deixe `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_SERIALIZATION=php` e `FILESYSTEM_DISK=local`. Confira o driver e a criptografia de sessão em uso antes de mudar configurações. Em instalações com canal diário, use `LOG_CHANNEL=daily`, `LOG_LEVEL=info` e `LOG_DAILY_DAYS=14`. A configuração padrão usa `utf8mb4_unicode_ci`, compatível com MySQL 5.7. Preserve o charset/collation já validado da base.

1. Registre a revisão atual e a candidata. Homologue o patch em Laravel 12, a leitura dos estados históricos, o fluxo de relatórios, a interface e o upgrade em etapas. As mudanças de leitura e gravação de estados em `a112ee5` devem entrar juntas em janela de manutenção. Consolide publicações somente após validar o conjunto.
2. Monte o artefato a partir de uma cópia limpa do commit no ambiente de build compatível com o servidor, preferencialmente Linux e PHP 8.3.37 de 64 bits. Na pasta da aplicação execute `composer validate --strict`, `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`, `composer check-platform-reqs --lock --no-dev` e `composer audit --locked --no-dev`. Use o lock versionado e revise a saída. Os assets públicos já fazem parte da versão.
3. Empacote código, `vendor`, assets e arquivos ocultos necessários como `public/.htaccess`. Exclua `.env*`, `.git`, `node_modules`, dados privados, sessões, logs e caches de configuração, views e rotas gerados no build. Preserve os diretórios graváveis necessários. Registre o hash SHA-256 do pacote e do lock para conferência.
4. Valide em homologação uma restauração conjunta de banco e armazenamento. Bloqueie novas escritas na janela, aguarde requisições pendentes, registre a versão, contagens por semestre/estado, soma por tipo e o número de arquivos/metadados. Faça dump consistente e cópia completa de `storage/app/private` incluindo arquivados, além de cópia protegida da configuração atual. Anote tamanho e hash e mantenha os backups fora da raiz web.
5. Compare `migrate:status`, `SHOW CREATE TABLE` e `SHOW INDEX` de HAEs, relatórios, arquivos, decisões, usuários, eventos e pivôs com a cópia homologada. Confira nulabilidade, chaves, pares duplicados e tabelas legadas. A migration de dezembro é aditiva. DDL do MySQL 5.7 pode confirmar parte das alterações. Em falha, mantenha a manutenção, inspecione a tabela `migrations` e o esquema físico antes de retomar.

## Com terminal ou SSH

Prepare o novo diretório sem sobrescrever a versão ativa. Use o executável PHP correspondente ao domínio nos comandos abaixo. Conecte a versão candidata à configuração e ao armazenamento privado persistentes. Cada release deve ter cache de bootstrap próprio. Bloqueie o tráfego da aplicação em toda a montagem até a conclusão da conferência.

```sh
php -v
php --ini
php -m
composer check-platform-reqs --lock --no-dev
php artisan migrate:status
php artisan migrate --pretend --force
php artisan migrate --force
php artisan hae:diagnosticar --lote=200 --arquivos
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Guarde a saída do diagnóstico em arquivo privado. Em manutenção, confronte os totais apresentados com os obtidos antes do DDL e faça a homologação da reconciliação abaixo. Ative a release pelo document root ou mecanismo de troca validado no cPanel. Em instalação com manutenção via Artisan, execute `php artisan up` na montagem correta após a aprovação dos controles. Mantenha o pacote anterior disponível.

## Alternativa manual pelo cPanel sem SSH

1. Use o Gerenciador de Arquivos para carregar, verificar e extrair o pacote **fora de public_html**. Confira dotfiles, revisão, hash, estrutura, permissões e a cópia de `vendor`. Use MultiPHP/cPanel para verificar o PHP do domínio, os limites e o document root. Se não houver como apontar somente para `public`, peça ao suporte a montagem segura do subdiretório antes de continuar.
2. Use a função de backup do painel ou exportação consistente pelo phpMyAdmin, com escritas suspensas, e baixe os arquivos privados pelo canal protegido. Conserve o código anterior e teste a restauração em outra base. Preserve o armazenamento existente na troca. Se a conta impedir links, planeje a cópia verificada da árvore privada na janela, com comparação de quantidades e hashes.
3. Se o cPanel oferecer **Cron Jobs** e o suporte confirmar o caminho do CLI, use uma tarefa administrativa pontual para os mesmos comandos da seção anterior. Um script fora da raiz web deve executar em diretório absoluto, com `umask 077`, lock exclusivo, interrupção no primeiro erro e registro privado da saída e dos códigos de retorno. Use uma marca por etapa concluída para impedir reexecução após sucesso. Remova a entrada do cron após cada execução. Faça primeiro apenas os controles de versão, extensões e o plano de DDL. Arquive o resultado antes de autorizar a próxima etapa.
4. Se não existir CLI utilizável por cron, solicite à HostGator a execução assistida de Artisan na release privada. O operador precisa devolver as versões, as saídas de migration, diagnóstico e totais. A interface pública não deve expor scripts PHP administrativos. Sem um meio verificado de executar e conferir as migrations, mantenha a versão atual no ar.
5. Após as conferências, troque a montagem pelo painel durante a manutenção. Não extraia um ZIP sobre uma árvore que já esteja recebendo requisições. Verifique pelo navegador os três perfis, as URLs, o XLSX e os arquivos antes de liberar o acesso normal.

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
