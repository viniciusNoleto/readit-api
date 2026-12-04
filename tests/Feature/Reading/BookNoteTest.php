<?php

use App\Models\Catalog\Book;
use App\Models\Reading\BookNote;
use App\Models\User;

describe('PUT /api/books/{id}/note', function () {
    it('saves the notes (trimmed, line breaks kept) with the exact shape and replaces them on the next save', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $token = accessToken($user);

        $response = $this->withToken($token)->putJson("/api/books/{$book->id}/note", ['body' => "  Cap. 1: Bentinho.\nCap. 2: Capitu.\n"]);

        $response->assertOk()
            ->assertJsonPath('message.pt-br', 'Anotações salvas.')
            ->assertJsonPath('data.book_id', $book->id)
            ->assertJsonPath('data.body', "Cap. 1: Bentinho.\nCap. 2: Capitu.");
        expect(array_keys($response->json('data')))->toBe(['book_id', 'body', 'updated_at']);

        $this->withToken($token)->putJson("/api/books/{$book->id}/note", ['body' => 'Cap. 2'])->assertJsonPath('data.body', 'Cap. 2');

        expect(BookNote::query()->where('user_id', $user->id)->pluck('body')->all())->toBe(['Cap. 2']);
    });

    it('deletes the notes when the text is empty', function (?string $body) {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $token = accessToken($user);
        $this->withToken($token)->putJson("/api/books/{$book->id}/note", ['body' => 'algo'])->assertOk();

        $this->withToken($token)->putJson("/api/books/{$book->id}/note", ['body' => $body])->assertOk()->assertJsonPath('data', null);

        expect(BookNote::query()->count())->toBe(0);
    })->with([null, '', "  \n "]);

    it('validates the text', function (array $payload) {
        $book = Book::factory()->create();

        $this->withToken(accessToken())->putJson("/api/books/{$book->id}/note", $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Notes can have at most 20000 characters.');
    })->with([
        'missing' => [[]],
        'too long' => [['body' => str_repeat('a', 20001)]],
        'not text' => [['body' => ['a']]],
    ]);

    it('answers 404 for an unknown book and 401 without a session', function () {
        $this->withToken(accessToken())->putJson('/api/books/999999/note', ['body' => 'x'])->assertNotFound();
        $this->withoutToken()->putJson('/api/books/1/note', ['body' => 'x'])->assertUnauthorized();
    });

    it('answers 500 with the specific message when the database fails', function () {
        $book = Book::factory()->create();
        $token = accessToken();
        failTable('book_notes');

        $this->withToken($token)->putJson("/api/books/{$book->id}/note", ['body' => 'x'])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error saving the notes.');
    });
});

describe('GET /api/books/{id}/note', function () {
    it('shows only my own notes (private), 404 when there are none', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->withToken(accessToken(User::factory()->create()))->putJson("/api/books/{$book->id}/note", ['body' => 'dos outros'])->assertOk();
        $token = accessToken($user);

        $this->withToken($token)->getJson("/api/books/{$book->id}/note")->assertNotFound()->assertJsonPath('message.en-us', 'You have no notes on this book yet.');

        $this->withToken($token)->putJson("/api/books/{$book->id}/note", ['body' => 'minhas'])->assertOk();
        $this->withToken($token)->getJson("/api/books/{$book->id}/note")->assertOk()->assertJsonPath('data.body', 'minhas');
        $this->withoutToken()->getJson("/api/books/{$book->id}/note")->assertUnauthorized();
    });
});
