<?php

namespace App\Queries\Catalog;

use App\Data\Common\ListPageDTO;
use App\Models\Catalog\Review;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListReviewsQuery {

    /**
     * Avaliações de um livro ou de um usuário (o perfil), mais recentes primeiro.
     *
     * @param ListPageDTO $dto
     * @param int|null $book_id
     * @param int|null $user_id
     * @return LengthAwarePaginator<int, Review>
     */
    public function get(ListPageDTO $dto, ?int $book_id = null, ?int $user_id = null): LengthAwarePaginator {
        return Review::query()
            ->with(Review::RESPONSE_RELATIONS)
            ->when($book_id, fn($query) => $query->where('book_id', $book_id))
            ->when($user_id, fn($query) => $query->where('user_id', $user_id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $dto->per_page, page: $dto->page);
    }
}
