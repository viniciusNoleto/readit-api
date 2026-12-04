<?php

namespace App\Data\Catalog;

use App\Http\Requests\Review\SaveReviewRequest;
use Spatie\LaravelData\Data;

class SaveReviewDTO extends Data {

    public function __construct(
        public int     $rating,
        public ?string $body,
    ) {
    }

    /**
     * @param SaveReviewRequest $request
     * @return SaveReviewDTO
     */
    public static function fromRequest(SaveReviewRequest $request): SaveReviewDTO {
        $body = $request->validated('body');

        return new self(
            rating: (int)$request->validated('rating'),
            body: is_string($body) && trim($body) !== '' ? trim($body) : null,
        );
    }
}
