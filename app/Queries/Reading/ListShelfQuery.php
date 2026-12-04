<?php

namespace App\Queries\Reading;

use App\Data\Reading\ListShelfDTO;
use App\Models\Reading\ShelfItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListShelfQuery {

    /**
     * A estante de um leitor (uma prateleira ou todas), mexida por último primeiro.
     *
     * @param ListShelfDTO $dto
     * @param int $user_id
     * @return LengthAwarePaginator<int, ShelfItem>
     */
    public function get(ListShelfDTO $dto, int $user_id): LengthAwarePaginator {
        return ShelfItem::query()
            ->with(ShelfItem::RESPONSE_RELATIONS)
            ->where('user_id', $user_id)
            ->when($dto->status, fn($query, $status) => $query->where('status', $status->value))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(perPage: $dto->per_page, page: $dto->page);
    }
}
