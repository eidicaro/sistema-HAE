# Banco de dados

## Diagrama textual

```text
users 1 ---- N haes N ---- 1 semestres
                    N ---- 1 tipo_haes 1 ---- N subtipo_haes
                    N ------------------------ 1 subtipo_haes
users N ---- N haes          via relatores
users 1 ---- N parecer N --- 1 haes
users 1 ---- N decisoes N -- 1 haes
haes  1 ---- N relatorios    um vigente esperado, maior ID
relatorios 1 ---- N relatorio_eventos N ---- 0..1 users
relatorios 1 ---- N relatorio_arquivos
relatorios 1 ---- N relatorio_resultados
```

## Tabelas de domínio

### `users`

Usuários autenticáveis. Campos relevantes: `name`, `email`, `curso`, `role`, `password`. Papéis suportados: `professor`, `coordenador` e `direcao`. `curso` é necessário para o escopo do coordenador, embora seja nullable no banco.

### `semestres`

Períodos letivos com nome, datas e flag `ativo`. A unicidade de semestre ativo é garantida hoje pela aplicação, não por constraint.

### `tipo_haes`

Catálogo de categorias pai com `nome`, `descricao`, `limite` e `ativo`. O limite é um inteiro não negativo, pertence somente ao tipo pai e é compartilhado por seus subtipos.

### `subtipo_haes`

Modalidades vinculadas a `tipo_haes`, com `nome`, `descricao` e `ativo`. Não há coluna de limite. O nome é único dentro do mesmo tipo pai, mas pode se repetir em tipos diferentes.

### `haes`

Entidade central. Liga professor, semestre, tipo pai e subtipo, armazena curso, título, carga, aceite do edital, descrição da proposta, cronograma mensal e status.

- exclusão do usuário ou semestre: cascade;
- exclusão do tipo: restrict;
- exclusão do subtipo: restrict;
- `subtipo_hae_id` é nullable porque nem todo tipo possui subdivisões; quando o tipo escolhido possui subtipos ativos, novas submissões exigem a seleção de um deles;
- `resultados_esperados`, `indicadores`, `mes_1` a `mes_5` e `horarios_hae` são textos opcionais para preservar registros legados;
- status é string e validado pela aplicação.

### `relatores`

Pivot entre usuários e HAEs. Instalações novas possuem chave única composta `(hae_id, user_id)`. Ambos os vínculos usam cascade.

### `parecer`

Um parecer por usuário/HAE, garantido por chave única composta. `tipo` aceita `relator` ou `coordenador`. A migration usa nome singular; preserve-o.

### `decisoes`

Histórico das decisões da direção. `avaliador_id` referencia `users`. A decisão atual também está refletida em `haes.status`.

### `relatorios`

Relatório de conclusão com textos e status. O maior ID indica o vigente para leitura. Qualquer duplicidade impede avaliação e reenvio. Um reenvio válido reaproveita o mesmo registro. O banco ainda não possui unique em `hae_id`; ver pendências.

### `relatorio_arquivos`

Metadados de anexos privados: caminho e tipo (`principal` ou `comprovacao`). O conteúdo físico fica no disk Laravel `local`, normalmente `storage/app/private/relatorios` no disco privado. A substituição ou retirada preenche `deleted_at`. O nome original é opcional nos registros anteriores.

### `relatorio_resultados`

Comparações numéricas por campo, com previsto e realizado.

### `relatorio_eventos`

A migration aditiva de 04/12/2026 registra relatório, autor opcional, ação, estados anterior e novo da HAE, orientação e timestamps. Uma reconciliação de operador registra a conversão sem atribuir a autoria a um professor. Os demais eventos identificam o usuário da sessão. As referências de evento restringem exclusões. `semestres.edital_referencia` e `haes.edital_referencia` guardam a referência configurada e aquela apresentada na submissão.

A migration de 12/12/2026 adiciona `parecer TEXT NULL` aos eventos. A aprovação grava o texto opcional no evento `aprovacao`, ligado à HAE por `relatorio_id → relatorios.hae_id`, com o responsável em `user_id` e o instante em `created_at`. A orientação de correção conserva seu campo próprio. O histórico de relatórios já fornece todas as chaves necessárias, e os eventos anteriores ficam com o novo campo nulo.

## Índices e planos

Índices de chaves estrangeiras e pares únicos apoiam as consultas. Em MySQL 5.7.44, com 10.000 linhas sintéticas, 20 semestres e 25 tipos, a soma por semestre e tipo usou interseção dos índices isolados, com estimativa de 19 linhas. Um índice experimental em `(semestre_id,tipo_hae_id,status)` produziu um range com 16 linhas estimadas. A diferença pequena nesta amostra não justifica DDL extra na hospedagem sem conhecer cardinalidade e custo de escrita. Antes de considerar outro índice, obtenha `SHOW INDEX FROM haes` e `EXPLAIN SELECT SUM(carga_horaria) FROM haes WHERE semestre_id=? AND tipo_hae_id=? AND status IN (...)` em uma cópia com distribuição representativa. Substitua as reticências e parâmetros pelos valores do cenário. Compare também semestre com autor ou curso nos painéis. MySQL 5.7 faz commit implícito de DDL. Confira a estrutura e o histórico de migrations após qualquer interrupção.

## Tabelas de infraestrutura

`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` e `password_reset_tokens` vêm do esqueleto Laravel. O sistema usa sessões e pode usar cache; não possui jobs próprios nem recuperação de senha ativa.

## Legado

`limites_hae` foi substituída por `tipo_haes.limite`. A migration permanece para manter o histórico compatível com ambientes já implantados. Antes de remover a tabela em uma migration futura:

1. confirme que não há dados exclusivos nela em produção;
2. gere e teste backup;
3. crie migration nova, nunca edite apenas o banco manualmente.

Algumas instalações locais antigas podem conter `especificacoes` e `cronograma`. Esses campos não pertencem ao formulário institucional atual e deixaram de ser usados, mas não são removidos automaticamente para evitar perda de dados. A migration `2026_08_28_000001_reconcile_hae_form_fields` acrescenta somente campos ausentes, torna `especificacoes` nullable quando ele existir e possui rollback não destrutivo.

## Cuidados com migrations

- Migrations existentes tiveram apenas correções de rollback e unicidade da pivot para instalações novas.
- Uma alteração em migration já executada não modifica produção. Para constraints retroativas, crie uma nova migration após auditar duplicidades.
- Use `php artisan migrate:status` antes de publicar.
- Nunca use `migrate:fresh`, `db:wipe` ou rollback destrutivo em produção.
