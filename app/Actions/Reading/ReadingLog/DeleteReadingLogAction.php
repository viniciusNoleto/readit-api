<?php

namespace App\Actions\Reading\ReadingLog;

use App\Exceptions\ApiException;
use App\Models\Reading\ReadingLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DeleteReadingLogAction {

    /**
     * Só o dono apaga uma entrada do próprio diário (o diário é pessoal: nem o admin modera). Outro → 403.
     *
     * @param mixed $reading_log_id id da rota (inválido → 404)
     * @param User $user quem pede
     * @return void
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(mixed $reading_log_id, User $user): void {
        $log = ReadingLog::findOrFailByKey($reading_log_id, 'messages.reading_logs.not_found');

        if ($log->user_id !== $user->id) {
            throw new ApiException('messages.reading_logs.not_owner', 403);
        }

        DB::transaction(fn() => $log->delete(), attempts: config('database.transaction_attempts'));
    }
}
