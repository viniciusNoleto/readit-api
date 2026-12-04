<?php

namespace App\Actions\Reading\BookNote;

use App\Data\Reading\SaveBookNoteDTO;
use App\Models\Catalog\Book;
use App\Models\Reading\BookNote;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SaveBookNoteAction {

    /**
     * Grava o texto inteiro das anotações do leitor sobre o livro (substitui o anterior; `ON CONFLICT DO UPDATE`
     * no índice único). Texto `null` apaga as anotações. Livro inexistente, ou excluído enquanto isso → 404.
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @param SaveBookNoteDTO $dto
     * @param User $user dono das anotações
     * @return BookNote|null as anotações gravadas, ou `null` se apagadas
     * @throws Throwable
     */
    public function handle(mixed $book_id, SaveBookNoteDTO $dto, User $user): ?BookNote {
        $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');
        $owner = ['user_id' => $user->id, 'book_id' => $book->id];

        if ($dto->body === null) {
            DB::transaction(fn() => BookNote::query()->where($owner)->delete(), attempts: config('database.transaction_attempts'));

            return null;
        }

        try {
            DB::transaction(fn() => BookNote::query()->upsert(
                [[...$owner, 'body' => $dto->body]],
                uniqueBy: ['user_id', 'book_id'],
                update: ['body', 'updated_at'],
            ), attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_foreign_key_violation($exception)) {
                throw new ModelNotFoundException('messages.books.not_found');
            }

            throw $exception;
        }

        return BookNote::query()->where($owner)->firstOrFail();
    }
}
