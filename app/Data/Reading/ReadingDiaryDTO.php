<?php

namespace App\Data\Reading;

use App\Models\Reading\ReadingLog;
use Illuminate\Database\Eloquent\Collection;

/**
 * O diário de um leitor num intervalo de dias: as entradas e os totais do intervalo (páginas, minutos e dias
 * com alguma leitura).
 */
final class ReadingDiaryDTO {

    /**
     * @param ReadingRangeDTO $range
     * @param Collection<int, ReadingLog> $logs
     * @param int $pages
     * @param int $minutes
     * @param int $days
     */
    public function __construct(
        public ReadingRangeDTO $range,
        public Collection      $logs,
        public int             $pages,
        public int             $minutes,
        public int             $days,
    ) {
    }
}
