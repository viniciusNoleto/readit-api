<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\Review\CreateReviewAction;
use App\Actions\Catalog\Review\DeleteReviewAction;
use App\Actions\Catalog\Review\UpdateReviewAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Catalog\SaveReviewDTO;
use App\Data\Common\ListPageDTO;
use App\Http\Requests\Review\SaveReviewRequest;
use App\Http\Resources\Catalog\ReviewResource;
use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Queries\Catalog\ListReviewsQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Avaliações: nota 1..5 e texto opcional, uma por usuário e livro. Listagem pública; escrever exige sessão.
 */
class ReviewController extends BaseController {

    /**
     * Avaliações de um livro (404 se o livro não existe).
     *
     * @param Request $request
     * @param ListReviewsQuery $query
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function index(Request $request, ListReviewsQuery $query, string $book_id): JsonResponse|Response {
        try {
            $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');
            $paginator = $query->get(ListPageDTO::fromRequest($request), book_id: $book->id);

            return self::successResponse(
                data: self::paginated($paginator, ReviewResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reviews.fetch_error');
        }
    }

    /**
     * A avaliação do usuário logado para o livro (404 se ainda não avaliou).
     *
     * @param Request $request
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function mine(Request $request, string $book_id): JsonResponse|Response {
        try {
            $review = Review::query()->with(Review::RESPONSE_RELATIONS)
                ->where('user_id', $request->user()->id)
                ->where('book_id', parse_id($book_id) ?? 0)
                ->first() ?? throw new ModelNotFoundException('messages.reviews.not_found');

            return self::successResponse(data: ReviewResource::make($review));
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reviews.fetch_error');
        }
    }

    /**
     * Só quem pôs o livro em "lido" na estante avalia (422); segunda avaliação → 409.
     *
     * @param SaveReviewRequest $request
     * @param CreateReviewAction $action
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function store(SaveReviewRequest $request, CreateReviewAction $action, string $book_id): JsonResponse|Response {
        try {
            return self::successResponse(
                data: ReviewResource::make($action->handle($book_id, SaveReviewDTO::fromRequest($request), $request->user())),
                message: 'messages.reviews.created',
                status_code: 201
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reviews.create_error');
        }
    }

    /**
     * Só o autor edita (403).
     *
     * @param SaveReviewRequest $request
     * @param UpdateReviewAction $action
     * @param string $review_id
     * @return JsonResponse|Response
     */
    public function update(SaveReviewRequest $request, UpdateReviewAction $action, string $review_id): JsonResponse|Response {
        try {
            return self::successResponse(
                data: ReviewResource::make($action->handle($review_id, SaveReviewDTO::fromRequest($request), $request->user())),
                message: 'messages.reviews.updated'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reviews.update_error');
        }
    }

    /**
     * Autor ou admin exclui (403).
     *
     * @param Request $request
     * @param DeleteReviewAction $action
     * @param string $review_id
     * @return JsonResponse|Response
     */
    public function destroy(Request $request, DeleteReviewAction $action, string $review_id): JsonResponse|Response {
        try {
            $action->handle($review_id, $request->user());

            return self::successResponse(message: 'messages.reviews.deleted');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.reviews.delete_error');
        }
    }
}
