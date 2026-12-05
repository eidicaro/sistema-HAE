# Arquitetura e fluxos

## Visão geral

Aplicação monolítica server-side em Laravel 13. As requisições entram por `routes/web.php`, passam por cabeçalhos defensivos, autenticação e controle de papel, chegam aos controllers, usam modelos Eloquent e renderizam Blade. Não há API pública, SPA, jobs próprios ou integração externa ativa.

## Tecnologias

- PHP 8.3.37 de 64 bits e Laravel 13;
- Blade para HTML;
- MySQL compatível 5.7.44-48 na hospedagem, MySQL 5.7.44, MariaDB e SQLite nos testes isolados;
- Laravel session/auth para login;
- filesystem `local` para anexos privados;
- `maatwebsite/excel` para exportação XLSX;
- `barryvdh/laravel-dompdf` para geração do PDF individual da proposta;
- sistema visual unificado em `public/css/app.css`;
- Vite valida o build opcional a partir dos assets públicos.

## Módulos

| Área | Responsabilidade principal |
|---|---|
| `AuthController` | login por perfil e logout |
| `HaeController` | dashboards, submissão, consulta, diligência e exportações XLSX/PDF |
| `ParecerController` | parecer único de relator/coordenador |
| `DirecaoController` | relatores, decisão e resultados |
| `RelatorioController` | entrega, reenvio, arquivos e avaliação do relatório |
| `SemestresController` | cadastro e ativação do período letivo |
| `TipoHaeController` | catálogo e limite de tipos de HAE |
| `SubtipoHaeController` | catálogo de subtipos vinculados a cada tipo pai |
| `ProfessorController` | cadastro administrativo de professores |

## Estrutura relevante

```text
app/
  Exports/                 exportação XLSX
  Http/Controllers/        casos de uso HTTP
  Http/Middleware/         autorização por papel e cabeçalhos de segurança
  Services/                transações de entrega e compensação de arquivos
  Console/Commands/        diagnóstico e reconciliação
  Models/                  entidades e relações Eloquent
database/migrations/       histórico do esquema
database/seeders/          criação opcional do acesso inicial
resources/views/           telas e componentes Blade
public/css/app.css        tokens e componentes visuais compartilhados
public/js/app.js          interações da interface compatíveis com a CSP
public/images/            marcas institucionais
routes/web.php             rotas web e fronteiras de permissão
tests/Feature/             regressões dos fluxos críticos
docs/                      documentação de continuidade
```

## Fluxo principal da HAE

```text
Professor submete
        |
     pendente
        |
        +-- Direção solicita ajuste --> com_diligencia
        |                                  |
        |                         professor reenvia
        |                                  |
        |                              pendente
        |
        +-- Direção recusa ----------> recusada
        |
        +-- Direção aprova ----------> em_execucao
                                           |
                                  professor envia relatório
                                           |
                                  relatorio_enviado
                                           |
                              direção devolve | aprova
                                 em_execucao  | finalizada
                                 (reenvio volta a relatorio_enviado)
```

Pareceres são informações de apoio e não alteram o status. A decisão registrada pela direção altera o status e cria uma linha em `decisoes`.

## Decisões arquiteturais atuais

- Papéis continuam em `users.role`, pois o sistema possui apenas três perfis fixos.
- Cursos continuam como texto, tanto no usuário coordenador quanto na HAE. Isso exige igualdade exata.
- Tipos de HAE são categorias pai configuráveis e carregam o limite de horas.
- Subtipos são opcionais, pertencem a um tipo pai, não possuem limite próprio e identificam a modalidade escolhida quando o tipo possui subdivisões.
- O limite é isolado por tipo pai e semestre; as horas de todos os seus subtipos são somadas.
- Alterações concorrentes de limite, status e relatório usam transações e locks de linha.
- Arquivos ficam privados e só saem pelos endpoints autorizados.
- O reenvio atualiza o relatório devolvido. Somente campos presentes e arquivos explicitamente marcados ou substituídos são alterados. O evento, a HAE e os metadados são gravados na mesma transação.

## Código removido nesta revisão

- `DecisaoController`: não possuía rota e duplicava a decisão implementada na direção, além de referenciar modelos inexistentes.
- modelos `LimiteHae` e `Relatores`: não eram utilizados; limite pertence a `TipoHae` e relatores usam a relação many-to-many.
- componentes antigos por subtipo de HAE: dependiam de colunas e relações inexistentes. Eles não foram reativados; a estrutura atual usa o catálogo `subtipo_haes`, mantendo um único formulário institucional compartilhado.

A migration de `limites_hae` foi preservada por ser parte do histórico já potencialmente executado em produção. Não use essa tabela em código novo.
