<?php

use App\Models\Catalog\Book;
use App\Models\Reading\ShelfItem;
use App\Models\User;

describe('PUT /api/books/{id}/shelf', function () {
    it('puts the book on a shelf with the exact shape', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => 'Dom Casmurro', 'author' => 'Machado de Assis']);

        $response = $this->withToken(accessToken($user))->putJson("/api/books/{$book->id}/shelf", ['status' => 'want_to_read']);

        $response->assertOk()
            ->assertJsonPath('message.pt-br', 'Livro adicionado às suas futuras leituras.')
            ->assertJsonPath('data.status', 'want_to_read')
            ->assertJsonPath('data.book.title', 'Dom Casmurro');

        expect(array_keys($response->json('data')))->toBe(['status', 'book', 'updated_at'])
            ->and(array_keys($response->json('data.book')))->toBe(['id', 'title', 'author', 'cover_url']);
    });

    it('keeps the book on one shelf at a time', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $token = accessToken($user);

        foreach (['reading', 'read', 'want_to_read'] as $status) {
            $this->withToken($token)->putJson("/api/books/{$book->id}/shelf", ['status' => $status])->assertOk()->assertJsonPath('data.status', $status);
        }

        expect(ShelfItem::query()->where('user_id', $user->id)->pluck('status')->map->value->all())->toBe(['want_to_read']);
    });

    it('validates the shelf', function (mixed $status) {
        $book = Book::factory()->create();

        $this->withToken(accessToken())->putJson("/api/books/{$book->id}/shelf", ['status' => $status])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Choose reading, want to read or read.');
    })->with([null, 'finished', 3]);

    it('answers 404 for an unknown book and 401 without a session', function () {
        $this->withToken(accessToken())->putJson('/api/books/999999/shelf', ['status' => 'read'])->assertNotFound();
        $this->withToken(accessToken())->putJson('/api/books/abc/shelf', ['status' => 'read'])->assertNotFound();
        $this->withoutToken()->putJson('/api/books/1/shelf', ['status' => 'read'])->assertUnauthorized();
    });

    it('answers 500 with the specific message when the database fails', function () {
        $book = Book::factory()->create();
        $token = accessToken();
        failTable('shelf_items');

        $this->withToken($token)->putJson("/api/books/{$book->id}/shelf", ['status' => 'read'])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error updating the shelf.');
    });
});

describe('GET /api/books/{id}/shelf', function () {
    it('tells where the book is on my shelf, or 404 when it is not there', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        ShelfItem::factory()->read()->for($user)->for($book)->create();
        ShelfItem::factory()->create(['book_id' => $other = Book::factory()->create()->id]);

        $this->withToken(accessToken($user))->getJson("/api/books/{$book->id}/shelf")->assertOk()->assertJsonPath('data.status', 'read');
        $this->withToken(accessToken($user))->getJson("/api/books/{$other}/shelf")->assertNotFound()->assertJsonPath('message.en-us', 'This book is not on your shelf.');
        $this->withToken(accessToken($user))->getJson('/api/books/abc/shelf')->assertNotFound();
    });
});

describe('DELETE /api/books/{id}/shelf', function () {
    it('takes the book off the shelf, idempotently', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        ShelfItem::factory()->for($user)->for($book)->create();
        ShelfItem::factory()->for($book)->create();
        $token = accessToken($user);

        $this->withToken($token)->deleteJson("/api/books/{$book->id}/shelf")->assertOk()->assertJsonPath('message.en-us', 'Book removed from your shelf.');
        $this->withToken($token)->deleteJson("/api/books/{$book->id}/shelf")->assertOk();

        expect(ShelfItem::query()->where('user_id', $user->id)->count())->toBe(0)
            ->and(ShelfItem::query()->count())->toBe(1);
    });

    it('answers 404 for an unknown book', function () {
        $this->withToken(accessToken())->deleteJson('/api/books/999999/shelf')->assertNotFound();
    });
});

describe('GET /api/users/{id}/shelf', function () {
    it('lists a profile shelf publicly, last changed first, filtered by status', function () {
        $user = User::factory()->create();
        $old = ShelfItem::factory()->for($user)->for(Book::factory()->state(['title' => 'Antigo']))->create(['updated_at' => now()->subDays(2)]);
        $new = ShelfItem::factory()->for($user)->for(Book::factory()->state(['title' => 'Novo']))->create();
        ShelfItem::factory()->read()->for($user)->create();
        ShelfItem::factory()->create();

        $this->getJson("/api/users/{$user->id}/shelf?status=reading")->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.items.0.book.id', $new->book_id)
            ->assertJsonPath('data.items.1.book.id', $old->book_id);
        $this->getJson("/api/users/{$user->id}/shelf?status=read")->assertJsonPath('data.meta.total', 1);
        $this->getJson("/api/users/{$user->id}/shelf")->assertJsonPath('data.meta.total', 3);
        $this->getJson('/api/users/999999/shelf')->assertNotFound();
    });
});

describe('reading diary and shelf', function () {
    it('puts a book on "reading" when the reader logs it, unless it is already read', function (?string $before, string $after) {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        if ($before) {
            ShelfItem::factory()->for($user)->for($book)->create(['status' => $before]);
        }

        $this->withToken(accessToken($user))
            ->postJson('/api/reading-logs', ['book_id' => $book->id, 'read_on' => now()->toDateString(), 'pages' => 10])
            ->assertCreated();

        expect(ShelfItem::query()->where('user_id', $user->id)->sole()->status->value)->toBe($after);
    })->with([
        'off the shelf' => [null, 'reading'],
        'want to read' => ['want_to_read', 'reading'],
        'reading' => ['reading', 'reading'],
        'read' => ['read', 'read'],
    ]);

    it('goes away with the book', function () {
        $book = Book::factory()->create();
        ShelfItem::factory()->for($book)->create();

        $book->delete();

        expect(ShelfItem::query()->count())->toBe(0);
    });
});
