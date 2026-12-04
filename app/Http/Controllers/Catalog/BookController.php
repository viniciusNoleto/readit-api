<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\Book\CreateBookAction;
use App\Actions\Catalog\Book\DeleteBookAction;
use App\Actions\Catalog\Book\UpdateBookAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Catalog\ListBooksDTO;
use App\Data\Catalog\SaveBookDTO;
use App\Data\Common\PopularDTO;
use App\Http\Requests\Book\SaveBookRequest;
use App\Http\Resources\Catalog\BookResource;
use App\Http\Resources\Catalog\PopularBookResource;
use App\Queries\Catalog\GetBookQuery;
use App\Queries\Catalog\ListBooksQuery;
use App\Queries\Catalog\PopularBooksQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Catálogo: leituras públicas; qualquer usuário logado adiciona livros; editar e excluir é da moderação (admin).
 */
class BookController extends BaseController {

    /**
     * Catálogo paginado, com busca e ordem.
     *
     * @param Request $request
     * @param ListBooksQuery $query
     * @return JsonResponse|Response
     */
    public function index(Request $request, ListBooksQuery $query): JsonResponse|Response {
        try {
            $dto = ListBooksDTO::fromRequest($request);
            $paginator = $query->get($dto);

            return self::successResponse(
                data: self::paginated($paginator, BookResource::class)
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.books.fetch_error');
        }
    }

    /**
     * Mais populares na janela (`period`).
     *
     * @param Request $request
     * @param PopularBooksQuery $query
     * @return JsonResponse|Response
     */
    public function popular(Request $request, PopularBooksQuery $query): JsonResponse|Response {
        try {
            return self::successResponse(
                data: PopularBookResource::collection($query->get(PopularDTO::fromRequest($request)))
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.books.fetch_error');
        }
    }

    /**
     * Detalhe do livro, com média, avaliações e tópicos.
     *
     * @param GetBookQuery $query
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function show(GetBookQuery $query, string $book_id): JsonResponse|Response {
        try {
            return self::successResponse(
                data: BookResource::make($query->get($book_id))
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.books.fetch_error');
        }
    }

    /**
     * @param SaveBookRequest $request
     * @param CreateBookAction $action
     * @return JsonResponse|Response
     */
    public function store(SaveBookRequest $request, CreateBookAction $action): JsonResponse|Response {
        try {
            return self::successResponse(
                data: BookResource::make($action->handle(SaveBookDTO::fromRequest($request), $request->user())),
                message: 'messages.books.created',
                status_code: 201
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.books.create_error');
        }
    }

    /**
     * Moderação (admin): substitui todos os campos.
     *
     * @param SaveBookRequest $request
     * @param UpdateBookAction $action
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function update(SaveBookRequest $request, UpdateBookAction $action, string $book_id): JsonResponse|Response {
        try {
            return self::successResponse(
                data: BookResource::make($action->handle($book_id, SaveBookDTO::fromRequest($request))),
                message: 'messages.books.updated'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.books.update_error');
        }
    }

    /**
     * Moderação (admin): só livro sem avaliação e sem tópico (409).
     *
     * @param DeleteBookAction $action
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function destroy(DeleteBookAction $action, string $book_id): JsonResponse|Response {
        try {
            $action->handle($book_id);

            return self::successResponse(message: 'messages.books.deleted');
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.books.delete_error');
        }
    }
}
