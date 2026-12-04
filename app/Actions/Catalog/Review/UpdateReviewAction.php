<?php

namespace App\Actions\Catalog\Review;

use App\Data\Catalog\SaveReviewDTO;
use App\Exceptions\ApiException;
use App\Models\Catalog\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class UpdateReviewAction {

    /**
     * Só o autor edita a própria avaliação (outro usuário → 403 `messages.reviews.not_owner`, inclusive
     * admin: a moderação exclui, não reescreve a opinião de ninguém).
     *
     * @param mixed $review_id id da rota (inválido → 404)
     * @param SaveReviewDTO $dto
     * @param User $user quem pede
     * @return Review com as relações de resposta
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(mixed $review_id, SaveReviewDTO $dto, User $user): Review {
        $review = Review::findOrFailByKey($review_id, 'messages.reviews.not_found');

        if ($review->user_id !== $user->id) {
            throw new ApiException('messages.reviews.not_owner', 403);
        }

        DB::transaction(fn() => $review->update([
            'rating' => $dto->rating,
            'body' => $dto->body,
        ]), attempts: config('database.transaction_attempts'));

        return $review->load(Review::RESPONSE_RELATIONS);
    }
}
