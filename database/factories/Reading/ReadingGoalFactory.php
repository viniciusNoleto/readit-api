<?php

namespace Database\Factories\Reading;

use App\Enum\Reading\ReadingGoalPeriodEnum;
use App\Enum\Reading\ReadingGoalUnitEnum;
use App\Models\Reading\ReadingGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReadingGoal>
 */
class ReadingGoalFactory extends Factory {

    protected $model = ReadingGoal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array {
        return [
            'user_id' => User::factory(),
            'period' => ReadingGoalPeriodEnum::DAY,
            'unit' => ReadingGoalUnitEnum::PAGES,
            'target' => 30,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => null,
        ];
    }
}
