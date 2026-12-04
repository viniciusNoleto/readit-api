<?php

namespace App\Actions\Reading\ReadingGoal;

use App\Data\Reading\SaveReadingGoalDTO;
use App\Exceptions\ApiException;
use App\Models\Reading\ReadingGoal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SaveReadingGoalAction {

    /**
     * Define (ou troca) a meta do leitor a partir de `starts_on`. Uma meta por leitor, em versões:
     * - versões que começariam nesse dia ou depois são descartadas (trocar duas vezes no mesmo dia fica só a última);
     * - a versão que estava valendo termina em `starts_on`, a não ser que seja a mesma meta (então segue aberta);
     * - a nova vale de `starts_on` em diante, sem fim.
     * A linha do leitor fica travada (`FOR NO KEY UPDATE`) durante a troca: dois pedidos simultâneos fazem fila.
     *
     * @param SaveReadingGoalDTO $dto
     * @param User $user dono da meta
     * @return ReadingGoal a versão em vigor
     * @throws ApiException alvo acima do que cabe no período → 422
     * @throws Throwable
     */
    public function handle(SaveReadingGoalDTO $dto, User $user): ReadingGoal {
        $max = $dto->period->maxDays() * $dto->unit->maxPerDay();

        if ($dto->target > $max) {
            throw new ApiException('messages.reading_goals.invalid_target', 422);
        }

        return DB::transaction(function () use ($dto, $user) {
            User::query()->whereKey($user->id)->lock('for no key update')->first();

            ReadingGoal::query()->where('user_id', $user->id)->where('starts_on', '>=', $dto->starts_on)->delete();

            $previous = ReadingGoal::query()
                ->where('user_id', $user->id)
                ->where(fn($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $dto->starts_on))
                ->orderByDesc('starts_on')
                ->first();

            $same = $previous
                && $previous->period === $dto->period
                && $previous->unit === $dto->unit
                && $previous->target === $dto->target;

            if ($same) {
                $previous->update(['ends_on' => null]);

                return $previous;
            }

            $previous?->update(['ends_on' => $dto->starts_on]);

            return ReadingGoal::query()->create([
                'user_id' => $user->id,
                'period' => $dto->period,
                'unit' => $dto->unit,
                'target' => $dto->target,
                'starts_on' => $dto->starts_on,
            ]);
        }, attempts: config('database.transaction_attempts'));
    }
}
