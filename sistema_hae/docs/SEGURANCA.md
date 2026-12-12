# Segurança e acesso

## Contas e sessões

O login usa e-mail, senha e perfil. O limitador aplica cinco tentativas por minuto por e-mail/IP e vinte por IP. Em falha, a resposta é genérica. A aplicação regenera a sessão no login e a invalida no logout. A direção pode cadastrar professores e trocar suas senhas. A política de seis caracteres se aplica a senhas novas de usuários. O bootstrap de direção mantém contas preexistentes, inclusive se o papel for diferente. O gestor deve verificar privadamente eventuais credenciais históricas expostas, trocá-las individualmente e revogar as sessões afetadas.

Preserve `APP_KEY`, o nome do cookie, o prefixo do cache e a configuração vigente do driver durante o upgrade. A aplicação mantém `SESSION_SERIALIZATION=php` para ler sessões anteriores. Uma migração para JSON exigiria programar nova autenticação. O cache da aplicação restringe a desserialização de objetos. Em HTTPS, utilize cookie seguro, HttpOnly, SameSite Lax e caminho compatível com a montagem. Os formulários Blade usam o middleware web e tokens CSRF. Conserve a limitação de acesso ao arquivo de ambiente, aos caches e às sessões.

## Acesso e armazenamento

O middleware verifica o papel. Os controllers verificam autoria, curso ou atribuição antes de exibir a HAE, gerar PDF ou servir um anexo. O professor só envia a própria entrega. A direção avalia o relatório vigente e toma as decisões. O servidor revisa a etapa e a versão sob lock antes da escrita. O saldo de horas fica restrito aos perfis administrativos pertinentes. O detalhe acadêmico dos papéis está em [Rotas e permissões](ROTAS_E_PERMISSOES.md).

Os uploads passam por validação de extensão e MIME. Os arquivos ficam no disco privado e os nomes originais apresentados são escapados pelo Blade. Os dados de planilha passam por proteção contra fórmulas. Respostas autenticadas usam cache privado e cabeçalhos defensivos. Somente `public` pode ser servido pelo servidor web. Nunca coloque uploads privados, dumps ou arquivos de ambiente sob o document root.

## Auditoria e resposta

Os logs registram autenticação, decisões, atribuições e acesso a arquivos. A tabela `relatorio_eventos` registra a nova trilha de entregas e avaliações junto da transação. Orientação da direção e autores são dados de acesso restrito. O comando de diagnóstico pode imprimir IDs e caminhos. Use saída privada fora da raiz web. A retenção do canal diário é configurada por `LOG_DAILY_DAYS`.

Em incidente, preserve logs, eventos e backups do período, revogue as sessões da conta envolvida e coordene a remediação com a instituição. A exclusão de usuário não deve ser utilizada para revogar acesso. O aplicativo impede excluir professor com histórico referenciado. Exclusões SQL diretas ainda podem acionar cascatas antigas.

Rode `composer audit --locked` e `npm audit` antes de publicar. Os resultados representam a base de avisos da data da consulta. MFA, recuperação de senha, varredura antivírus e armazenamento imutável de eventos não fazem parte desta versão.
