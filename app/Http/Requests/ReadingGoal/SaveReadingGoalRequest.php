<?php

namespace App\Http\Requests\ReadingGoal;

use App\Enum\Reading\ReadingGoalPeriodEnum;
use App\Enum\Reading\ReadingGoalUnitEnum;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

/**
 * A meta do leitor: o período (dia, semana ou mês), a unidade (páginas ou minutos), o alvo (inteiro de 1 até
 * o que cabe no período, conferido na Action) e `starts_on`, o dia de hoje na data local do leitor (de ontem
 * a amanhã em UTC, para cobrir os fusos): a meta vale dali em diante.
 */
class SaveReadingGoalRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'period' => ['required', Rule::enum(ReadingGoalPeriodEnum::class)],
            'unit' => ['required', Rule::enum(ReadingGoalUnitEnum::class)],
            'target' => 'required|integer|min:1',
            'starts_on' => ['required', 'date_format:Y-m-d', ...ReadingGoalDayRules::aroundToday()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'period.*' => 'messages.reading_goals.invalid_period',
            'unit.*' => 'messages.reading_goals.invalid_unit',
            'target.*' => 'messages.reading_goals.invalid_target',
            'starts_on.*' => 'messages.reading_goals.invalid_day',
        ];
    }
}
