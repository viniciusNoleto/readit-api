---
paths:
  - "app/Events/**"
  - "app/Jobs/**"
  - "app/Actions/Conversation/**"
  - "routes/channels.php"
  - "config/broadcasting.php"
  - "config/reverb.php"
  - "config/queue.php"
---

# 13. Tempo real e fila

## Regras

### 13.1 Efeito externo depois do commit, pela fila

- Evento de broadcast (`ShouldBroadcast`) e job são disparados **depois** que a transação (Postgres ou grafo) retorna, nunca dentro do callback: ele pode rodar de novo no retry, e um evento disparado lá dentro anunciaria algo que foi desfeito. `ArchitectureTest` confere no grafo (heurístico).
- Os dois vão para a fila (`QUEUE_CONNECTION=redis`, container `queue`): a requisição não espera o Reverb nem o fan-out de notificações.
- Se nem enfileirar der certo, o dado **já está gravado**: logue (`conversation.comment_side_effects_failed`, com `report()`) e responda sucesso. Erro aqui faria o cliente repetir e duplicar a escrita. Teste com `failRedis()` (Redis fora do ar) e confira o log.

### 13.2 Canais

- Conversa é pública: `nodes.{id}` (respostas novas a um nó, inclusive a raiz) e `topics.{topic_id}` (o tópico inteiro). O payload leva o recurso completo, com `path`, para o app saber onde o comentário caiu.
- Dado de uma pessoa é privado: `private-users.{id}`, autorizado em `routes/channels.php` (`$user->id === parse_id($id)`) via `POST /api/broadcasting/auth` com o mesmo Bearer (middleware `auth`). Essa rota responde no formato do Pusher, fora do envelope: documente.
- A resposta da tela de um nó diz qual canal assinar (`channel`).
- `broadcastAs()` com nome estável em `recurso.evento` (`comment.created`); mudar o nome quebra o app.

### 13.3 Testes

- Unit/Feature rodam com `BROADCAST_CONNECTION=null` e fila `sync`: o job roda dentro da requisição do teste. Confira o evento com `Event::fake([Evento::class])` + `broadcastOn()`/`broadcastAs()`/`broadcastWith()`, e o job com `Queue::fake()`.
- Autorização de canal: troque `broadcasting.default` para `reverb` com chaves de teste e **registre os canais de novo** (`require base_path('routes/channels.php')`): eles ficam no broadcaster do boot. Confira a assinatura HMAC.
- Ponta a ponta (WebSocket de verdade pelo nginx → Reverb) roda contra a stack local; o README tem o roteiro.

### 13.4 Processos longos são reiniciados no deploy

`queue` e `reverb` mantêm o código em memória (como a própria API, no Octane): o deploy reinicia os dois junto do `php` e do `scheduler`.

## Por quê

Tempo real e notificação são consequências, não a operação: perder um evento é ruim, duplicar um comentário ou anunciar um que não existe é pior. Fila depois do commit, idempotência no fan-out (rule 06.5) e sucesso mesmo quando o efeito falha dão a ordem certa de prioridades.

## Checklist

- [ ] Evento/job disparado fora da transação; falha ao enfileirar logada, resposta de sucesso.
- [ ] Canal público só para dado público; privado com autorização testada (dono passa, outro 403, sem sessão 401).
- [ ] Nome do evento estável; payload pelo Resource.
- [ ] Processo longo novo reiniciado no `scripts/deploy.sh`.
