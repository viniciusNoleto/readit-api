<?php

namespace App\Http\Requests\ReadingGoal;

/**
 * O dia em que a meta muda é o "hoje" do leitor, na data local dele: de ontem a amanhã em UTC (cobre os fusos).
 */
final class ReadingGoalDayRules {

    /**
     * @return list<string>
     */
    public static function aroundToday(): array {
        return [
            'after_or_equal:' . now()->subDay()->toDateString(),
            'before_or_equal:' . now()->addDay()->toDateString(),
        ];
    }
}
