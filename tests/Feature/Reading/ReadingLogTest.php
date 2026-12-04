<?php

use App\Models\Catalog\Book;
use App\Models\Reading\ReadingLog;
use App\Models\User;

describe('POST /api/reading-logs', function () {
    it('logs pages read on a day with the exact shape', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => 'Dom Casmurro', 'author' => 'Machado de Assis']);

        $response = $this->withToken(accessToken($user))
            ->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => '2026-11-30', 'pages' => 42]);

        $response->assertCreated()
            ->assertJsonPath('message.pt-br', 'Leitura registrada.')
            ->assertJsonPath('data.read_on', '2026-11-30')
            ->assertJsonPath('data.pages', 42)
            ->assertJsonPath('data.minutes', null)
            ->assertJsonPath('data.book.title', 'Dom Casmurro');

        expect(array_keys($response->json('data')))->toBe(['id', 'read_on', 'pages', 'minutes', 'book', 'created_at'])
            ->and(ReadingLog::query()->where('user_id', $user->id)->count())->toBe(1);
    });

    it('accepts minutes only (audiobooks) and both together', function (array $amount) {
        $book = Book::factory()->create();

        $this->withToken(accessToken())
            ->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => now()->toDateString(), ...$amount])
            ->assertCreated()
            ->assertJsonPath('data.minutes', $amount['minutes']);
    })->with([
        'minutes' => [['minutes' => 45]],
        'both' => [['pages' => 30, 'minutes' => 50]],
    ]);

    it('allows several entries for the same book and day', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $token = accessToken($user);

        foreach ([10, 20] as $pages) {
            $this->withToken($token)->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => '2026-11-30', 'pages' => $pages])->assertCreated();
        }

        expect(ReadingLog::query()->where('user_id', $user->id)->sum('pages'))->toBe(30);
    });

    it('requires pages or minutes', function () {
        $book = Book::factory()->create();

        $this->withToken(accessToken())->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => '2026-11-30'])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Enter the pages or the time you read.');
    });

    it('validates the amounts', function (array $amount, string $message) {
        $book = Book::factory()->create();

        $this->withToken(accessToken())->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => '2026-11-30', ...$amount])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', $message);
    })->with([
        [['pages' => 0], 'Pages must be a whole number from 1 to 2000.'],
        [['pages' => 2001], 'Pages must be a whole number from 1 to 2000.'],
        [['pages' => 'ten'], 'Pages must be a whole number from 1 to 2000.'],
        [['minutes' => 1441], 'Minutes must be a whole number from 1 to 1440.'],
        [['minutes' => 2.5], 'Minutes must be a whole number from 1 to 1440.'],
    ]);

    it('validates the day', function (mixed $day) {
        $book = Book::factory()->create();

        $this->withToken(accessToken())->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => $day, 'pages' => 10])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Enter a valid day (YYYY-MM-DD) that is not in the future.');
    })->with(fn() => [null, '30/11/2026', '2026-02-30', '1999-12-31', now()->addDays(3)->toDateString()]);

    it('answers 404 for an unknown book', function (mixed $id) {
        $this->withToken(accessToken())->postJson('/api/reading-logs', ['book_id' => $id, 'read_on' => '2026-11-30', 'pages' => 10])
            ->assertStatus(is_int($id) ? 404 : 422)
            ->assertJsonPath('message.en-us', 'Book not found.');
    })->with([999999, 'abc']);

    it('requires a session', function () {
        $this->postJson('/api/reading-logs', ['book_id' => 1, 'read_on' => '2026-11-30', 'pages' => 10])->assertUnauthorized();
    });

    it('answers 500 with the specific message when the database fails', function () {
        $book = Book::factory()->create();
        $token = accessToken();
        failTable('reading_logs');

        $this->withToken($token)->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => '2026-11-30', 'pages' => 10])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error logging the reading.');
    });
});

describe('GET /api/reading-logs', function () {
    it('lists only my entries in the range, in day order, with totals', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        ReadingLog::factory()->for($user)->for($book)->create(['read_on' => '2026-11-03', 'pages' => 20, 'minutes' => null]);
        ReadingLog::factory()->for($user)->for($book)->create(['read_on' => '2026-11-01', 'pages' => null, 'minutes' => 40]);
        ReadingLog::factory()->for($user)->for($book)->create(['read_on' => '2026-11-03', 'pages' => 5, 'minutes' => null]);
        ReadingLog::factory()->for($user)->for($book)->create(['read_on' => '2026-10-31', 'pages' => 99]);
        ReadingLog::factory()->create(['read_on' => '2026-11-02', 'pages' => 77]);

        $response = $this->withToken(accessToken($user))->getJson('/api/reading-logs?from=2026-11-01&to=2026-11-30');

        $response->assertOk()
            ->assertJsonPath('data.from', '2026-11-01')
            ->assertJsonPath('data.to', '2026-11-30')
            ->assertJsonPath('data.totals', ['pages' => 25, 'minutes' => 40, 'days' => 2]);

        expect(collect($response->json('data.items'))->pluck('read_on')->all())->toBe(['2026-11-01', '2026-11-03', '2026-11-03']);
    });

    it('defaults to the current month', function () {
        $this->withToken(accessToken())->getJson('/api/reading-logs')
            ->assertOk()
            ->assertJsonPath('data.from', now()->startOfMonth()->toDateString())
            ->assertJsonPath('data.to', now()->endOfMonth()->toDateString())
            ->assertJsonPath('data.items', []);
    });

    it('refuses an invalid or too long range', function (string $query) {
        $this->withToken(accessToken())->getJson("/api/reading-logs?{$query}")
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Enter a valid range of up to 93 days (from and to as YYYY-MM-DD).');
    })->with(['from=2026-11-30&to=2026-11-01', 'from=2026-01-01&to=2026-12-31', 'from=nope', 'from=2026-02-30']);

    it('requires a session', function () {
        $this->getJson('/api/reading-logs')->assertUnauthorized();
    });
});

describe('DELETE /api/reading-logs/{id}', function () {
    it('deletes my own entry', function () {
        $log = ReadingLog::factory()->create();

        $this->withToken(accessToken($log->user))->deleteJson("/api/reading-logs/{$log->id}")
            ->assertOk()
            ->assertJsonPath('message.en-us', 'Reading entry deleted.');

        expect(ReadingLog::query()->find($log->id))->toBeNull();
    });

    it('refuses someone else, even an admin (the diary is personal)', function () {
        $log = ReadingLog::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->withToken(accessToken($admin))->deleteJson("/api/reading-logs/{$log->id}")
            ->assertForbidden()
            ->assertJsonPath('message.en-us', 'Only the owner of the diary can change this entry.');
    });

    it('answers 404 for an unknown entry', function (string $id) {
        $this->withToken(accessToken())->deleteJson("/api/reading-logs/{$id}")
            ->assertNotFound()
            ->assertJsonPath('message.en-us', 'Reading entry not found.');
    })->with(['999999', 'abc']);
});

it('goes away with its book when the moderation deletes it', function () {
    $log = ReadingLog::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->withToken(accessToken($admin))->deleteJson("/api/books/{$log->book_id}")->assertOk();

    expect(ReadingLog::query()->find($log->id))->toBeNull();
});
