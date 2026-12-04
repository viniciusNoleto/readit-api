<?php

namespace App\Jobs;

use App\Actions\Conversation\Notification\NotifyCommentParticipantsAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Fan-out das notificações de um comentário novo, fora da requisição: um comentário num nível com muitos
 * irmãos gera muitas notificações, e a resposta ao autor não espera por elas. Idempotente (índice único
 * por usuário e comentário), então as tentativas extras da fila não duplicam nada.
 */
final class NotifyCommentParticipantsJob implements ShouldQueue {

    use Queueable;

    public int $tries = 3;

    /** @var list<int> segundos entre as tentativas */
    public array $backoff = [5, 30];

    public function __construct(public readonly string $comment_id) {
    }

    /**
     * @param NotifyCommentParticipantsAction $action
     * @return void
     * @throws Throwable
     */
    public function handle(NotifyCommentParticipantsAction $action): void {
        $action->handle($this->comment_id);
    }
}
