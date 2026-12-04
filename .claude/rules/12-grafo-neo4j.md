---
paths:
  - "app/Base/Graph/**"
  - "app/Actions/Conversation/**"
  - "app/Queries/**"
  - "app/Data/Conversation/**"
  - "database/graph/**"
  - "config/graph.php"
  - "tests/**"
---

# 12. Grafo (Neo4j) e consistência entre bancos

## Regras

### 12.1 Um ponto de acesso: `App\Base\Graph\Graph`

- Nenhuma classe fora de `app/Base/Graph` usa o cliente (`Laudis\Neo4j\…`): `ArchitectureTest` confere. Actions e Queries recebem `Graph` por injeção e escrevem o Cypher delas (sem Repository: a consulta e o lock ficam visíveis no caso de uso, como no Eloquent).
- Escrita: `$this->graph->transaction(fn(GraphTransaction $tx) => …)`. Leitura: `$this->graph->read($cypher, $params)`. Schema/manutenção: `statement()`.
- O resultado sai como arrays PHP (`GraphTransaction::rows`): mapas e listas do Cypher viram arrays, nós viram as propriedades. Prefira `RETURN n {.*} AS node` e converta num DTO `final` com `fromGraph(array)`.

### 12.2 Transação e retry são nossos

O cliente repete erro transitório 3 vezes, fixo, sem como desligar. `Graph::transaction` abre uma transação não gerenciada, repete só `TransientError` (classificação, nunca texto) até `graph.transaction_attempts` (`NEO4J_TRANSACTION_ATTEMPTS`) e respeita `withoutTransactionRetries()` nos testes. O que sobra vira 409 no `Response` (`is_graph_transient_failure`). Como no Postgres: o callback não tem efeito externo, porque pode rodar de novo (rule 13).

### 12.3 Parâmetros, nunca concatenação

Todo valor vai como parâmetro (`$id`). Interpolação no texto só de trechos fixos escolhidos no código (o `ORDER BY` de um enum). Id de rota passa por `uuid_or_not_found()` antes de chegar ao Cypher. `ArchitectureTest` procura `{$dto->…}` em Cypher (heurístico).

### 12.4 Modelo da árvore

- Rótulos: `(:Topic:Node)` e `(:Comment:Node)`; o pai de qualquer comentário é achado por `(:Node {id})`, com a constraint única de `Node.id`. Aresta `(:Comment)-[:REPLIES_TO]->(:Node)`, sempre do filho para o pai.
- Ids UUID v7 gerados no PHP (`Str::uuid7()`), não o `elementId` do Neo4j (não é estável entre versões nem entre dump/load).
- Timestamps em texto ISO 8601 UTC de largura fixa (`graph_timestamp()`): ordem alfabética = cronológica, e o índice funciona em `>=` e `ORDER BY`.
- Leitura de árvore: um nível por consulta (`UNWIND $parent_ids … CALL (p) { … LIMIT $limit }`), com profundidade e limite por nó vindos do DTO, nunca "a árvore inteira".

### 12.5 Escritas na mesma conversa são serializadas

Criar a aresta `REPLIES_TO` faz o Neo4j travar o grupo de relacionamentos do pai numa ordem que a aplicação não controla; respostas simultâneas ao mesmo nó fecharam ciclo em todas as execuções do teste. Toda escrita que cria nó ou aresta sob um tópico pega antes `pg_advisory_xact_lock(CreateCommentAction::TOPIC_WRITE_LOCK_SPACE, hashtext(topic_id))` numa transação do Postgres que não trava mais nada (rule 05.7: quem segura o lock não espera outro lock no Postgres). Detalhe e prova em `docs/consistency.md` §2.

### 12.6 Referência entre bancos tem regra de exclusão

Não há FK entre Postgres e Neo4j. Para cada id do Postgres guardado no grafo (hoje: `Topic.book_id`, `author_id`):

- ou a exclusão do registro do Postgres é proibida (usuários não são excluídos);
- ou os dois caminhos travam a mesma linha: quem cria a referência lê com `FOR KEY SHARE` numa transação do Postgres que só fecha **depois** do commit no grafo, e quem exclui trava com `FOR UPDATE` **antes** de contar no grafo (`CreateTopicAction` × `DeleteBookAction`).

Teste de concorrência para cada referência nova, visto falhando sem a trava.

### 12.7 Migrations do grafo

`database/graph/AAAA_MM_DD_NNNNNN_descricao.cypher`, aplicadas por `php artisan graph:migrate` em ordem de nome, registradas em `(:GraphMigration {name})`. Uma instrução por `;` no fim da linha, cada uma idempotente (`IF NOT EXISTS`), porque o Neo4j não mistura schema e dados numa transação e um arquivo pode parar no meio. Podem criar e remover constraints, índices e dados (rule 04.3), sempre de forma idempotente (`IF NOT EXISTS`/`IF EXISTS`); depois da produção, arquivo aplicado não se edita.

### 12.8 Testes contra um Neo4j só de testes

A edição community tem um banco de usuário só: os testes usam **outro servidor** (`NEO4J_TESTING_URI`, container `neo4j-testing`). O `TestCase` troca a URI e recusa rodar se ela for a da aplicação; `resetGraph()` apaga os nós antes de cada teste. Para simular o Neo4j fora do ar: `config(['graph.uri' => 'bolt://127.0.0.1:1'])` + `app(Graph::class)->disconnect()`, e volte no fim.

## Por quê

O grafo é o lugar natural da conversa em árvore (caminho até a raiz, filhos de um nó, profundidade sem limite), mas ele não participa das transações nem das FKs do Postgres. Cada regra acima substitui uma garantia que o Postgres daria de graça: retry controlado, ordem de escrita, integridade referencial e banco de teste isolado.

## Checklist

- [ ] Cypher só via `Graph`, com parâmetros; escrita só em Action dentro de `Graph::transaction`.
- [ ] Nova escrita sob um tópico com o advisory lock do tópico (ou teste de concorrência provando que não precisa).
- [ ] Nova referência Postgres ↔ grafo com regra de exclusão e teste de concorrência.
- [ ] Novo derivado no grafo conferido em `graphTreeViolations()` (rule 06).
- [ ] Mudança de schema idempotente num arquivo `.cypher` (novo, depois da produção).
- [ ] Leitura de árvore com profundidade e limite.
