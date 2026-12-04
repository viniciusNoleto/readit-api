<?php

namespace App\Data\Reading;

use App\Exceptions\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Spatie\LaravelData\Data;
use Throwable;

/**
 * Intervalo de dias do calendário (`from`, `to`, datas `Y-m-d`, inclusive). Sem parâmetros: o mês
 * corrente. No máximo 93 dias (um trimestre: o mês aberto e as bordas das semanas vizinhas cabem folgados).
 */
class ReadingRangeDTO extends Data {

    public const MAX_DAYS = 93;

    public function __construct(
        public string $from,
        public string $to,
    ) {
    }

    /**
     * @param Request $request
     * @return ReadingRangeDTO
     * @throws ApiException
     */
    public static function fromRequest(Request $request): ReadingRangeDTO {
        $from = self::parse($request->query('from')) ?? now()->startOfMonth();
        $to = self::parse($request->query('to')) ?? $from->copy()->endOfMonth();

        if ($to->lt($from) || $from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw new ApiException('messages.reading_logs.invalid_range', 422);
        }

        return new self(from: $from->toDateString(), to: $to->toDateString());
    }

    /**
     * @param mixed $value
     * @return Carbon|null
     * @throws ApiException
     */
    private static function parse(mixed $value): ?Carbon {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $date = is_string($value) ? Carbon::createFromFormat('!Y-m-d', $value) : null;
        } catch (Throwable) {
            $date = null;
        }

        if (!$date || $date->toDateString() !== $value) {
            throw new ApiException('messages.reading_logs.invalid_range', 422);
        }

        return $date;
    }
}
