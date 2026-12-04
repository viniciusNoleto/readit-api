<?php

use App\Base\Graph\GraphMigrator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Laudis\Neo4j\Databags\Neo4jError;
use Laudis\Neo4j\Exception\Neo4jException;

it('builds the api message in every locale', function () {
    expect(api_message('messages.books.created'))->toBe([
        'pt-br' => 'Livro adicionado ao catálogo.',
        'es-mx' => 'Libro agregado al catálogo.',
        'en-us' => 'Book added to the catalog.',
    ]);
});

it('has the same message keys in every language file', function () {
    $keys = fn(string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/messages.php")));

    expect($keys('es_MX'))->toBe($keys('pt_BR'))
        ->and($keys('en'))->toBe($keys('pt_BR'));
});

it('parses only positive integer ids', function (mixed $value, ?int $expected) {
    expect(parse_id($value))->toBe($expected);
})->with([
    [5, 5],
    ['12', 12],
    [0, null],
    ['-1', null],
    ['abc', null],
    ['1.5', null],
    [null, null],
]);

it('parses only UUIDs as graph node ids, lowercased', function (mixed $value, ?string $expected) {
    expect(parse_uuid($value))->toBe($expected);
})->with([
    ['0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192', '0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192'],
    ['0193A6F0-7C1E-7D2A-9B3C-4D5E6F708192', '0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192'],
    ['abc', null],
    ['0193a6f0-7c1e-7d2a-9b3c-4d5e6f70819', null],
    ["0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192' OR 1=1", null],
    [12, null],
    [null, null],
]);

it('answers 404 with the resource message for an invalid node id', function () {
    expect(fn() => uuid_or_not_found('abc', 'messages.topics.not_found'))
        ->toThrow(ModelNotFoundException::class, 'messages.topics.not_found');
});

it('writes graph timestamps in UTC with a fixed width, so text order is time order', function () {
    expect(graph_timestamp(Carbon::parse('2026-12-01 07:05:03.000042', 'America/Sao_Paulo')))->toBe('2026-12-01T10:05:03.000042Z')
        ->and(graph_timestamp(Carbon::parse('2026-12-01 09:00:00')) < graph_timestamp(Carbon::parse('2026-12-01 10:00:00')))->toBeTrue();
});

it('hashes tokens with sha256', function () {
    $token = generate_opaque_token();

    expect($token)->toHaveLength(64)
        ->and(hash_token($token))->toBe(hash('sha256', $token))
        ->and(generate_opaque_token())->not->toBe($token);
});

it('detects concurrency failures by SQLSTATE', function (string $sqlstate, bool $expected) {
    $pdo = new PDOException('x');
    (new ReflectionProperty(Exception::class, 'code'))->setValue($pdo, $sqlstate);

    expect(is_concurrency_failure(new QueryException('pgsql', 'select 1', [], $pdo)))->toBe($expected);
})->with([
    ['40P01', true],
    ['40001', true],
    ['55P03', true],
    ['23505', false],
]);

it('detects graph transient failures by classification, not by text', function (string $code, bool $expected) {
    expect(is_graph_transient_failure(new Neo4jException([Neo4jError::fromMessageAndCode($code, 'whatever')])))->toBe($expected);
})->with([
    ['Neo.TransientError.Transaction.DeadlockDetected', true],
    ['Neo.TransientError.Transaction.LockAcquisitionTimeout', true],
    ['Neo.ClientError.Schema.ConstraintValidationFailed', false],
    ['Neo.ClientError.Statement.SyntaxError', false],
]);

it('escapes LIKE wildcards so a search matches them literally', function () {
    expect(escape_like('50%_off\\x'))->toBe('50\\%\\_off\\\\x');
});

it('splits graph migration files into statements, ignoring comments', function () {
    expect(GraphMigrator::statements("// comment; with semicolon\nCREATE INDEX a IF NOT EXISTS FOR (n:A) ON (n.x);\n\n// another\nCREATE INDEX b IF NOT EXISTS\n  FOR (n:B) ON (n.y);\n"))
        ->toBe([
            'CREATE INDEX a IF NOT EXISTS FOR (n:A) ON (n.x)',
            "CREATE INDEX b IF NOT EXISTS\n  FOR (n:B) ON (n.y)",
        ]);
});
