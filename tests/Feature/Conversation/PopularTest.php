<?php

use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\User;
use Illuminate\Support\Carbon;

describe('GET /api/topics/popular', function () {
    it('ranks topics by comments made in the period, at any depth, ignoring removed ones', function () {
        Carbon::setTestNow('2026-11-01 10:00:00');
        $old_hit = createTopic(User::factory()->create(), ['title' => 'Antigo']);
        foreach (range(1, 5) as $i) {
            reply(User::factory()->create(), $old_hit['id']);
        }

        Carbon::setTestNow('2026-12-01 10:00:00');
        $deep = createTopic(User::factory()->create(), ['title' => 'Profundo']);
        $a = reply(User::factory()->create(), $deep['id']);
        $b = reply(User::factory()->create(), $deep['id'], $a['id']);
        reply(User::factory()->create(), $deep['id'], $b['id']);
        $light = createTopic(User::factory()->create(), ['title' => 'Leve']);
        $author = User::factory()->create();
        reply(User::factory()->create(), $light['id']);
        $removed = reply($author, $light['id']);
        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$light['id']}/comments/{$removed['id']}")->assertOk();
        createTopic(User::factory()->create(), ['title' => 'Silencioso']);

        $week = $this->getJson('/api/topics/popular?period=7')->assertOk();
        $quarter = $this->getJson('/api/topics/popular?period=90&limit=1')->assertOk();
        Carbon::setTestNow();

        expect(array_column(array_column($week->json('data'), 'topic'), 'title'))->toBe(['Profundo', 'Leve'])
            ->and(array_column($week->json('data'), 'score'))->toBe([3, 1])
            ->and(array_keys($week->json('data.0')))->toBe(['topic', 'score'])
            ->and(array_column(array_column($quarter->json('data'), 'topic'), 'title'))->toBe(['Antigo']);
    });
});

describe('GET /api/books/popular', function () {
    it('adds reviews (Postgres) and topics plus comments (Neo4j) about each book in the period', function () {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $talked = Book::factory()->create(['title' => 'Conversado']);
        $reviewed = Book::factory()->create(['title' => 'Avaliado']);
        $both = Book::factory()->create(['title' => 'Os dois']);
        Book::factory()->create(['title' => 'Esquecido']);

        $topic = createTopic(User::factory()->create(), ['book_id' => $talked->id]);
        reply(User::factory()->create(), $topic['id']);
        reply(User::factory()->create(), $topic['id']);
        Review::factory()->count(2)->for($reviewed)->create();
        Review::factory()->for($both)->create();
        createTopic(User::factory()->create(), ['book_id' => $both->id]);
        Review::factory()->for($both)->create(['created_at' => now()->subDays(40)]);

        $response = $this->getJson('/api/books/popular?period=30')->assertOk();
        Carbon::setTestNow();

        expect(array_column(array_column($response->json('data'), 'book'), 'title'))->toBe(['Conversado', 'Avaliado', 'Os dois'])
            ->and($response->json('data.0'))->toMatchArray(['score' => 3, 'activity' => ['reviews' => 0, 'topics' => 1, 'comments' => 2]])
            ->and($response->json('data.1.activity'))->toBe(['reviews' => 2, 'topics' => 0, 'comments' => 0])
            ->and($response->json('data.2.activity'))->toBe(['reviews' => 1, 'topics' => 1, 'comments' => 0])
            // O livro inteiro vem junto, com a média de todas as avaliações (não só as da janela).
            ->and($response->json('data.2.book.reviews_count'))->toBe(2)
            ->and(array_keys($response->json('data.0')))->toBe(['book', 'score', 'activity']);
    });

    it('falls back to the defaults for an invalid period or limit', function () {
        Review::factory()->count(3)->create();

        $this->getJson('/api/books/popular?period=5&limit=0')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/books/popular?limit=2')->assertOk()->assertJsonCount(2, 'data');
    });
});
