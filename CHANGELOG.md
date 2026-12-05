# Histórico de mudanças

## 04/12/2026 · Candidata para homologação

- Patch independente em Laravel 12.75.0, atualização dos locks, correção de `composer test` e provisionamento administrativo idempotente.
- Novo estado `relatorio_enviado`, fila da direção, orientação de correção e eventos por entrega. Reenvios textuais mantêm os quantitativos e documentos. Exclusões explícitas de anexos arquivam os metadados.
- Diagnóstico de estados e vínculos, conferência opcional de arquivos e reconciliação controlada. As bases anteriores mantêm o histórico e os horários conhecidos.
- Painéis, detalhe, PDF e planilha compartilham a classificação. A coluna Y registra a entrega. Agregação de horas por semestre e tipo, proteção concorrente de pareceres e atribuições.
- Busca, navegação móvel, foco, formulários e seleção de relatores revisados. Referência do edital configurável por semestre para novas propostas.
- Laravel 13.45.0 com PHP 8.3.37 como plataforma do Composer, Tinker 3 e PHPUnit 12. CI para SQLite e MySQL 5.7.44. O [roteiro operacional](sistema_hae/docs/OPERACAO_E_DEPLOY.md) contempla hospedagem compartilhada e publicação manual.

Referências locais de revisão: `e4c5b2a` (base), `c5f4a88` (patch), `a112ee5` (fluxo), `73056be` (alternativa Laravel 12) e `97c3ed7` (framework 13).
