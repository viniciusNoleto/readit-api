<?php

namespace App\Base\Octane;

use Illuminate\Log\Context\Repository;

/**
 * O `Context` (`request_id`, `user_id`) vai para todo log e alerta da requisição. Ele é `scoped`: resolvido
 * dentro da requisição, morre com a sandbox. Mas um log durante o boot do worker o resolve na aplicação base, e
 * aí todas as sandboxes compartilham o mesmo objeto, que o Octane só apaga no `terminate`. Se o worker falhar
 * depois de responder e antes do `terminate`, a requisição seguinte (talvez anônima) logaria com o usuário da
 * anterior (tests/Octane/WorkerIsolationTest.php reproduz). Zerado aqui no começo de toda requisição, antes dos
 * middlewares (`AssignRequestIdMiddleware`, `AuthenticateMiddleware`) preencherem de novo.
 */
final class FlushRequestContext {

    public function handle(object $event): void {
        $event->sandbox->make(Repository::class)->flush();
    }
}
