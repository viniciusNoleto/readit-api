<?php

namespace App\Actions\Catalog\Review;

use App\Data\Catalog\SaveReviewDTO;
use App\Enum\Reading\ShelfStatusEnum;
use App\Exceptions\ApiException;
use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreateReviewAction {

    /**
     * Avaliação de um livro: uma por usuário e livro. A segunda → 409 `messages.reviews.already_reviewed`
     * (o índice único decide, inclusive entre duas requisições simultâneas; quem quer mudar a nota edita).
     * Livro inexistente, ou excluído enquanto isso (FK 23503) → 404. Só avalia quem marcou o livro como lido
     * (prateleira `read`) → senão 422 `messages.reviews.not_read`. A leitura da prateleira é `FOR SHARE`: uma
     * troca de prateleira simultânea espera a avaliação (ou a avaliação vê a troca). Sair de "lido" depois não
     * apaga a avaliação: o leitor pode estar relendo.
     *
     * @param mixed $book_id id da rota (inválido → 404)
     * @param SaveReviewDTO $dto
     * @param User $user autor
     * @return Review com as relações de resposta
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(mixed $book_id, SaveReviewDTO $dto, User $user): Review {
        $book = Book::findOrFailByKey($book_id, 'messages.books.not_found');

        try {
            $review = DB::transaction(function () use ($dto, $user, $book) {
                $has_read = ShelfItem::query()
                    ->where('user_id', $user->id)
                    ->where('book_id', $book->id)
                    ->where('status', ShelfStatusEnum::READ->value)
                    ->sharedLock()
                    ->exists();

                if (!$has_read) {
                    throw new ApiException('messages.reviews.not_read', 422);
                }

                return Review::create([
                    'user_id' => $user->id,
                    'book_id' => $book->id,
                    'rating' => $dto->rating,
                    'body' => $dto->body,
                ]);
            }, attempts: config('database.transaction_attempts'));
        } catch (QueryException $exception) {
            if (is_unique_violation($exception)) {
                throw new ApiException('messages.reviews.already_reviewed', 409);
            }

            if (is_foreign_key_violation($exception)) {
                throw new ModelNotFoundException('messages.books.not_found');
            }

            throw $exception;
        }

        return $review->load(Review::RESPONSE_RELATIONS);
    }
}
