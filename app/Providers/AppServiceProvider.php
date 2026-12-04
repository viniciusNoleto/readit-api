<?php

namespace App\Providers;

use App\Base\Database\ConcurrencyErrorDetector;
use App\Base\Graph\Graph;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector as ConcurrencyErrorDetectorContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider {

    /**
     * Register any application services.
     */
    public function register(): void {
        // Retry de transação por SQLSTATE (deadlock/serialização), não pelo texto da mensagem.
        $this->app->singleton(ConcurrencyErrorDetectorContract::class, ConcurrencyErrorDetector::class);

        // Uma conexão Bolt por processo, aberta na primeira consulta ao grafo.
        $this->app->singleton(Graph::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void {
        $this->configureRateLimiting();

        // N+1 vira exceção fora de produção: relação usada sem `with()`/`load()` quebra o teste que passa
        // por ela. Em produção só seria uma consulta a mais, então não derruba a requisição.
        Model::preventLazyLoading(!$this->app->isProduction());

        // `/up` só responde 200 se os dois bancos e o Redis responderem: o healthcheck do container e o
        // monitor externo enxergam "php no ar, Postgres, Neo4j ou Redis fora" (sem Redis não há fila nem
        // rate limit, e toda escrita limitada responde 500).
        Event::listen(DiagnosingHealth::class, function () {
            DB::select('SELECT 1');
            app(Graph::class)->read('RETURN 1 AS ok');
            Redis::connection()->ping();
        });
    }

    /**
     * Rotas públicas de autenticação e escritas do usuário (429 no envelope de sempre, com `Retry-After`).
     * O IP é o do cliente: o proxy reverso repassa `X-Forwarded-For` e a API só confia nesse header vindo
     * de rede privada (`TRUSTED_PROXIES`, `config/trustedproxy.php`).
     */
    private function configureRateLimiting(): void {
        // Força bruta numa conta (por e-mail + IP) e varredura de várias contas (por IP).
        RateLimiter::for('login', fn(Request $request) => [
            Limit::perMinute(5)->by('login:' . mb_strtolower((string)$request->input('email')) . '|' . $request->ip()),
            Limit::perMinute(20)->by('login-ip:' . $request->ip()),
        ]);

        // Cadastro público: contém a criação de contas em massa e a enumeração de e-mails pelo 409.
        RateLimiter::for('register', fn(Request $request) => [
            Limit::perMinute(3)->by('register:' . $request->ip()),
            Limit::perHour(10)->by('register-hour:' . $request->ip()),
        ]);

        // Troca de senha: com um access token roubado, limita as tentativas de adivinhar a senha atual
        // (por sessão, pelo hash do token; e por IP, contra quem troca de token).
        RateLimiter::for('password', fn(Request $request) => [
            Limit::perMinute(5)->by('password:' . hash_token((string)$request->bearerToken())),
            Limit::perMinute(20)->by('password-ip:' . $request->ip()),
        ]);

        // Várias telas do app podem renovar a sessão juntas; o limite fino é por token e o por IP é só um
        // teto contra abuso (redes móveis colocam muitos usuários atrás do mesmo IP).
        RateLimiter::for('refresh', fn(Request $request) => [
            Limit::perMinute(10)->by('refresh:' . hash_token((string)$request->input('refresh_token'))),
            Limit::perMinute(300)->by('refresh-ip:' . $request->ip()),
        ]);

        // Escritas públicas de conteúdo (livros, avaliações, tópicos, comentários): contém spam e o fan-out
        // de notificações que cada comentário gera. Por sessão (hash do token) e por IP.
        RateLimiter::for('writes', fn(Request $request) => [
            Limit::perMinute(30)->by('writes:' . hash_token((string)$request->bearerToken())),
            Limit::perMinute(120)->by('writes-ip:' . $request->ip()),
        ]);
    }
}
