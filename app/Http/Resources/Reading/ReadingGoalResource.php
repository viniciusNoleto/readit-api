<?php

namespace App\Http\Resources\Reading;

use App\Models\Reading\ReadingGoal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Uma versão da meta de leitura: vale de `starts_on` (inclusive) até `ends_on` (exclusive; `null` = em vigor).
 *
 * @mixin ReadingGoal
 */
class ReadingGoalResource extends JsonResource {

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array {
        return [
            'period' => $this->period->value,
            'unit' => $this->unit->value,
            'target' => $this->target,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
