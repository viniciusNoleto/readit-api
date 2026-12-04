<?php

namespace App\Actions\Catalog\Book;

use App\Data\Catalog\SaveBookDTO;
use App\Exceptions\ApiException;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreateBookAction {

    /**
     * Adiciona um livro ao catálogo. Só admin chega aqui (rota no grupo `admin`): o catálogo é curado, como
     * editar e excluir. ISBN repetido → 422 `messages.books.isbn_taken`, decidido pelo
     * índice único.
     *
     * @param SaveBookDTO $dto
     * @param User $author quem cadastrou (fica em `created_by_user_id`)
     * @return Book com `reviews_count` e `rating_average`
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(SaveBookDTO $dto, User $author): Book {
        try {
            $book = DB::transaction(fn() => Book::create([
                ...$dto->toArray(),
                'created_by_user_id' => $author->id,
            ]), attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_unique_violation($exception)) {
                throw new ApiException('messages.books.isbn_taken');
            }

            throw $exception;
        }

        return Book::query()->withRatings()->findOrFail($book->id);
    }
}
