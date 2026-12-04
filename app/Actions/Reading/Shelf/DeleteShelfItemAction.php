<?php

namespace App\Actions\Reading\Shelf;

use App\Models\Catalog\Book;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteShelfItemAction {

    /**
     * Tira o livro da estante (de qualquer prateleira). Idempotente: fora da estante já é o resultado pedido.
     * A avaliação e as anotações ficam. Livro inexistente → 404.
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @param User $user dono da estante
     * @return void
     * @throws Throwable
     */
    public function handle(mixed $book_id, User $user): void {
        $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');

        DB::transaction(fn() => ShelfItem::query()
            ->where('user_id', $user->id)
            ->where('book_id', $book->id)
            ->delete(), attempts: config('database.transaction_attempts'));
    }
}
