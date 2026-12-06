<?php

use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\Reading\ShelfItem;
use App\Models\User;

/**
 * Leitor (novo, se não vier) com o livro marcado como lido: só assim avalia.
 */
function readerWhoRead(Book $book, ?User $user = null): User {
    $user ??= User::factory()->create();
    ShelfItem::factory()->read()->for($user)->for($book)->create();

    return $user;
}

describe('POST /api/books/{id}/reviews', function () {
    it('publishes a review with the exact shape', function () {
        $user = User::factory()->create(['name' => 'Ana']);
        $book = Book::factory()->create(['title' => 'Dom Casmurro', 'author' => 'Machado de Assis']);
        readerWhoRead($book, $user);

        $response = $this->withToken(accessToken($user))
            ->postJson("/api/books/{$book->id}/reviews", ['rating' => 5, 'body' => '  Capitu! ']);

        $response->assertCreated()
            ->assertJsonPath('message.pt-br', 'Avaliação publicada.')
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.body', 'Capitu!')
            ->assertJsonPath('data.user', ['id' => $user->id, 'name' => 'Ana', 'avatar_url' => null])
            ->assertJsonPath('data.book.title', 'Dom Casmurro');

        expect(array_keys($response->json('data')))->toBe(['id', 'rating', 'body', 'user', 'book', 'created_at', 'updated_at'])
            ->and(array_keys($response->json('data.book')))->toBe(['id', 'title', 'author', 'cover_url']);
    });

    it('accepts a rating without text', function () {
        $book = Book::factory()->create();

        $this->withToken(accessToken(readerWhoRead($book)))->postJson("/api/books/{$book->id}/reviews", ['rating' => 3])
            ->assertCreated()
            ->assertJsonPath('data.body', null);
    });

    it('validates the rating', function (mixed $rating) {
        $book = Book::factory()->create();

        $this->withToken(accessToken(readerWhoRead($book)))->postJson("/api/books/{$book->id}/reviews", ['rating' => $rating])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'The rating must be a whole number from 1 to 5.');
    })->with([0, 6, 4.5, 'five', null]);

    it('allows one review per user and book (409 on the second)', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        readerWhoRead($book, $user);
        Review::factory()->for($user)->for($book)->create();

        $this->withToken(accessToken($user))->postJson("/api/books/{$book->id}/reviews", ['rating' => 2])
            ->assertConflict()
            ->assertJsonPath('message.en-us', 'You have already reviewed this book. Edit your review instead.');
    });

    it('answers 404 for an unknown book', function (string $id) {
        $this->withToken(accessToken())->postJson("/api/books/{$id}/reviews", ['rating' => 2])
            ->assertNotFound()
            ->assertJsonPath('message.en-us', 'Book not found.');
    })->with(['999999', 'abc']);

    it('requires a session', function () {
        $book = Book::factory()->create();

        $this->postJson("/api/books/{$book->id}/reviews", ['rating' => 2])->assertUnauthorized();
    });

    it('only lets a reader who marked the book as read review it (422 otherwise)', function (?string $status) {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        if ($status) {
            ShelfItem::factory()->for($user)->for($book)->create(['status' => $status]);
        }

        $this->withToken(accessToken($user))->postJson("/api/books/{$book->id}/reviews", ['rating' => 4])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Mark the book as read before reviewing it.');

        expect(Review::query()->count())->toBe(0);
    })->with([null, 'reading', 'want_to_read']);

    it('keeps the review when the book leaves "read" (the reader may be rereading)', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $token = accessToken(readerWhoRead($book, $user));
        $this->withToken($token)->postJson("/api/books/{$book->id}/reviews", ['rating' => 4])->assertCreated();

        $this->withToken($token)->putJson("/api/books/{$book->id}/shelf", ['status' => 'reading'])->assertOk();
        $this->withToken($token)->deleteJson("/api/books/{$book->id}/shelf")->assertOk();

        expect(Review::query()->where('user_id', $user->id)->count())->toBe(1);
        $review = Review::query()->where('user_id', $user->id)->firstOrFail();
        $this->withToken($token)->putJson("/api/reviews/{$review->id}", ['rating' => 5])->assertOk();
    });

    it('has no comments: reviews are not conversations', function () {
        $review = Review::factory()->create();

        $this->withToken(accessToken())->postJson("/api/reviews/{$review->id}/comments", ['body' => 'Discordo'])->assertNotFound();
    });

    it('answers 500 with the specific message when the database fails', function () {
        $book = Book::factory()->create();
        $token = accessToken(readerWhoRead($book));
        failTable('reviews');

        $this->withToken($token)->postJson("/api/books/{$book->id}/reviews", ['rating' => 2])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error publishing the review.');
    });
});

describe('GET /api/books/{id}/reviews', function () {
    it('lists the reviews of a book publicly, newest first', function () {
        $book = Book::factory()->create();
        $old = Review::factory()->for($book)->create(['created_at' => now()->subDay()]);
        $new = Review::factory()->for($book)->create();
        Review::factory()->create();

        $response = $this->getJson("/api/books/{$book->id}/reviews")->assertOk();

        expect(array_column($response->json('data.items'), 'id'))->toBe([$new->id, $old->id])
            ->and($response->json('data.meta.total'))->toBe(2);
    });

    it('answers 404 for an unknown book', function () {
        $this->getJson('/api/books/999999/reviews')->assertNotFound();
    });
});

describe('GET /api/books/{id}/reviews/mine', function () {
    it('returns the review of the signed-in user, or 404 when there is none', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $other = Book::factory()->create();
        $review = Review::factory()->for($user)->for($book)->create();

        $this->withToken(accessToken($user))->getJson("/api/books/{$book->id}/reviews/mine")->assertOk()->assertJsonPath('data.id', $review->id);
        $this->withToken(accessToken($user))->getJson("/api/books/{$other->id}/reviews/mine")->assertNotFound()->assertJsonPath('message.en-us', 'Review not found.');
        $this->withToken(accessToken($user))->getJson('/api/books/abc/reviews/mine')->assertNotFound();
    });
});

describe('PUT /api/reviews/{id}', function () {
    it('lets the author change the rating and the text', function () {
        $user = User::factory()->create();
        $review = Review::factory()->for($user)->create(['rating' => 2, 'body' => 'Meh']);

        $this->withToken(accessToken($user))->putJson("/api/reviews/{$review->id}", ['rating' => 4])
            ->assertOk()
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.body', null);
    });

    it('is forbidden to anyone else, admins included', function () {
        $review = Review::factory()->create();

        $this->withToken(accessToken())->putJson("/api/reviews/{$review->id}", ['rating' => 1])
            ->assertForbidden()
            ->assertJsonPath('message.en-us', 'Only the author can change this review.');
        $this->withToken(accessToken(User::factory()->admin()->create()))->putJson("/api/reviews/{$review->id}", ['rating' => 1])->assertForbidden();
    });

    it('answers 404 for an unknown review', function () {
        $this->withToken(accessToken())->putJson('/api/reviews/999999', ['rating' => 1])->assertNotFound();
    });
});

describe('DELETE /api/reviews/{id}', function () {
    it('lets the author or an admin delete, nobody else', function () {
        $author = User::factory()->create();
        $mine = Review::factory()->for($author)->create();
        $other = Review::factory()->create();

        $this->withToken(accessToken($author))->deleteJson("/api/reviews/{$other->id}")->assertForbidden();
        $this->withToken(accessToken($author))->deleteJson("/api/reviews/{$mine->id}")->assertOk()->assertJsonPath('message.en-us', 'Review deleted.');
        $this->withToken(accessToken(User::factory()->admin()->create()))->deleteJson("/api/reviews/{$other->id}")->assertOk();

        expect(Review::query()->count())->toBe(0);
    });

    it('answers 404 for an unknown review', function () {
        $this->withToken(accessToken())->deleteJson('/api/reviews/abc')->assertNotFound();
    });
});
