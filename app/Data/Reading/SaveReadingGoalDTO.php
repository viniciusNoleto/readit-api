<?php

namespace App\Data\Reading;

use App\Enum\Reading\ReadingGoalPeriodEnum;
use App\Enum\Reading\ReadingGoalUnitEnum;
use App\Http\Requests\ReadingGoal\SaveReadingGoalRequest;
use Spatie\LaravelData\Data;

class SaveReadingGoalDTO extends Data {

    public function __construct(
        public ReadingGoalPeriodEnum $period,
        public ReadingGoalUnitEnum   $unit,
        public int                   $target,
        public string                $starts_on,
    ) {
    }

    /**
     * @param SaveReadingGoalRequest $request
     * @return SaveReadingGoalDTO
     */
    public static function fromRequest(SaveReadingGoalRequest $request): SaveReadingGoalDTO {
        return new self(
            period: ReadingGoalPeriodEnum::from((string)$request->validated('period')),
            unit: ReadingGoalUnitEnum::from((string)$request->validated('unit')),
            target: (int)$request->validated('target'),
            starts_on: (string)$request->validated('starts_on'),
        );
    }
}
