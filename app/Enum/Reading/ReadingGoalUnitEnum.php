<?php

namespace App\Enum\Reading;

/**
 * O que a meta conta: páginas (livro físico, e-book) ou minutos (o app mostra em horas).
 */
enum ReadingGoalUnitEnum: string {
    case PAGES = 'pages';
    case MINUTES = 'minutes';

    /**
     * Teto de um dia, o mesmo de uma entrada do diário (2000 páginas, 1440 minutos).
     *
     * @return int
     */
    public function maxPerDay(): int {
        return match ($this) {
            self::PAGES => 2000,
            self::MINUTES => 1440,
        };
    }
}
