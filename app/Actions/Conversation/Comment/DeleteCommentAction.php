<?php

namespace App\Actions\Conversation\Comment;

use App\Base\Graph\Graph;
use App\Base\Graph\GraphTransaction;
use App\Data\Conversation\CommentDTO;
use App\Events\Conversation\CommentDeleted;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DeleteCommentAction {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Remove um comentário sem desmontar a árvore: o nó fica (as respostas a ele continuam penduradas),
     * mas perde o texto e passa a sair sem autor (`deleted_at` preenchido). O autor remove o próprio; o
     * admin remove qualquer um (moderação). Outro usuário → 403; já removido → 422.
     * Os contadores (`replies_count`, `comments_count`) contam nós, então não mudam.
     * Depois do commit: `CommentDeleted` nos canais do tópico e do pai (falha ao enfileirar só é logada).
     *
     * @param string $topic_id
     * @param string $comment_id
     * @param User $user quem pede
     * @return CommentDTO o comentário como ficou
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(string $topic_id, string $comment_id, User $user): CommentDTO {
        $comment = $this->graph->transaction(function (GraphTransaction $tx) use ($topic_id, $comment_id, $user) {
            // Trava o nó antes de decidir (o SET pega o lock de escrita; a leitura seguinte vê o último commit).
            $rows = $tx->run(<<<'CYPHER'
                MATCH (c:Comment:Node {id: $id}) WHERE c.topic_id = $topic_id
                SET c.replies_count = c.replies_count
                RETURN c {.*} AS comment
                CYPHER, ['id' => $comment_id, 'topic_id' => $topic_id]);

            if ($rows === []) {
                throw new ModelNotFoundException('messages.comments.not_found');
            }

            $current = $rows[0]['comment'];

            if ((int)$current['author_id'] !== $user->id && !$user->is_admin) {
                throw new ApiException('messages.comments.not_owner', 403);
            }

            if (isset($current['deleted_at'])) {
                throw new ApiException('messages.comments.already_deleted');
            }

            $rows = $tx->run(<<<'CYPHER'
                MATCH (c:Comment:Node {id: $id})
                SET c.deleted_at = $now, c.deleted_by_admin = $by_admin, c.body = null
                RETURN c {.*} AS comment
                CYPHER, ['id' => $comment_id, 'now' => graph_timestamp(), 'by_admin' => (int)$current['author_id'] !== $user->id]);

            return CommentDTO::fromGraph($rows[0]['comment']);
        });

        try {
            CommentDeleted::dispatch($comment);
        } catch (Throwable $exception) {
            Log::error('conversation.comment_side_effects_failed', ['comment_id' => $comment->id, 'exception' => $exception->getMessage()]);
            report($exception);
        }

        return $comment;
    }
}
