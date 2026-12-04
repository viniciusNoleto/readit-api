<?php

namespace App\Http\Controllers\Reading;

use App\Actions\Reading\BookNote\SaveBookNoteAction;
use App\Base\Http\Controllers\BaseController;
use App\Data\Reading\SaveBookNoteDTO;
use App\Http\Requests\BookNote\SaveBookNoteRequest;
use App\Http\Resources\Reading\BookNoteResource;
use App\Models\Reading\BookNote;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Anotações pessoais do leitor sobre um livro: privadas, só o próprio leitor lê e escreve.
 */
class BookNoteController extends BaseController {

    /**
     * As anotações do usuário logado sobre o livro (404 se ainda não escreveu nada).
     *
     * @param Request $request
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function show(Request $request, string $book_id): JsonResponse|Response {
        try {
            $note = BookNote::query()
                ->where('user_id', $request->user()->id)
                ->where('book_id', parse_id($book_id) ?? 0)
                ->first() ?? throw new ModelNotFoundException('messages.book_notes.not_found');

            return self::successResponse(data: BookNoteResource::make($note));
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.book_notes.fetch_error');
        }
    }

    /**
     * Substitui o texto inteiro; vazio apaga (`data: null`).
     *
     * @param SaveBookNoteRequest $request
     * @param SaveBookNoteAction $action
     * @param string $book_id
     * @return JsonResponse|Response
     */
    public function update(SaveBookNoteRequest $request, SaveBookNoteAction $action, string $book_id): JsonResponse|Response {
        try {
            $note = $action->handle($book_id, SaveBookNoteDTO::fromRequest($request), $request->user());

            return self::successResponse(
                data: $note ? BookNoteResource::make($note) : null,
                message: 'messages.book_notes.saved'
            );
        } catch (Throwable $exception) {
            return self::returnError($exception, 'messages.book_notes.save_error');
        }
    }
}
