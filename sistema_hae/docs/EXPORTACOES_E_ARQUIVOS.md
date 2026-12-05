# Exportações e documentos privados

## Planilha de HAEs

A direção acessa `GET /direcao/exportar-csv`. A URL histórica entrega um XLSX do semestre ativo, com nome de arquivo sanitizado e aba **HAEs**. A primeira linha é fixa e o autofiltro cobre os cabeçalhos até a última coluna. O arquivo é síncrono e contém dados pessoais de acesso restrito.

| Colunas | Conteúdo em ordem |
|---|---|
| A–D | ID numérico, professor responsável, e-mail, relatores separados por quebra de linha |
| E–H | Curso, período letivo, tipo HAE, subtipo HAE |
| I–L | Edital aceito, situação operacional, título, carga horária em texto com sufixo h |
| M–Q | Resumo, justificativa, resultados esperados, indicadores, horários HAE |
| R–V | Mês 1, mês 2, mês 3, mês 4, mês 5 |
| W–X | Criado em, atualizado em, exibidos como texto no formato dia/mês/ano hora:minuto |
| Y | Relatório final enviado? |

| HAE | Relatório | Y |
|---|---|---|
| Em execução | ausente | Não |
| Pendente, em diligência ou recusada | ausente | Não se aplica |
| Em execução ou relatório enviado | um enviado | Sim |
| Em execução | um reprovado, em correção | Sim |
| Finalizada | um aprovado | Sim |
| Outros pares, estados desconhecidos ou duplicidade | evidência insuficiente | A verificar |

A coluna J e a Y vêm da mesma classificação do painel, detalhe e PDF. A existência de uma linha pendente legada exige revisão. Os textos iniciados pelos operadores de fórmula são protegidos. Quando a célula ultrapassa 32.767 caracteres, o final contém uma indicação para consultar o texto integral na HAE. O banco conserva o conteúdo original. As datas W e X são da proposta.

O XLSX grava o ID de proposta como número e os cabeçalhos e demais colunas como texto explícito. Isso preserva identificadores com zeros iniciais e títulos como `1E3`.

## PDF e anexos

O PDF individual da proposta segue a autorização da tela de detalhe. Os comprovantes e o arquivo principal são documentos distintos, guardados no disco `local`, em `storage/app/private/relatorios`. As rotas de visualização e download exigem vínculo com a HAE. A aplicação serve PDF e imagens no navegador e oferece os demais formatos aceitos por download.

Cada arquivo admite até 10 MiB. O relatório mantém até um principal e dez comprovantes ativos. O reenvio exibe os arquivos existentes e permite marcar os que serão retirados. Um novo principal arquiva o anterior. O banco registra o nome original quando conhecido. Arquivar oculta o documento da interface normal e mantém os bytes e os metadados para retenção.

O serviço confere o caminho e o tamanho gravados antes da transação. Em erro, verifica o vínculo no banco primário antes de limpar os uploads desta tentativa. Se houver dúvida sobre o commit, preserva o documento para conferência. Uma interrupção do processo pode deixar um arquivo sem metadados. Use `php artisan hae:diagnosticar --arquivos` para comparar disco e banco, inclusive arquivos arquivados. Restrinja o acesso à saída. Decida qualquer reparo após confrontar com backup e histórico.
