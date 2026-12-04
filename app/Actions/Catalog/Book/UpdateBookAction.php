<?php

namespace App\Actions\Catalog\Book;

use App\Data\Catalog\SaveBookDTO;
use App\Exceptions\ApiException;
use App\Models\Catalog\Book;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class UpdateBookAction {

    /**
     * Edição pela moderação (rota de admin): substitui todos os campos. Os tópicos do livro não mudam
     * (o grafo guarda só o `book_id`; o título é lido do Postgres em cada resposta).
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @param SaveBookDTO $dto
     * @return Book com `reviews_count` e `rating_average`
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(mixed $book_id, SaveBookDTO $dto): Book {
        $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');

        try {
            DB::transaction(fn() => $book->update($dto->toArray()), attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_unique_violation($exception)) {
                throw new ApiException('messages.books.isbn_taken');
            }

            throw $exception;
        }

        return Book::query()->withRatings()->findOrFail($book->id);
    }
}
