<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Canais de tempo real (Reverb). Os de conversa são públicos, como os tópicos: `topics.{topic_id}` e
| `nodes.{node_id}` não passam por aqui. Só o canal das notificações é privado: cada usuário assina o seu
| (`private-users.{id}`) via `POST /api/broadcasting/auth` com o Bearer.
*/

Broadcast::channel('users.{user_id}', fn(User $user, string $user_id) => $user->id === parse_id($user_id));
