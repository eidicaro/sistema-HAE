# Manutenção do Sistema HAE

Trabalhe em `sistema_hae/`. Comece por [docs/INDEX.md](sistema_hae/docs/INDEX.md) e pelas regras do fluxo que será alterado.

- Mantenha o lock compatível com PHP 8.3.37 e o SQL executável em MySQL 5.7.44. Use novas migrations nas mudanças de esquema.
- Use `Haes::etapa()`, `entregaFinal()` e as constantes de carga nos leitores. Em transições de entrega, bloqueie HAE e relatório nessa ordem. Preserve arquivos privados e eventos.
- As rotas nomeadas e `asset()` devem funcionar em subdiretório. A autorização por vínculo também se aplica a PDF e anexos.
- Use `composer test` com o ambiente isolado e confira testes InnoDB para mudanças com locks. Rode Pint e as verificações associadas à alteração.
- Preserve o arquivo de ambiente, a chave, as contas e os dados reais. Mantenha os procedimentos de operação em [OPERACAO_E_DEPLOY.md](sistema_hae/docs/OPERACAO_E_DEPLOY.md).
