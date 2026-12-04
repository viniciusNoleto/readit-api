<?php

namespace App\Queries\Reading;

use App\Data\Reading\ReadingDiaryDTO;
use App\Data\Reading\ReadingRangeDTO;
use App\Models\Reading\ReadingLog;
use App\Models\User;

final class ListReadingLogsQuery {

    /**
     * Entradas do diário de um leitor no intervalo, em ordem de dia e de registro, com os totais do intervalo.
     * O intervalo tem no máximo 93 dias, então a lista vem inteira (sem paginação) e os totais saem dela;
     * o app agrupa por dia.
     *
     * @param ReadingRangeDTO $range
     * @param User $user
     * @return ReadingDiaryDTO
     */
    public function get(ReadingRangeDTO $range, User $user): ReadingDiaryDTO {
        $logs = ReadingLog::query()
            ->with(ReadingLog::RESPONSE_RELATIONS)
            ->where('user_id', $user->id)
            ->whereBetween('read_on', [$range->from, $range->to])
            ->orderBy('read_on')
            ->orderBy('id')
            ->get();

        return new ReadingDiaryDTO(
            range: $range,
            logs: $logs,
            pages: (int)$logs->sum('pages'),
            minutes: (int)$logs->sum('minutes'),
            days: $logs->map(fn(ReadingLog $log) => $log->read_on->toDateString())->unique()->count(),
        );
    }
}
