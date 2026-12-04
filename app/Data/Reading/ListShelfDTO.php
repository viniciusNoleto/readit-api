<?php

namespace App\Data\Reading;

use App\Data\Common\ListPageDTO;
use App\Enum\Reading\ShelfStatusEnum;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * Query string da estante de um perfil: `status` (uma prateleira; desconhecido ou ausente = todas), `page`,
 * `per_page`.
 */
class ListShelfDTO extends Data {

    public function __construct(
        public ?ShelfStatusEnum $status,
        public int              $page,
        public int              $per_page,
    ) {
    }

    /**
     * @param Request $request
     * @return ListShelfDTO
     */
    public static function fromRequest(Request $request): ListShelfDTO {
        $page = ListPageDTO::fromRequest($request);
        $status = $request->query('status');

        return new self(
            status: is_string($status) ? ShelfStatusEnum::tryFrom($status) : null,
            page: $page->page,
            per_page: $page->per_page,
        );
    }
}
