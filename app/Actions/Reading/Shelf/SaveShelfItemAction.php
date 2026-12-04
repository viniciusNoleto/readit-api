<?php

namespace App\Actions\Reading\Shelf;

use App\Data\Reading\SaveShelfItemDTO;
use App\Models\Catalog\Book;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SaveShelfItemAction {

    /**
     * Põe o livro na prateleira pedida, tirando das outras (uma linha por leitor e livro; o índice único decide
     * entre duas requisições simultâneas, `ON CONFLICT DO UPDATE`). Livro inexistente, ou excluído enquanto
     * isso (FK 23503) → 404. A avaliação existente fica, mesmo saindo de "lido".
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @param SaveShelfItemDTO $dto
     * @param User $user dono da estante
     * @return ShelfItem com o livro resumido
     * @throws Throwable
     */
    public function handle(mixed $book_id, SaveShelfItemDTO $dto, User $user): ShelfItem {
        $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');

        try {
            DB::transaction(fn() => ShelfItem::query()->upsert(
                [['user_id' => $user->id, 'book_id' => $book->id, 'status' => $dto->status->value]],
                uniqueBy: ['user_id', 'book_id'],
                update: ['status', 'updated_at'],
            ), attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_foreign_key_violation($exception)) {
                throw new ModelNotFoundException('messages.books.not_found');
            }

            throw $exception;
        }

        return ShelfItem::query()
            ->with(ShelfItem::RESPONSE_RELATIONS)
            ->where('user_id', $user->id)
            ->where('book_id', $book->id)
            ->firstOrFail();
    }
}
