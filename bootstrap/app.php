<?php

use App\Base\Traits\Response as ResponseTrait;
use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestIdMiddleware;
use App\Http\Middleware\AuthenticateMiddleware;
use App\Http\Middleware\EnsureAdminMiddleware;
use App\Http\Middleware\ForceJsonMiddleware;
use App\Http\Middleware\RejectMalformedJsonMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    // `POST /api/broadcasting/auth` (assinatura de canal privado), com o mesmo Bearer das outras rotas.
    // A resposta é a do protocolo Pusher (`{ "auth": "…" }`), fora do envelope: é o formato que o cliente
    // WebSocket espera.
    ->withBroadcasting(__DIR__ . '/../routes/channels.php', ['prefix' => 'api', 'middleware' => ['auth']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth' => AuthenticateMiddleware::class,
            'admin' => EnsureAdminMiddleware::class,
        ]);

        // Proxies confiáveis (X-Forwarded-For/Proto): `config/trustedproxy.php`.

        $middleware->prepend([AssignRequestIdMiddleware::class, ForceJsonMiddleware::class]);
        $middleware->api(prepend: [RejectMalformedJsonMiddleware::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Regra de negócio não é erro do sistema: não polui o log.
        $exceptions->dontReport(ApiException::class);
        $exceptions->dontReportDuplicates();

        $exceptions->render(function (Throwable $throwable) {
            return ResponseTrait::returnError($throwable);
        });
    })->create();
