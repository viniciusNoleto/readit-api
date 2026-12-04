<?php

use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\User;

describe('POST /api/books', function () {
    it('lets an admin add a book to the catalog, with the exact shape', function () {
        $user = User::factory()->admin()->create();

        $response = $this->withToken(accessToken($user))->postJson('/api/books', [
            'title' => '  Dom Casmurro ',
            'author' => 'Machado de Assis',
            'isbn' => '978-85-359-0277-1',
            'description' => '   ',
            'published_year' => 1899,
            'cover_url' => 'https://example.com/dom-casmurro.jpg',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message.pt-br', 'Livro adicionado ao catálogo.')
            ->assertJsonPath('data.title', 'Dom Casmurro')
            ->assertJsonPath('data.isbn', '9788535902771')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.reviews_count', 0)
            ->assertJsonPath('data.rating_average', null)
            ->assertJsonPath('data.created_by_user_id', $user->id);

        expect(array_keys($response->json('data')))->toBe([
            'id', 'title', 'author', 'isbn', 'description', 'published_year', 'cover_url',
            'reviews_count', 'rating_average', 'topics_count', 'created_by_user_id', 'created_at', 'updated_at',
        ])->and($response->json('data.id'))->toBeInt();
    });

    it('requires a session', function () {
        $this->postJson('/api/books', ['title' => 'X', 'author' => 'Y'])->assertUnauthorized();
    });

    it('forbids a regular reader from adding books, because the catalog is curated by admins', function () {
        $this->withToken(accessToken(User::factory()->create()))
            ->postJson('/api/books', ['title' => 'Dom Casmurro', 'author' => 'Machado de Assis'])
            ->assertForbidden()
            ->assertJsonPath('data', null);

        expect(Book::query()->count())->toBe(0);
    });

    it('validates the payload', function (array $payload, string $message) {
        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->postJson('/api/books', [...['title' => 'Dom Casmurro', 'author' => 'Machado'], ...$payload])
            ->assertUnprocessable()
            ->assertJsonPath('data', null)
            ->assertJsonPath('message.en-us', $message);
    })->with([
        'missing title' => [['title' => null], 'Title and author are required.'],
        'blank author' => [['author' => '   '], 'Title and author are required.'],
        'long title' => [['title' => str_repeat('a', 256)], 'The title can have at most 255 characters.'],
        'isbn with 11 digits' => [['isbn' => '12345678901'], 'Invalid ISBN. Use 10 or 13 digits.'],
        'isbn with letters' => [['isbn' => '978853590277A'], 'Invalid ISBN. Use 10 or 13 digits.'],
        'year as text' => [['published_year' => 'old'], 'Invalid publication year.'],
        'year in the far future' => [['published_year' => 3000], 'Invalid publication year.'],
        'cover not a url' => [['cover_url' => 'javascript:alert(1)'], 'Invalid cover address. Use an http or https URL.'],
    ]);

    it('accepts an ISBN-10 ending in X', function () {
        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->postJson('/api/books', ['title' => 'A', 'author' => 'B', 'isbn' => '0-8044-2957-x'])
            ->assertCreated()
            ->assertJsonPath('data.isbn', '080442957X');
    });

    it('rejects an ISBN already in the catalog, written either way', function () {
        Book::factory()->create(['isbn' => '9788535902771']);

        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->postJson('/api/books', ['title' => 'A', 'author' => 'B', 'isbn' => '978 85 359 0277 1'])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'A book with this ISBN already exists.');
    });

    it('answers 500 with the specific message when the database fails', function () {
        $token = accessToken(User::factory()->admin()->create());
        failTable('books');

        $this->withToken($token)->postJson('/api/books', ['title' => 'A', 'author' => 'B'])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error adding the book.');
    });
});

describe('GET /api/books', function () {
    it('lists the catalog publicly, paginated, with ratings', function () {
        $book = Book::factory()->create(['title' => 'Alpha']);
        Book::factory()->create(['title' => 'Beta']);
        Review::factory()->for($book)->create(['rating' => 4]);
        Review::factory()->for($book)->create(['rating' => 5]);

        $response = $this->getJson('/api/books?per_page=1')->assertOk();

        expect(array_keys($response->json('data')))->toBe(['items', 'meta'])
            ->and($response->json('data.meta'))->toBe(['page' => 1, 'per_page' => 1, 'total' => 2, 'last_page' => 2])
            ->and($response->json('data.items.0.title'))->toBe('Alpha')
            ->and($response->json('data.items.0.reviews_count'))->toBe(2)
            ->and($response->json('data.items.0.rating_average'))->toBe('4.50');
    });

    it('searches title, author or ISBN, matching LIKE wildcards literally', function () {
        Book::factory()->create(['title' => '100% Machado', 'author' => 'Vários']);
        Book::factory()->create(['title' => '1000 poemas', 'author' => 'Outro']);
        Book::factory()->create(['title' => 'Quincas Borba', 'author' => 'Machado de Assis', 'isbn' => '9788535902771']);

        $titles = fn(string $search) => array_column($this->getJson('/api/books?search=' . urlencode($search))->json('data.items'), 'title');

        expect($titles('100%'))->toBe(['100% Machado'])
            ->and($titles('machado'))->toBe(['100% Machado', 'Quincas Borba'])
            ->and($titles('978-85-359-0277-1'))->toBe(['Quincas Borba']);
    });

    it('sorts by rating (unrated last), by number of reviews and by most recent', function () {
        $unrated = Book::factory()->create(['title' => 'Unrated', 'created_at' => now()]);
        $good = Book::factory()->create(['title' => 'Good', 'created_at' => now()->subDay()]);
        $popular = Book::factory()->create(['title' => 'Popular', 'created_at' => now()->subDays(2)]);
        Review::factory()->for($good)->create(['rating' => 5]);
        Review::factory()->count(3)->for($popular)->create(['rating' => 3]);

        $titles = fn(string $sort) => array_column($this->getJson("/api/books?sort={$sort}")->json('data.items'), 'title');

        expect($titles('rating'))->toBe(['Good', 'Popular', 'Unrated'])
            ->and($titles('reviews'))->toBe(['Popular', 'Good', 'Unrated'])
            ->and($titles('recent'))->toBe(['Unrated', 'Good', 'Popular'])
            ->and($titles('nonsense'))->toBe(['Good', 'Popular', 'Unrated']);

        expect($unrated->exists)->toBeTrue();
    });

    it('breaks ties in the number of reviews by the highest average', function () {
        $loved = Book::factory()->create(['title' => 'Loved']);
        $liked = Book::factory()->create(['title' => 'Liked']);
        $most = Book::factory()->create(['title' => 'Most reviewed']);
        Review::factory()->count(2)->for($liked)->create(['rating' => 3]);
        Review::factory()->count(2)->for($loved)->create(['rating' => 5]);
        Review::factory()->count(3)->for($most)->create(['rating' => 1]);

        expect(array_column($this->getJson('/api/books?sort=reviews')->json('data.items'), 'title'))
            ->toBe(['Most reviewed', 'Loved', 'Liked']);
    });
});

describe('GET /api/books/{id}', function () {
    it('shows the book with the number of topics from the graph', function () {
        $book = Book::factory()->create();
        createTopic(User::factory()->create(), ['book_id' => $book->id]);
        createTopic(User::factory()->create(), ['book_id' => $book->id]);
        createTopic(User::factory()->create());

        $this->getJson("/api/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.topics_count', 2);
    });

    it('answers 404 for an unknown or invalid id', function (string $id) {
        $this->getJson("/api/books/{$id}")->assertNotFound()->assertJsonPath('message.en-us', 'Book not found.');
    })->with(['999999', 'abc', '-1']);
});

describe('PUT /api/books/{id}', function () {
    it('lets an admin fix a book', function () {
        $book = Book::factory()->create(['title' => 'Dom Casmuro']);

        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->putJson("/api/books/{$book->id}", ['title' => 'Dom Casmurro', 'author' => 'Machado de Assis'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Dom Casmurro')
            ->assertJsonPath('message.en-us', 'Book updated.');
    });

    it('is forbidden to regular users, even to whoever added the book', function () {
        $user = User::factory()->create();
        $book = Book::factory()->create(['created_by_user_id' => $user->id]);

        $this->withToken(accessToken($user))
            ->putJson("/api/books/{$book->id}", ['title' => 'X', 'author' => 'Y'])
            ->assertForbidden();
    });

    it('rejects an ISBN taken by another book', function () {
        Book::factory()->create(['isbn' => '9788535902771']);
        $book = Book::factory()->create();

        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->putJson("/api/books/{$book->id}", ['title' => 'X', 'author' => 'Y', 'isbn' => '9788535902771'])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'A book with this ISBN already exists.');
    });

    it('answers 404 for an unknown book', function () {
        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->putJson('/api/books/999999', ['title' => 'X', 'author' => 'Y'])
            ->assertNotFound();
    });
});

describe('DELETE /api/books/{id}', function () {
    it('lets an admin delete a book nobody talked about', function () {
        $book = Book::factory()->create();

        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->deleteJson("/api/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('message.en-us', 'Book deleted.');

        expect(Book::query()->find($book->id))->toBeNull();
    });

    it('keeps a book that has topics in the graph (409)', function () {
        $book = Book::factory()->create();
        createTopic(User::factory()->create(), ['book_id' => $book->id]);

        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->deleteJson("/api/books/{$book->id}")
            ->assertConflict()
            ->assertJsonPath('message.en-us', 'This book has discussion topics and cannot be deleted.');

        expect(Book::query()->find($book->id))->not->toBeNull();
    });

    it('keeps a book that has reviews (409)', function () {
        $book = Book::factory()->create();
        Review::factory()->for($book)->create();

        $this->withToken(accessToken(User::factory()->admin()->create()))
            ->deleteJson("/api/books/{$book->id}")
            ->assertConflict()
            ->assertJsonPath('message.en-us', 'This book has reviews and cannot be deleted.');
    });

    it('is forbidden to regular users and 404 for unknown ids', function () {
        $book = Book::factory()->create();

        $this->withToken(accessToken())->deleteJson("/api/books/{$book->id}")->assertForbidden();
        $this->withToken(accessToken(User::factory()->admin()->create()))->deleteJson('/api/books/abc')->assertNotFound();
    });
});
