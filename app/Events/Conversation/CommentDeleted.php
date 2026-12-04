<?php

namespace App\Events\Conversation;

use App\Data\Conversation\CommentDTO;
use App\Http\Resources\Conversation\CommentResource;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Comentário removido (o nó fica, sem texto nem autor). Mesmos canais do `CommentCreated`, e também o
 * canal do próprio nó: quem está com ele aberto vê que foi removido.
 */
final class CommentDeleted implements ShouldBroadcast {

    use Dispatchable;

    public function __construct(public readonly CommentDTO $comment) {
    }

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array {
        return [
            new Channel('nodes.' . $this->comment->parent_id),
            new Channel('nodes.' . $this->comment->id),
            new Channel('topics.' . $this->comment->topic_id),
        ];
    }

    public function broadcastAs(): string {
        return 'comment.deleted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array {
        return ['comment' => CommentResource::make($this->comment)->resolve()];
    }
}
