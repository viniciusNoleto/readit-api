<?php

namespace App\Actions\Reading\ReadingGoal;

use App\Data\Reading\DeleteReadingGoalDTO;
use App\Models\Reading\ReadingGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteReadingGoalAction {

    /**
     * Tira a meta do leitor a partir de `ends_on`: a versão em vigor termina nesse dia (os períodos de antes
     * continuam conferidos com ela) e versões que começariam nesse dia ou depois somem. Sem meta em vigor → 404.
     *
     * @param DeleteReadingGoalDTO $dto `ends_on`: dia local do leitor (`Y-m-d`)
     * @param User $user dono da meta
     * @return void
     * @throws Throwable
     */
    public function handle(DeleteReadingGoalDTO $dto, User $user): void {
        $ends_on = $dto->ends_on;

        $changed = DB::transaction(function () use ($ends_on, $user) {
            User::query()->whereKey($user->id)->lock('for no key update')->first();

            $deleted = ReadingGoal::query()->where('user_id', $user->id)->where('starts_on', '>=', $ends_on)->delete();

            $closed = ReadingGoal::query()
                ->where('user_id', $user->id)
                ->where(fn($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>', $ends_on))
                ->update(['ends_on' => $ends_on, 'updated_at' => now()]);

            return $deleted + $closed;
        }, attempts: config('database.transaction_attempts'));

        if ($changed === 0) {
            throw new ModelNotFoundException('messages.reading_goals.not_found');
        }
    }
}
