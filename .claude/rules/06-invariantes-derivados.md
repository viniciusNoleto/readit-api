---
paths:
  - "app/Actions/**"
  - "app/Base/Graph/**"
  - "app/Models/**"
  - "app/Jobs/**"
  - "tests/Pest.php"
---

# 06. Invariantes derivados, cópias e idempotência

No projeto de origem esta rule era a auditoria do estoque (ledger de movimentações). O Readit não tem saldo, mas tem o mesmo problema em outra forma: **números e cópias guardados ao lado do dado de verdade** (contadores e caminhos na árvore, trechos e nomes copiados nas notificações). Os princípios são os mesmos: um escritor só, na mesma transação, e uma conferência automática depois de todo teste.

## Regras

### 6.1 Todo valor derivado tem um escritor só, na mesma transação

- Contadores e cópias da árvore (`Topic.comments_count`, `Node.replies_count`, `Topic.last_activity_at`, `Comment.path`, `depth`, `topic_id`, `book_id`) são escritos **só** por `CreateCommentAction`, na mesma transação do grafo que cria o nó. Outra operação que mude a estrutura (mover, excluir de verdade) precisa atualizar os mesmos valores, na mesma transação, ou ser recusada.
- Incremento sempre como `SET n.x = n.x + 1` (dependência direta: o Cypher trava o nó antes de ler). Nunca ler o valor numa consulta e gravar `x + 1` em outra: perde incremento sob concorrência.
- Valor que nunca muda depois de escrito (o caminho de um nó numa árvore que não muda de forma) pode ser copiado; diga no docblock **por que** ele não muda.

### 6.2 Garantir por estrutura, não por memória

Duas redes, e o README diz o alcance de cada uma:

1. **Estática (heurística).** `ArchitectureTest` falha quando aparece Cypher com cláusula de escrita (`CREATE`, `SET`, `MERGE`, `DELETE`, `REMOVE`) fora de uma Action que usa `$this->graph->transaction(`. Pega o esquecimento comum; **não prova** que a Action atualiza todos os derivados.
2. **Dinâmica (comportamento).** Depois de **cada** teste de Feature e de Concurrency (`afterEach` global no `Pest.php`), `graphTreeViolations()` recalcula cada derivado a partir da estrutura real (filhos por nó, comentários por tópico, aresta do pai, caminho do pai + o pai, cópias do tópico) e falha se algo diverge. Um teste dedicado prova que a conferência detecta (altera um contador por fora, espera a violação, desfaz).

A rede estática barra no review; a dinâmica é a garantia. Derivado novo entra **nas duas**.

```php
// tests/Pest.php (trecho)
MATCH (n:Node) WHERE n.replies_count <> COUNT { (:Comment)-[:REPLIES_TO]->(n) }
RETURN n.id AS id, 'replies_count' AS problem
```

A conferência ignora banco indisponível de propósito (teste de falha com o Neo4j fora do ar): `catch (Throwable) { return []; }`. Por isso o teste que prova a detecção é obrigatório.

### 6.3 Remoção lógica quando a estrutura depende do registro

Comentário removido **não** sai da árvore: perde o texto e o autor na resposta (`deleted_at`), e as respostas a ele continuam penduradas. Excluir o nó obrigaria a decidir o destino dos filhos e recalcular contadores e caminhos de uma subárvore inteira. Os contadores contam nós, então a remoção lógica não os altera.

### 6.4 Snapshot legível em registro que vive em outro banco

A notificação (Postgres) aponta para um comentário (Neo4j) por id, sem FK possível. Ela guarda uma **cópia** do que a lista precisa mostrar (nome de quem comentou, título do tópico, trecho), para a lista não depender do grafo nem quebrar se o comentário for removido. Mesma regra do histórico no projeto de origem: id + cópia legível.

### 6.5 Fan-out idempotente

Operação que gera N registros a partir de um evento (notificações de um comentário) roda na fila e pode rodar de novo (retry do job). Ela é idempotente **pelo banco**: índice único (`user_id, comment_id`) + `INSERT … ON CONFLICT DO NOTHING RETURNING id`, e só as linhas que entraram agora disparam efeito externo (broadcast). Teste: rodar a Action de novo cria zero e não reenvia.

### 6.6 Autor explícito

A Action recebe o autor como parâmetro (`handle($dto, User $author)`), nunca lê `Auth::user()`: fica utilizável por comando, seeder (`DemoSeeder`), fila e teste.

## Por quê

Derivado guardado é cache sem expiração: se um caminho de código esquece de atualizar, o número fica errado para sempre e ninguém percebe (a tela mostra "3 respostas" e abre 4). Escritor único, mesma transação e uma conferência que roda em todo teste transformam "lembrar de atualizar" em falha de teste.

## Checklist

- [ ] Derivado novo: escrito só pela Action dona, na mesma transação, com `SET n.x = n.x + 1` quando é contador.
- [ ] Derivado novo conferido em `graphTreeViolations()`; o teste de detecção continua passando.
- [ ] Nenhuma escrita em Cypher fora de Action com `Graph::transaction` (teste de arquitetura).
- [ ] Remoção que afeta estrutura é lógica, ou atualiza todos os derivados da subárvore.
- [ ] Registro que aponta para o outro banco guarda id + cópia legível.
- [ ] Fan-out idempotente pelo banco, com teste de repetição.
