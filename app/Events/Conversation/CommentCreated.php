<?php

namespace App\Events\Conversation;

use App\Data\Conversation\CommentDTO;
use App\Http\Resources\Conversation\CommentResource;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Comentário novo, em tempo real (vai para a fila e dela para o Reverb). Canais públicos, como os tópicos:
 * - `nodes.{parent_id}`: quem está com o nó pai aberto vê a resposta chegar (é o canal da tela da conversa);
 * - `topics.{topic_id}`: quem acompanha o tópico inteiro (contadores, outra parte da árvore). O `path`
 *   no payload diz onde o comentário caiu, para o app decidir se ele está na parte da árvore que mostra.
 */
final class CommentCreated implements ShouldBroadcast {

    use Dispatchable;

    public function __construct(public readonly CommentDTO $comment) {
    }

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array {
        return [
            new Channel('nodes.' . $this->comment->parent_id),
            new Channel('topics.' . $this->comment->topic_id),
        ];
    }

    public function broadcastAs(): string {
        return 'comment.created';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array {
        return ['comment' => CommentResource::make($this->comment)->resolve()];
    }
}
