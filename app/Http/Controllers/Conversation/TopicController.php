<?php

namespace App\Http\Controllers\Conversation;

use App\Actions\Conversation\Topic\CreateTopicAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Common\PopularDTO;
use App\Data\Conversation\CreateTopicDTO;
use App\Data\Conversation\ListRepliesDTO;
use App\Data\Conversation\ListTopicsDTO;
use App\Data\Conversation\TreeDTO;
use App\Http\Requests\Topic\CreateTopicRequest;
use App\Http\Resources\Conversation\CommentResource;
use App\Http\Resources\Conversation\PopularTopicResource;
use App\Http\Resources\Conversation\TopicNodeResource;
use App\Http\Resources\Conversation\TopicResource;
use App\Models\Catalog\Book;
use App\Queries\Conversation\GetTopicNodeQuery;
use App\Queries\Conversation\ListRepliesQuery;
use App\Queries\Conversation\ListTopicsQuery;
use App\Queries\Conversation\PopularTopicsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Tópicos e a navegação pela árvore. Leituras públicas; criar exige sessão.
 */
class TopicController extends BaseController {

    /**
     * @param Request $request
     * @param ListTopicsQuery $query
     * @return JsonResponse|Response
     */
    public function index(Request $request, ListTopicsQuery $query): JsonResponse|Response {
        try {
            $dto = ListTopicsDTO::fromRequest($request);
            $paginator = $query->get($dto);

            return self::successResponse(
                data: self::paginated($paginator, TopicResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.fetch_error');
        }
    }

    /**
     * Tópicos de um livro (404 se o livro não existe).
     *
     * @param Request $request
     * @param ListTopicsQuery $query
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function byBook(Request $request, ListTopicsQuery $query, string $book_id): JsonResponse|Response {
        try {
            $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');
            $paginator = $query->get(ListTopicsDTO::fromRequest($request, $book->id));

            return self::successResponse(
                data: self::paginated($paginator, TopicResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.fetch_error');
        }
    }

    /**
     * Mais ativos na janela (`period`).
     *
     * @param Request $request
     * @param PopularTopicsQuery $query
     * @return JsonResponse|Response
     */
    public function popular(Request $request, PopularTopicsQuery $query): JsonResponse|Response {
        try {
            return self::successResponse(
                data: PopularTopicResource::collection($query->get(PopularDTO::fromRequest($request)))
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.fetch_error');
        }
    }

    /**
     * @param CreateTopicRequest $request
     * @param CreateTopicAction $action
     * @return JsonResponse|Response
     */
    public function store(CreateTopicRequest $request, CreateTopicAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: TopicResource::make($action->handle(CreateTopicDTO::fromRequest($request), $request->user())),
                message: 'messages.topics.created',
                status_code: 201
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.create_error');
        }
    }

    /**
     * A raiz do tópico com as primeiras respostas aninhadas (`?depth=&limit=`).
     *
     * @param Request $request
     * @param GetTopicNodeQuery $query
     * @param string $topic_id
     * @return JsonResponse|Response
     */
    public function show(Request $request, GetTopicNodeQuery $query, string $topic_id): JsonResponse|Response {
        try {
            $topic_id = uuid_or_not_found($topic_id, 'messages.topics.not_found');

            return self::successResponse(
                data: TopicNodeResource::make($query->get($topic_id, null, TreeDTO::fromRequest($request)))
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.fetch_error');
        }
    }

    /**
     * Um comentário do tópico como nó aberto: caminho até ele e as respostas abaixo.
     *
     * @param Request $request
     * @param GetTopicNodeQuery $query
     * @param string $topic_id
     * @param string $comment_id
     * @return JsonResponse|Response
     */
    public function showComment(Request $request, GetTopicNodeQuery $query, string $topic_id, string $comment_id): JsonResponse|Response {
        try {
            $topic_id = uuid_or_not_found($topic_id, 'messages.topics.not_found');
            $comment_id = uuid_or_not_found($comment_id, 'messages.comments.not_found');

            return self::successResponse(
                data: TopicNodeResource::make($query->get($topic_id, $comment_id, TreeDTO::fromRequest($request)))
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.fetch_error');
        }
    }

    /**
     * Respostas diretas de um nó, paginadas (`?parent_id=` ausente = respostas ao tópico).
     *
     * @param Request $request
     * @param ListRepliesQuery $query
     * @param string $topic_id
     * @return JsonResponse|Response
     */
    public function replies(Request $request, ListRepliesQuery $query, string $topic_id): JsonResponse|Response {
        try {
            $topic_id = uuid_or_not_found($topic_id, 'messages.topics.not_found');
            $paginator = $query->get($topic_id, ListRepliesDTO::fromRequest($request, $topic_id));

            return self::successResponse(
                data: self::paginated($paginator, CommentResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.topics.fetch_error');
        }
    }
}
