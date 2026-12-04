<?php

/*
| Convenções do AGENTS.md que antes dependiam só de disciplina: aqui a suíte quebra se forem violadas.
| As checagens que leem o código (Finder + regex) são **estáticas e heurísticas**: pegam o esquecimento
| comum, não provam o comportamento. A garantia de comportamento da árvore é dinâmica:
| `graphTreeViolations()` (tests/Pest.php) depois de cada teste de Feature e de Concurrency.
*/

use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

arch('actions are final, single-purpose and HTTP-free')
    ->expect('App\Actions')
    ->classes()
    ->toBeFinal()
    ->toHaveSuffix('Action')
    ->not->toUse(['Illuminate\Http\Request', 'Illuminate\Http\JsonResponse', 'App\Base\Traits\Response']);

arch('queries are final')
    ->expect('App\Queries')
    ->classes()
    ->toBeFinal()
    ->toHaveSuffix('Query');

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('env() only inside config')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('the Neo4j client is only touched by App\Base\Graph (transactions, retries and result types in one place)')
    ->expect('Laudis\Neo4j\ClientBuilder')
    ->toOnlyBeUsedIn('App\Base\Graph');

/**
 * Arquivos PHP de um diretório de `app/`.
 *
 * @return iterable<SplFileInfo>
 */
function appFiles(string $dir = ''): iterable {
    return Finder::create()->files()->in(app_path($dir))->name('*.php');
}

it('retries every action transaction on deadlock (attempts from config)', function () {
    $offenders = [];

    foreach (appFiles('Actions') as $file) {
        $source = $file->getContents();

        if (substr_count($source, 'DB::transaction(') !== substr_count($source, "attempts: config('database.transaction_attempts')")) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('writes to the graph only from actions, inside Graph::transaction (heuristic: Cypher write clauses)', function () {
    // Query lê; quem escreve é Action, numa transação com retry (`$this->graph->transaction(`). Uma escrita
    // por `read()` rodaria em auto-commit, sem retry e fora da ordem de locks documentada.
    $writes = '/^\s*(CREATE|MERGE|SET|DELETE|DETACH DELETE|REMOVE)\b/m';
    $offenders = [];

    foreach (appFiles() as $file) {
        $source = $file->getContents();
        $path = $file->getRelativePathname();

        if (!preg_match($writes, $source) || str_starts_with($path, 'Base/Graph/')) {
            continue;
        }

        if (!str_starts_with($path, 'Actions/') || !str_contains($source, '$this->graph->transaction(')) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('dispatches realtime events and jobs after the graph transaction, never inside it (heuristic)', function () {
    // O callback da transação pode rodar de novo (retry): um evento disparado lá dentro sairia duas vezes,
    // ou sairia para um comentário que acabou não sendo gravado.
    $offenders = [];

    foreach (appFiles('Actions') as $file) {
        $source = $file->getContents();

        if (preg_match('/->graph->transaction\(function.*?\n        \}\);/s', $source, $match) && str_contains($match[0], '::dispatch(')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('never builds Cypher with request data concatenated into the text (heuristic)', function () {
    // Parâmetros (`$id`) sempre; interpolação só de trechos fixos escolhidos no código (ORDER BY de um enum).
    $offenders = [];

    foreach (appFiles() as $file) {
        if (preg_match('/->(run|read|statement)\(\s*"[^"]*\{\$dto->(?!sort)/', $file->getContents())) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('writes users.is_admin only in CreateAdminUserAction (heuristic: assignments and mass writes that name the column)', function () {
    // A prova de comportamento está em `AdminAccountTest` (cadastro, troca de senha, foto e atribuição em massa
    // não promovem ninguém). Aqui é a leitura do código: pega quem passar a escrever a coluna em outro lugar.
    $writes = '/->is_admin\s*=(?!=)|(create|update|fill|forceFill|insert|upsert|updateOrCreate|firstOrCreate)\([^;]*[\'"]is_admin[\'"]/s';
    $offenders = [];

    foreach ([...appFiles(), ...Finder::create()->files()->in(database_path('seeders'))->name('*.php')] as $file) {
        if (preg_match($writes, $file->getContents()) && !str_ends_with($file->getPathname(), 'app/Actions/User/CreateAdminUserAction.php')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps no request state in static properties (Octane: they outlive the request in the worker, heuristic)', function () {
    // No Octane o worker atende muitos usuários sem reiniciar o PHP: uma propriedade estática guardada numa
    // requisição é lida pela próxima, de outro usuário. Estado de requisição vai no container (`scoped`) ou no
    // próprio objeto. As exceções são valores iguais para todos os usuários, com o motivo.
    $allowed = [
        // Hash descartável de bytes aleatórios para o login de e-mail inexistente custar um bcrypt (rule 07.5).
        'Actions/Auth/LoginAction.php' => ['dummy_hash'],
    ];
    $offenders = [];

    foreach (appFiles() as $file) {
        preg_match_all('/\b(?:public|protected|private)\s+static\s+(?!function\b)(?:readonly\s+)?(?:\??[\w\\\\|]+\s+)?\$(\w+)/', $file->getContents(), $matches);

        foreach (array_diff($matches[1], $allowed[$file->getRelativePathname()] ?? []) as $property) {
            $offenders[] = "{$file->getRelativePathname()}::\${$property}";
        }
    }

    expect($offenders)->toBe([]);
});

it('leaves no session state on the shared Postgres connection (Octane, heuristic)', function () {
    // A conexão do worker passa de um usuário para o outro. O que dura só a transação morre com ela (e a
    // transação esquecida aberta é desfeita por `RollBackLeakedTransactions`); o que dura a sessão, não:
    // advisory lock de sessão, `SET` sem `LOCAL`, `set_config(…, false)`. Só as versões `_xact_`/`LOCAL`.
    $session_state = '/pg_(?:try_)?advisory_lock(?:_shared)?\s*\(|set_config\s*\([^)]*false|DB::(?:statement|unprepared|select)\(\s*[\'"]\s*SET\s+(?!LOCAL\b)/i';
    $offenders = [];

    foreach (appFiles() as $file) {
        if (preg_match($session_state, $file->getContents())) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});
