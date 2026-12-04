<?php

namespace App\Data\Reading;

use App\Http\Requests\ReadingGoal\DeleteReadingGoalRequest;
use Spatie\LaravelData\Data;

/**
 * Tirar a meta: `ends_on` é o dia de hoje na data local do leitor (`Y-m-d`).
 */
class DeleteReadingGoalDTO extends Data {

    public function __construct(
        public string $ends_on,
    ) {
    }

    /**
     * @param DeleteReadingGoalRequest $request
     * @return DeleteReadingGoalDTO
     */
    public static function fromRequest(DeleteReadingGoalRequest $request): DeleteReadingGoalDTO {
        return new self(ends_on: (string)$request->validated('ends_on'));
    }
}
