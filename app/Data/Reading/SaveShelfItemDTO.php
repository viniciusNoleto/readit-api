<?php

namespace App\Data\Reading;

use App\Enum\Reading\ShelfStatusEnum;
use App\Http\Requests\Shelf\SaveShelfItemRequest;
use Spatie\LaravelData\Data;

/**
 * A prateleira em que o leitor põe o livro.
 */
class SaveShelfItemDTO extends Data {

    public function __construct(
        public ShelfStatusEnum $status,
    ) {
    }

    /**
     * @param SaveShelfItemRequest $request
     * @return SaveShelfItemDTO
     */
    public static function fromRequest(SaveShelfItemRequest $request): SaveShelfItemDTO {
        return new self(status: ShelfStatusEnum::from((string)$request->validated('status')));
    }
}
