<?php

namespace App\Enum\Common;

use Illuminate\Support\Carbon;

/**
 * Janela de tempo das listas de populares (`?period=7|30|90`, em dias). Valor inválido → 30.
 */
enum PopularityPeriodEnum: int {
    case WEEK = 7;
    case MONTH = 30;
    case QUARTER = 90;

    /**
     * Início da janela (UTC): conta o que aconteceu de `since()` até agora.
     *
     * @return Carbon
     */
    public function since(): Carbon {
        return now()->subDays($this->value);
    }
}
