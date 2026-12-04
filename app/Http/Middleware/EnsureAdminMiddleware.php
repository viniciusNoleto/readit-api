<?php

namespace App\Http\Middleware;

use App\Base\Traits\Response;
use Closure;
use Illuminate\Http\Request;

/**
 * Rotas de administração (o catálogo de livros: criar, editar, excluir): só depois do `auth`. Usuário comum → 403.
 * Lê o `is_admin` do usuário carregado pelo token, a cada requisição (rebaixar vale na hora).
 */
class EnsureAdminMiddleware {

    use Response;

    public function handle(Request $request, Closure $next): mixed {
        if (!$request->user()?->is_admin) {
            return self::errorResponse('messages.forbidden', 403);
        }

        return $next($request);
    }
}
