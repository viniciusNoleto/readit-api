<?php

namespace App\Http\Controllers\Conversation;

use App\Actions\Conversation\Comment\CreateCommentAction;
use App\Actions\Conversation\Comment\DeleteCommentAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Conversation\CreateCommentDTO;
use App\Http\Requests\Topic\CreateCommentRequest;
use App\Http\Resources\Conversation\CommentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Comentários da árvore de um tópico. A leitura de um comentário fica no `TopicController` (navegação pela árvore).
 */
class CommentController extends BaseController {

    /**
     * Responde a raiz ou qualquer comentário do mesmo tópico (`parent_id`).
     *
     * @param CreateCommentRequest $request
     * @param CreateCommentAction $action
     * @param string $topic_id
     * @return JsonResponse|Response
     */
    public function store(CreateCommentRequest $request, CreateCommentAction $action, string $topic_id): JsonResponse|Response {
        try {
            $topic_id = uuid_or_not_found($topic_id, 'messages.topics.not_found');

            return self::successResponse(
                data: CommentResource::make($action->handle($topic_id, CreateCommentDTO::fromRequest($request), $request->user())),
                message: 'messages.comments.created',
                status_code: 201
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.comments.create_error');
        }
    }

    /**
     * Remoção lógica: o nó fica e as respostas continuam penduradas. Autor ou admin (403).
     *
     * @param Request $request
     * @param DeleteCommentAction $action
     * @param string $topic_id
     * @param string $comment_id
     * @return JsonResponse|Response
     */
    public function destroy(Request $request, DeleteCommentAction $action, string $topic_id, string $comment_id): JsonResponse|Response {
        try {
            $topic_id = uuid_or_not_found($topic_id, 'messages.topics.not_found');
            $comment_id = uuid_or_not_found($comment_id, 'messages.comments.not_found');

            return self::successResponse(
                data: CommentResource::make($action->handle($topic_id, $comment_id, $request->user())),
                message: 'messages.comments.deleted'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.comments.delete_error');
        }
    }
}
