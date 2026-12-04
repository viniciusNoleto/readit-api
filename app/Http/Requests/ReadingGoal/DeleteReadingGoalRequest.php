<?php

namespace App\Http\Requests\ReadingGoal;

use App\Http\Requests\BaseRequest;

/**
 * Tirar a meta: `?ends_on=` é o dia de hoje na data local do leitor. A meta deixa de valer nesse dia; os
 * períodos anteriores continuam conferidos com ela.
 */
class DeleteReadingGoalRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'ends_on' => ['required', 'date_format:Y-m-d', ...ReadingGoalDayRules::aroundToday()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'ends_on.*' => 'messages.reading_goals.invalid_day',
        ];
    }
}
