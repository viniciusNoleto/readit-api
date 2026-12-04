# Readit API — instruções para agentes

API REST do Readit, uma rede social de livros: catálogo, avaliações, perfis e conversas em árvore com notificações e tempo real. **Laravel 13** (PHP 8.5) no **Octane (RoadRunner)** + **PostgreSQL 16** (usuários, sessões, livros, avaliações, notificações, `failed_jobs`) + **Neo4j** (tópicos e a árvore de comentários) + **Redis** (fila, cache, rate limit, locks de cache) + **Laravel Reverb** (WebSocket). O app (cliente) é um projeto à parte, ainda por vir: o contrato JSON daqui é o que ele vai consumir.

O README é a documentação para pessoas (contrato, garantias e que teste prova cada uma, deploy) e [`docs/consistency.md`](docs/consistency.md) explica a consistência entre os dois bancos e as travas, com os cenários de corrida; este arquivo é o resumo das convenções para quem escreve código aqui. Em caso de divergência, o comportamento descrito no README e provado pelos testes vale; corrija o texto que estiver errado.

Os padrões vêm do projeto irmão `white-label-stock-api` (mesma arquitetura, mesmo envelope, mesmas regras de qualidade e operação), adaptados ao domínio e ao segundo banco.

**Rules detalhadas** (regra, porquê, modelo de código e checklist) em [`.claude/rules/`](.claude/rules/README.md); o Claude Code carrega cada uma quando a tarefa toca os arquivos do `paths:` dela. Outros agentes: abram o arquivo do assunto antes de mexer.

| Rule | Quando abrir |
|---|---|
| [01 Arquitetura](.claude/rules/01-arquitetura-em-camadas.md) | camada nova, Controller/Action/Query/Resource |
| [02 Respostas e erros](.claude/rules/02-respostas-e-erros.md) | status, mensagem, exceção |
| [03 Validação e dados](.claude/rules/03-validacao-e-dados.md) | FormRequest, DTO, ids (inteiro e UUID), busca |
| [04 Banco e migrations](.claude/rules/04-banco-e-migrations.md) | migration (Postgres e grafo), constraint, SQLSTATE |
| [05 Concorrência](.claude/rules/05-concorrencia-e-transacoes.md) | transação, lock, retry (com [`docs/consistency.md`](docs/consistency.md)) |
| [06 Invariantes derivados](.claude/rules/06-invariantes-derivados.md) | contadores e cópias no grafo, snapshot, idempotência |
| [07 Autenticação](.claude/rules/07-autenticacao-e-seguranca.md) | tokens, senha, rate limit, permissões |
| [08 Testes](.claude/rules/08-testes.md) | todo teste novo |
| [09 Qualidade e CI](.claude/rules/09-qualidade-e-ci.md) | CI, Dockerfile, ferramentas |
| [10 Operação](.claude/rules/10-operacao-e-deploy.md) | Makefile, `scripts/`, deploy, logs |
| [11 Documentação](.claude/rules/11-documentacao.md) | README, AGENTS.md, `docs/` |
| [12 Grafo (Neo4j)](.claude/rules/12-grafo-neo4j.md) | Cypher, `Graph`, árvore, referência entre bancos |
| [13 Tempo real e fila](.claude/rules/13-tempo-real-e-fila.md) | eventos, canais, jobs, notificações |

PHP/Composer só existem nos containers: rode tudo com `make` (ou `docker compose -f docker-compose.local.yml exec php …`). A API roda no Octane: o código fica em memória nos workers, então depois de editar rode `make reload`.

## Camadas (Actions + DTOs, sem Repository)

```
routes/api.php → Controller → FormRequest → DTO → Action → Model (Eloquent) / Graph (Cypher)
                        ↓                 (leituras: Eloquent direto ou Query)
                  Resource + Response::successResponse / returnError
```

| Camada | Onde | Regras |
|---|---|---|
| Controller | `app/Http/Controllers/{Domínio}/` | Estende `BaseController`. Actions/Queries injetadas no método. Retorno nativo `: JsonResponse|Response`. Corpo em `try { return self::successResponse(...) } catch (Throwable $e) { return self::returnError($e, 'messages.{recurso}.{ação}_error'); }`. Só monta o DTO, chama a Action/Query e devolve o Resource. Id de nó do grafo na rota passa por `uuid_or_not_found()` (inválido → 404). |
| FormRequest | `app/Http/Requests/{Recurso}/` | Estende `BaseRequest`. `messages()` devolve **chaves** de `lang/*/messages.php`. Texto só de espaços vira `null` em `prepareForValidation` (falha como obrigatório). |
| DTO | `app/Data/{Domínio}/` | `Spatie\LaravelData\Data` com `fromRequest()` lendo `validated()`; normaliza (trim, lowercase, ISBN só dígitos, clamp de paginação). Leituras do grafo viram DTOs `final` com `fromGraph(array)` (`TopicDTO`, `CommentDTO`). |
| Action | `app/Actions/{Domínio}/{Recurso}/{Verbo}{Recurso}Action.php` | `final`, um `handle()`, sem `Request`/`Response`. Transações: `DB::transaction(…, attempts: config('database.transaction_attempts'))` e `$this->graph->transaction(…)` (tentativas em `graph.transaction_attempts`). Eventos e jobs **depois** da transação. |
| Query | `app/Queries/{Domínio}/` | Leitura complexa ou de dois bancos. `final`, sufixo `Query`, método `get()`. Nunca escreve (nem no grafo). |
| Model | `app/Models/{Domínio}/` | `$table`, `$fillable`, `casts()`, relações tipadas, scopes com `#[Scope]`. `FindsOrFailsByKey` para id da rota. |
| Resource | `app/Http/Resources/{Domínio}/` | Shape exato do JSON. Recursos de grafo recebem DTO (`@property TopicDTO $resource`). |
| Enum | `app/Enum/{Domínio}/{Nome}Enum.php` | Todo conjunto fixo (ordenação, período, tipo de notificação). |
| Graph | `app/Base/Graph/` | **Único** acesso ao Neo4j (`ArchitectureTest`): `Graph::transaction`, `read`, `statement`; linhas como arrays PHP. |
| Helpers | `app/Base/Helpers/*.php` | `api_message`, `parse_id`, `parse_uuid`, `uuid_or_not_found`, `graph_timestamp`, `is_graph_transient_failure`, `escape_like`, `is_unique_violation`, `is_foreign_key_violation`, `is_concurrency_failure`, `hash_token`. |

## Domínio

- **Livro** (`books`, Postgres): catálogo curado, só admin adiciona, edita e exclui (grupo `admin` → 403). ISBN só com dígitos (e o `X` do ISBN-10), único. Excluir: com avaliação → 409 (FK restrict); com tópico no grafo → 409 (`DeleteBookAction`, ver travas).
- **Avaliação** (`reviews`): nota 1..5 + texto opcional, **uma por usuário e livro** (índice único → 409). Só avalia quem pôs o livro em "lido" na estante (422 `reviews.not_read`; a prateleira é lida `FOR SHARE` na transação); sair de "lido" depois não apaga a avaliação. Não é conversa: sem comentários. Só o autor edita; autor ou admin exclui. O perfil (`GET /api/users/{id}`) e `GET /api/users/{id}/reviews` mostram tudo o que o usuário avaliou. Média sempre em texto com duas casas (`ROUND(AVG(rating)::numeric, 2)::text`), nunca float.
- **Estante** (`shelf_items`): cada livro numa prateleira só por leitor (`reading`, `want_to_read`, `read`; índice único, upsert), pública no perfil (`GET /api/users/{id}/shelf?status=`). Registrar leitura no diário põe o livro em `reading` na mesma transação, exceto se já está em `read`. **Anotações** (`book_notes`): bloco de notas privado por leitor e livro (`GET|PUT /api/books/{id}/note`; vazio apaga). Livro excluído leva os dois (cascade).
- **Tópico** (`(:Topic:Node)`, Neo4j): raiz pública de uma conversa, opcionalmente sobre um livro (`book_id`). **Comentário** (`(:Comment:Node)-[:REPLIES_TO]->(pai)`): responde a raiz ou qualquer outro comentário do mesmo tópico, sem limite de profundidade. Remoção é lógica (`deleted_at`, sem texto nem autor na resposta): o nó fica e as respostas continuam penduradas. Ids de tópico e comentário são UUID v7 (texto), não inteiros. Timestamps no grafo: `graph_timestamp()` (ISO 8601 UTC, largura fixa: ordem de texto = ordem de tempo).
- Propriedades derivadas no grafo (`comments_count`, `replies_count`, `last_activity_at`, `path`, `depth`, cópias de `topic_id`/`book_id`) só são escritas por `CreateCommentAction`. Toda escrita no grafo é de Action dentro de `$this->graph->transaction(` (`ArchitectureTest`, heurístico); `graphTreeViolations()` depois de **todo** teste de Feature e Concurrency confere a árvore inteira (dinâmico).
- **Populares**: livros = avaliações (Postgres) + tópicos + comentários (Neo4j) na janela `period` (7, 30, 90 dias); tópicos = comentários não removidos na janela, em qualquer profundidade. Sem atividade na janela, não entra.
- **Notificações** (`notifications`, Postgres): comentário novo notifica o autor do pai (`topic_reply` ou `comment_reply`) e os autores dos irmãos (`sibling_comment`), uma por pessoa, nunca o próprio autor, sem contar comentários removidos. Geradas por `NotifyCommentParticipantsJob` (fila), idempotentes (`ON CONFLICT (user_id, comment_id) DO NOTHING`), com cópia legível (autor, título do tópico, trecho).
- **Tempo real** (Reverb): `comment.created`/`comment.deleted` nos canais públicos `nodes.{id do pai}` e `topics.{topic_id}`; `notification.created` no canal privado `private-users.{id}` (assinatura em `POST /api/broadcasting/auth` com o Bearer). A tela de um nó (`GET /api/topics/{id}` e `…/comments/{comment_id}`) devolve `channel` = o canal a assinar.

## Travas (detalhe em [`docs/consistency.md`](docs/consistency.md))

- **Comentário**: `CreateCommentAction` pega `pg_advisory_xact_lock(TOPIC_WRITE_LOCK_SPACE, hashtext(topic_id))` numa transação do Postgres antes de escrever no grafo: uma escrita por tópico por vez. Sem isso, respostas simultâneas ao mesmo nó davam `DeadlockDetected` no Neo4j (lock do nó × lock do grupo de relacionamentos ao criar a aresta) em toda execução do teste. Contadores com `SET n.x = n.x + 1` (o Cypher trava antes de ler). Nova escrita que cria nó/aresta sob um tópico pega o mesmo lock.
- **Tópico × exclusão de livro**: `CreateTopicAction` lê o livro com `FOR KEY SHARE` (`Book::lockedAgainstDeletion()`) numa transação do Postgres que só fecha depois do commit no grafo; `DeleteBookAction` trava o livro com `FOR UPDATE` **antes** de contar os tópicos. Uma espera a outra: nunca fica tópico apontando para livro excluído.
- Retry: Postgres por SQLSTATE (`ConcurrencyErrorDetector`: 40P01, 40001; 55P03 não). Neo4j por classificação `TransientError` (`Graph::transaction`, nossa, não a do cliente). O que sobra → 409 `messages.concurrency_conflict`. Retry só na transação de nível 1 do Postgres: em Feature (dentro do `RefreshDatabase`) não há retry do Postgres.
- O callback de transação não dispara evento, job nem HTTP: pode rodar de novo. Falha ao enfileirar depois do commit é logada e a resposta segue 201 (o comentário já existe; um erro faria o app repetir e duplicar).

## Octane (um worker, muitos usuários)

O worker sobe o Laravel uma vez e atende requisição atrás de requisição, cada uma num clone da aplicação. Sobrevive entre requisições: estado estático, objeto resolvido no boot e conexão (Postgres, pool Bolt, Redis). Detalhe e provas no README (Octane).

- **Nunca** propriedade estática com dado de requisição ou usuário em `app/` (`ArchitectureTest`; exceção com motivo na lista do teste). Estado de requisição vai em binding `scoped` ou no próprio objeto; singleton novo não guarda usuário, request nem resultado de consulta.
- **Nunca** estado de sessão na conexão do Postgres: advisory lock só `_xact_`, `SET LOCAL`, nada de `set_config(…, false)` (`ArchitectureTest`). Transação só por `DB::transaction` (sempre fecha); `RollBackLeakedTransactions` derruba a conexão que ficou em transação e loga `octane.leaked_transaction` (bug a corrigir).
- `Context` (`request_id`, `user_id`) zerado no começo de toda requisição (`FlushRequestContext`); rota pública **não** lê `$request->user()` sem decidir isso de propósito (o teste do guard em `tests/Octane` cobre).
- `config/octane.php` › `warm` só com os padrões do Octane; listener novo de limpeza entra em `RequestReceived` e/ou `OperationTerminated`. Arquivo novo em `public/` só é servido pelo RoadRunner se a extensão estiver no `allow` do `.rr.yaml`.
- Teste de isolamento: `octaneWorker()` (tests/Pest.php) passa requisições pelo `Worker` real do Octane; rota de sonda com `$octane->route()`.

## Respostas (`App\Base\Traits\Response`)

- Envelope sempre `{ success, message, data }`; `message` = `api_message($key)` → `{ "pt-br", "es-mx", "en-us" }`. Mensagem nova entra nos **três** `lang/{pt_BR,es_MX,en}/messages.php` (`HelpersTest` confere que as chaves batem).
- Erros com `data: null`. Regra de negócio: `throw new ApiException('messages.x.y', $status, $replace)`.
- Status: 400 JSON malformado · 401 sem sessão · 403 sem permissão (admin, dono da avaliação/comentário, canal privado de outro) · 404 não encontrado (id inválido também, inteiro ou UUID) · 409 em uso, duplicado (avaliação, e-mail) ou conflito de concorrência · 422 validação/regra · 429 rate limit · 500 inesperado (`returnError($e, 'messages.…_error')`) · 503 manutenção.
- Exceção única ao envelope: `POST /api/broadcasting/auth` responde no formato do protocolo Pusher (`{ "auth": "…" }`).
- Toda resposta leva `X-Request-Id`. JSON snake_case; ids do Postgres `number`, ids do grafo UUID `string`.

## Sessão e permissões

- Tokens opacos (`generate_opaque_token`), só o `hash_token` no banco. Login, cadastro e refresh devolvem a sessão no corpo (`SessionResource`). Rotação do refresh com detecção de reuso e dedupe de 10 s (`RefreshSessionAction`), rotação + access token na mesma transação.
- Cadastro público (`POST /api/auth/register`) **cria a conta direto** (sem confirmação, decisão de produto por ora) e devolve a sessão; e-mail repetido → 409 (`throttle:register`). Nunca cria admin.
- Leituras são públicas (catálogo, avaliações, perfis, tópicos). Escritas exigem `auth`; as de conteúdo têm `throttle:writes` (por hash do token e por IP). `users.is_admin` modera: cria/edita/exclui livros (grupo `admin` → 403), exclui avaliação e comentário de qualquer um.
- **Conta admin**: criada na instalação (`make install`/`install-production` param sem `SEED_ADMIN_*`; `AdminUserSeeder` → `CreateAdminUserAction`, idempotente). `is_admin` fica **fora** do `$fillable` e só `CreateAdminUserAction` o escreve (`forceFill`; `ArchitectureTest`); nenhum endpoint recebe a coluna. Conta comum com o e-mail do admin é recusada, nunca promovida.
- Senha: toda troca passa por `SetUserPasswordAction` (grava e apaga todos os tokens). `php artisan user:reset-password {email}` no servidor.

## Migrations

- Postgres: qualquer mudança (criar, alterar, renomear, remover), com os dados migrados na mesma migration e `down()` funcional; `CHECK` com valores escritos na migration; FK nova ganha índice. Antes da primeira instalação em produção, as migrations são reescritas para o schema atual ser a estrutura inicial; depois, migration executada não se edita (vira migration nova).
- Neo4j: `database/graph/*.cypher`, aplicadas por `php artisan graph:migrate` (no `make migrate` e no deploy), registradas em `(:GraphMigration)`. Toda instrução idempotente (`IF NOT EXISTS`/`IF EXISTS`); depois da produção, arquivo novo para cada mudança.

## Qualidade

- `make ci` = Pint + Larastan (nível 5, sem baseline) + `composer audit` + Pest. CI (`.github/workflows/ci.yml`) roda os testes **dentro da imagem de produção** com Postgres e Neo4j de serviço, cobertura mínima de 95%.
- `Model::preventLazyLoading()` fora de produção.
- Versões fixas (imagens por tag exata, Actions por SHA, `composer.lock`); quem atualiza é o Dependabot.

## Operação

- Containers: `nginx` (proxy para o Octane; nenhum `.php` servido como arquivo; também encaminha `/app` e `/apps` para o Reverb), `php` (Octane/RoadRunner na 8000, RPC só no 127.0.0.1), `queue` (`queue:work` no Redis), `reverb`, `scheduler`, `pgsql`, `neo4j`, `redis` (AOF, `noeviction`, `REDIS_PASSWORD` obrigatória) (+ `neo4j-testing` só no local).
- Redis: banco 0 = fila (`QUEUE_CONNECTION=redis`), banco 1 = cache/rate limit/lock do refresh (`CACHE_STORE=redis`); job que esgotou as tentativas vai para `failed_jobs` no Postgres.
- `make deploy`: manutenção → código → build → composer → `migrate` + `graph:migrate` → caches → restart de `php scheduler queue reverb` (o `composer install` roda num container avulso, antes do `up`: o `php` não sobe sem `vendor/`) → no ar → tag `deploy-*` enviada ao remoto.
- **Backup adiado**: não há `make backup`/`restore` por ora; o rollback é só de código (`make deploy REF=<tag>`).
- Logs com `request_id` e `user_id`; produção em JSON no stderr; alerta por webhook (`LOG_SLACK_WEBHOOK_URL`).

## Testes (Pest)

- `tests/Feature/**`: Postgres `${DB_DATABASE}_testing` com `RefreshDatabase` e o Neo4j de `NEO4J_TESTING_URI`, **apagado antes de cada teste** (`resetGraph()`; o `TestCase` recusa rodar se a URI de teste for a da aplicação). `graphTreeViolations()` precisa voltar vazio depois de cada teste.
- Helpers (`tests/Pest.php`): `accessToken()`, `failTable()`, `createTopic()`, `reply()` (pelos endpoints, limpando o token do cliente de teste depois), `runConcurrently()`, `withoutTransactionRetries()` (Postgres **e** grafo com 1 tentativa).
- `tests/Concurrency/**`: processos reais (fork), `DatabaseTruncation`, sem retry. Garantia nova de lock ganha teste aqui e é vista falhando sem a proteção.
- Redis fora do ar num teste: `failRedis()` (porta sem servidor; vale só para o teste). A suíte usa `CACHE_STORE=array` e fila `sync`; quem fala com o Redis de verdade (`/up`, fila no Redis) usa os bancos 14 e 15 (`phpunit.xml`), nunca os do dev.
- Neo4j fora do ar num teste: `config(['graph.uri' => 'bolt://127.0.0.1:1'])` + `app(Graph::class)->disconnect()`, e volte para `graph.testing_uri` no fim.
- `tests/Octane/**`: requisições de usuários diferentes pelo mesmo worker do Octane (`octaneWorker()`), `DatabaseTruncation` (o worker é outra aplicação, com conexão própria).
- `tests/Unit/ArchitectureTest.php`: Actions `final` e sem HTTP, `attempts` em toda `DB::transaction`, cliente Neo4j só em `App\Base\Graph`, escrita em Cypher só em Action com `Graph::transaction`, evento/job fora da transação do grafo, sem dados do request interpolados no Cypher, sem propriedade estática nem estado de sessão do Postgres (Octane).
- Todo endpoint/regra nova com teste. Rodar: `make test`.
