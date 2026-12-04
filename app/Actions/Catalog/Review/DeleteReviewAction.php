<?php

namespace App\Actions\Catalog\Review;

use App\Exceptions\ApiException;
use App\Models\Catalog\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteReviewAction {

    /**
     * O autor exclui a própria avaliação; o admin exclui qualquer uma (moderação). Outro usuário → 403.
     *
     * @param mixed $review_id id da rota (inválido → 404)
     * @param User $user quem pede
     * @return void
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(mixed $review_id, User $user): void {
        $review = Review::findOrFailByKey($review_id, 'messages.reviews.not_found');

        if ($review->user_id !== $user->id && !$user->is_admin) {
            throw new ApiException('messages.reviews.not_owner', 403);
        }

        DB::transaction(fn() => $review->delete(), attempts: config('database.transaction_attempts'));
    }
}
