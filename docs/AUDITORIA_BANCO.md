# Auditoria código × banco (PostgreSQL) — 13/12/2026

Escopo: as 46 migrações (189 tabelas, 375 chaves estrangeiras) contra o backend inteiro (155 models, serviços, controllers, regras de validação), com o PostgreSQL como banco padrão (ADR-061).

No servidor, a mesma conferência roda contra o banco real na **Saúde do Sistema → Banco de dados** (`php artisan db:audit`, diária, ADR-062).

Ferramenta estática: `python3 scripts/audit-db.py` (leitura estática; roda sem Composer). Ela monta o esquema final das migrações e confere:

- **Models:** a tabela existe; `$fillable` e `casts` batem com as colunas; `created_at`/`updated_at` e `deleted_at` existem quando o model usa; as relações `belongsTo`, `hasMany`, `hasOne` e `belongsToMany` apontam para colunas e pivôs que existem.
- **Consultas:** as colunas usadas em `Model::where/orderBy/...` e em `DB::table()` existem, assim como as referências `tabela.coluna` em joins, selects e filtros.
- **Chaves estrangeiras:** `constrained()` aponta para uma tabela que existe e que foi criada antes.
- **Validação:** as regras `exists:` / `unique:` e `Rule::exists` / `Rule::unique` apontam para tabela e coluna que existem.
- **Específico do PostgreSQL:**
  - inteiros "unsigned" viram inteiros com sinal (`smallint` vai só até 32767);
  - coluna `json` não aceita igualdade nem `DISTINCT`;
  - `upsert` precisa de um índice único nas colunas de conflito;
  - os tipos dos casts precisam combinar com os tipos das colunas.

**Resultado atual: 0 achados novos.** Os 34 avisos restantes foram conferidos à mão e são falsos positivos. Ficam registrados no próprio script (`REVIEWED`), com o motivo de cada um.

## Problemas encontrados e corrigidos

| # | Onde | Problema | Correção |
|---|---|---|---|
| 1 | `rides.delivery` (migração 000045) | Coluna `json` com cast `encrypted:array`: o valor criptografado não é JSON e o PostgreSQL recusaria o insert de toda entrega ou frete | Coluna passou a ser `text` |
| 2 | `pro_profiles.live_accuracy_m` e `ride_drivers.live_accuracy_m` | O código limitava a precisão do GPS a 65535, mas no PostgreSQL a coluna é `smallint` (máx. 32767); um GPS impreciso derrubaria o envio de posição | Limite trocado para 32767 |
| 3 | Login Google (`GoogleLoginService`) | Busca do usuário por e-mail com diferença entre maiúsculas e minúsculas (no MySQL não havia); o superadmin cadastrado com letra maiúscula não seria reconhecido | E-mail normalizado em minúsculas e busca com `LOWER(email)` |
| 4 | Filtro de presença dos profissionais | `HAVING` em apelido sem `GROUP BY` (não existe no PostgreSQL) | `wherePresence()` com a expressão |
| 5 | Comparações em SQL escrito à mão | `is_available = 1` em coluna booleana | `= TRUE` |
| 6 | Painel de profissionais online | `TIMESTAMPDIFF` (só existe no MySQL) | Média calculada no PHP |
| 7 | Contadores de visualizações e cliques (`upsert`) | `total + 1` é ambíguo no `ON CONFLICT` | `tabela.total + 1` |
| 8 | 48 buscas de texto | `LIKE` diferencia maiúsculas e acentos no PostgreSQL | `whereLikeText` (`unaccent` + `ILIKE`, migração 000046) |
| 10 | Todas as chaves estrangeiras | O PostgreSQL não cria índice para chave estrangeira (o MySQL criava): filtros e exclusões em cascata ficariam lentos | Migração 000047 cria os índices que faltam; a auditoria diária avisa se aparecer um novo |
| 9 | 23 ordenações decrescentes | `NULL` viria primeiro | `orderByDescNullsLast` |

Os itens 4 a 9 vieram da conversão para PostgreSQL (ADR-061). O item 4 foi testado direto no PostgreSQL 16, e o 7 foi reproduzido nele antes de ser corrigido.

## Conferido e sem problema

- Todas as 375 chaves estrangeiras apontam para tabelas existentes, criadas antes.
- Os 155 models encontram suas tabelas. `$fillable`, casts, timestamps e relações batem com as colunas, incluindo as colunas criadas por métodos auxiliares e laços (procedência no transporte, dias da semana nos calendários, tabelas de métricas de anúncios).
- Os 3 `upsert` têm índice único nas colunas de conflito.
- Não há `enum`, `fullText`, índice espacial nem funções do MySQL no esquema; `->after()` é ignorado sem erro no PostgreSQL.
- Nenhuma semente grava `id` à mão, então não há sequência desalinhada.
- Os `GROUP BY` com apelido (audiência da rádio) são aceitos pelo PostgreSQL.
- O único `catch (QueryException)` dentro de transação relança a exceção, então a transação é desfeita corretamente.
- Comparar booleano com parâmetro inteiro funciona: testado com PDO no PostgreSQL 16.

## O que esta auditoria não cobre

- **Execução real das migrações.** Depende do `composer install`, e repo.packagist.org está bloqueado neste ambiente. Assim que for liberado: `php artisan migrate:fresh --seed` no PostgreSQL e depois `php artisan test`.
- Desempenho (planos de consulta e índices para volume real).
- Tamanhos de texto vindos de formulários. Onde a validação aceita mais caracteres que a coluna, o código corta ou normaliza antes de gravar (campanha da rádio, Instagram, CNPJ, placa). Mesmo assim, vale observar os logs nos primeiros dias.
