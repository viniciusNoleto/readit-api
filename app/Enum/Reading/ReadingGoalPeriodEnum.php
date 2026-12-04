<?php

namespace App\Enum\Reading;

/**
 * Período de uma meta de leitura (`/api/reading-goals/{period}`). Uma meta por período e leitor. Período
 * desconhecido na rota → 404.
 */
enum ReadingGoalPeriodEnum: string {
    case DAY = 'day';
    case WEEK = 'week';
    case MONTH = 'month';

    /**
     * Quantos dias o período pode ter no máximo (o teto da meta é o do diário vezes esses dias).
     *
     * @return int
     */
    public function maxDays(): int {
        return match ($this) {
            self::DAY => 1,
            self::WEEK => 7,
            self::MONTH => 31,
        };
    }
}
