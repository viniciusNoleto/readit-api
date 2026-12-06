<?php

use App\Base\Graph\Graph;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Support\Carbon;

describe('POST /api/topics', function () {
    it('creates the root of a public conversation in the graph, with the exact shape', function () {
        $user = User::factory()->create(['name' => 'Ana']);
        $book = Book::factory()->create(['title' => 'Dom Casmurro']);

        $response = $this->withToken(accessToken($user))->postJson('/api/topics', [
            'title' => '  Capitu traiu? ',
            'body' => 'Vamos discutir.',
            'book_id' => $book->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('message.pt-br', 'Tópico criado.')
            ->assertJsonPath('data.title', 'Capitu traiu?')
            ->assertJsonPath('data.book', ['id' => $book->id, 'title' => 'Dom Casmurro'])
            ->assertJsonPath('data.author', ['id' => $user->id, 'name' => 'Ana', 'avatar_url' => null])
            ->assertJsonPath('data.replies_count', 0)
            ->assertJsonPath('data.comments_count', 0);

        expect(array_keys($response->json('data')))->toBe(['id', 'title', 'body', 'book', 'author', 'replies_count', 'comments_count', 'created_at', 'last_activity_at'])
            ->and(parse_uuid($response->json('data.id')))->not->toBeNull();

        $node = app(Graph::class)->read('MATCH (t:Topic:Node {id: $id}) RETURN t.book_id AS book_id', ['id' => $response->json('data.id')]);
        expect($node)->toBe([['book_id' => $book->id]]);
    });

    it('creates a general topic, about no book', function () {
        $this->withToken(accessToken())->postJson('/api/topics', ['title' => 'Indicações?', 'body' => 'Qual o próximo?'])
            ->assertCreated()
            ->assertJsonPath('data.book', null);
    });

    it('validates the payload', function (array $payload, string $message) {
        $this->withToken(accessToken())
            ->postJson('/api/topics', [...['title' => 'T', 'body' => 'B'], ...$payload])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', $message);
    })->with([
        'missing title' => [['title' => null], 'Title and text are required.'],
        'blank body' => [['body' => '   '], 'Title and text are required.'],
        'long title' => [['title' => str_repeat('a', 201)], 'The title can have at most 200 characters.'],
        'book id not a number' => [['book_id' => 'abc'], 'Book not found for this topic.'],
    ]);

    it('rejects a book that does not exist (no foreign key across databases: the action checks)', function () {
        $this->withToken(accessToken())->postJson('/api/topics', ['title' => 'T', 'body' => 'B', 'book_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Book not found for this topic.');

        expect(app(Graph::class)->read('MATCH (t:Topic) RETURN count(t) AS total')[0]['total'])->toBe(0);
    });

    it('requires a session', function () {
        $this->postJson('/api/topics', ['title' => 'T', 'body' => 'B'])->assertUnauthorized();
    });

    it('answers 500 with the specific message when the graph is down, writing nothing in Postgres', function () {
        $token = accessToken();
        config(['graph.uri' => 'bolt://127.0.0.1:1']);
        app(Graph::class)->disconnect();

        $this->withToken($token)->postJson('/api/topics', ['title' => 'T', 'body' => 'B'])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error creating the topic.');

        config(['graph.uri' => config('graph.testing_uri')]);
        app(Graph::class)->disconnect();
    });
});

describe('GET /api/topics', function () {
    it('lists every topic publicly, most recent activity first, with the book title', function () {
        $book = Book::factory()->create(['title' => 'Dom Casmurro']);
        Carbon::setTestNow('2026-12-01 10:00:00');
        $old = createTopic(User::factory()->create(), ['title' => 'Antigo', 'book_id' => $book->id]);
        Carbon::setTestNow('2026-12-01 11:00:00');
        $new = createTopic(User::factory()->create(), ['title' => 'Novo']);
        Carbon::setTestNow('2026-12-01 12:00:00');
        reply(User::factory()->create(), $old['id']);
        Carbon::setTestNow();

        $activity = $this->getJson('/api/topics')->assertOk();
        $recent = $this->getJson('/api/topics?sort=recent&per_page=1')->assertOk();

        expect(array_column($activity->json('data.items'), 'title'))->toBe(['Antigo', 'Novo'])
            ->and($activity->json('data.items.0.book.title'))->toBe('Dom Casmurro')
            ->and($activity->json('data.items.0.comments_count'))->toBe(1)
            ->and(array_column($recent->json('data.items'), 'id'))->toBe([$new['id']])
            ->and($recent->json('data.meta'))->toBe(['page' => 1, 'per_page' => 1, 'total' => 2, 'last_page' => 2]);
    });

    it('sorts by popular: more different people commenting in the last 7 days first, then activity', function () {
        $busy = createTopic(User::factory()->create(), ['title' => 'Muita gente']);
        $chatty = createTopic(User::factory()->create(), ['title' => 'Uma pessoa falando muito']);
        $quiet = createTopic(User::factory()->create(), ['title' => 'Sem comentários']);

        Carbon::setTestNow(now()->subDays(10));
        $stale = createTopic(User::factory()->create(), ['title' => 'Antiga']);
        foreach (range(1, 3) as $ignored) {
            reply(User::factory()->create(), $stale['id']);
        }
        Carbon::setTestNow();

        reply(User::factory()->create(), $busy['id']);
        reply(User::factory()->create(), $busy['id']);
        $talker = User::factory()->create();
        foreach (range(1, 3) as $ignored) {
            reply($talker, $chatty['id']);
        }

        $popular = $this->getJson('/api/topics?sort=popular')->assertOk();

        // Os três comentários antigos não contam: a antiga fica atrás até da sem comentários (atividade mais recente).
        expect(array_column($popular->json('data.items'), 'id'))->toBe([$busy['id'], $chatty['id'], $quiet['id'], $stale['id']])
            ->and($popular->json('data.meta.total'))->toBe(4);
    });
});

describe('GET /api/books/{id}/topics', function () {
    it('lists only the topics of that book', function () {
        $book = Book::factory()->create();
        $mine = createTopic(User::factory()->create(), ['book_id' => $book->id]);
        createTopic(User::factory()->create(), ['book_id' => Book::factory()->create()->id]);
        createTopic(User::factory()->create());

        $response = $this->getJson("/api/books/{$book->id}/topics")->assertOk();

        expect(array_column($response->json('data.items'), 'id'))->toBe([$mine['id']])
            ->and($response->json('data.meta.total'))->toBe(1);
    });

    it('answers 404 for an unknown book', function (string $id) {
        $this->getJson("/api/books/{$id}/topics")->assertNotFound()->assertJsonPath('message.en-us', 'Book not found.');
    })->with(['999999', 'abc']);
});

describe('GET /api/topics/{id}', function () {
    it('opens the root with nested replies up to the requested depth and the realtime channel', function () {
        $topic = createTopic(User::factory()->create());
        $a = reply(User::factory()->create(), $topic['id'], null, 'A');
        $a1 = reply(User::factory()->create(), $topic['id'], $a['id'], 'A1');
        reply(User::factory()->create(), $topic['id'], $a1['id'], 'A1a');
        reply(User::factory()->create(), $topic['id'], null, 'B');

        $response = $this->getJson("/api/topics/{$topic['id']}?depth=2")->assertOk();

        expect(array_keys($response->json('data')))->toBe(['topic', 'node', 'ancestors', 'replies', 'channel'])
            ->and($response->json('data.node'))->toBeNull()
            ->and($response->json('data.ancestors'))->toBe([])
            ->and($response->json('data.channel'))->toBe("nodes.{$topic['id']}")
            ->and($response->json('data.topic.replies_count'))->toBe(2)
            ->and($response->json('data.topic.comments_count'))->toBe(4)
            ->and(array_column($response->json('data.replies'), 'body'))->toBe(['A', 'B'])
            ->and(array_column($response->json('data.replies.0.replies'), 'body'))->toBe(['A1'])
            ->and($response->json('data.replies.0.replies.0.replies_count'))->toBe(1)
            // Fora da profundidade pedida: não carregado (o app pede pela listagem de respostas).
            ->and($response->json('data.replies.0.replies.0.replies'))->toBeNull()
            ->and($response->json('data.replies.1.replies'))->toBe([]);

        expect(array_keys($response->json('data.replies.0')))->toBe([
            'id', 'topic_id', 'parent_id', 'path', 'depth', 'body', 'author', 'is_deleted', 'replies_count', 'created_at', 'replies',
        ]);
    });

    it('limits the replies per node', function () {
        $topic = createTopic(User::factory()->create());

        foreach (range(1, 3) as $i) {
            reply(User::factory()->create(), $topic['id'], null, "R{$i}");
        }

        $response = $this->getJson("/api/topics/{$topic['id']}?limit=2")->assertOk();

        expect(array_column($response->json('data.replies'), 'body'))->toBe(['R1', 'R2'])
            ->and($response->json('data.topic.replies_count'))->toBe(3);
    });

    it('answers 404 for an unknown or invalid id', function (string $id) {
        $this->getJson("/api/topics/{$id}")->assertNotFound()->assertJsonPath('message.en-us', 'Topic not found.');
    })->with(['0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192', 'abc', '1']);
});

describe('GET /api/topics/{id}/comments/{comment_id}', function () {
    it('opens a deep node with the path from the root and the replies below it', function () {
        $topic = createTopic(User::factory()->create());
        $level1 = reply(User::factory()->create(), $topic['id'], null, 'nível 1');
        $level2 = reply(User::factory()->create(), $topic['id'], $level1['id'], 'nível 2');
        $level3 = reply(User::factory()->create(), $topic['id'], $level2['id'], 'nível 3');
        $level4 = reply(User::factory()->create(), $topic['id'], $level3['id'], 'nível 4');

        $response = $this->getJson("/api/topics/{$topic['id']}/comments/{$level3['id']}")->assertOk();

        expect($response->json('data.node.body'))->toBe('nível 3')
            ->and($response->json('data.node.depth'))->toBe(3)
            ->and($response->json('data.node.path'))->toBe([$topic['id'], $level1['id'], $level2['id']])
            ->and(array_column($response->json('data.ancestors'), 'body'))->toBe(['nível 1', 'nível 2'])
            ->and(array_column($response->json('data.replies'), 'id'))->toBe([$level4['id']])
            ->and($response->json('data.channel'))->toBe("nodes.{$level3['id']}");
    });

    it('answers 404 for a comment of another topic or an invalid id', function () {
        $topic = createTopic(User::factory()->create());
        $other = createTopic(User::factory()->create());
        $comment = reply(User::factory()->create(), $other['id']);

        $this->getJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")->assertNotFound()->assertJsonPath('message.en-us', 'Comment not found.');
        $this->getJson("/api/topics/{$topic['id']}/comments/abc")->assertNotFound();
    });
});

describe('GET /api/topics/{id}/replies', function () {
    it('pages through the direct replies of a node, oldest first', function () {
        $topic = createTopic(User::factory()->create());
        $parent = reply(User::factory()->create(), $topic['id']);

        foreach (range(1, 3) as $i) {
            reply(User::factory()->create(), $topic['id'], $parent['id'], "R{$i}");
        }

        $page2 = $this->getJson("/api/topics/{$topic['id']}/replies?parent_id={$parent['id']}&per_page=2&page=2")->assertOk();
        $root = $this->getJson("/api/topics/{$topic['id']}/replies")->assertOk();

        expect(array_column($page2->json('data.items'), 'body'))->toBe(['R3'])
            ->and($page2->json('data.meta'))->toBe(['page' => 2, 'per_page' => 2, 'total' => 3, 'last_page' => 2])
            ->and(array_column($root->json('data.items'), 'id'))->toBe([$parent['id']]);
    });

    it('answers 404 for an unknown topic or parent', function () {
        $topic = createTopic(User::factory()->create());

        $this->getJson('/api/topics/0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192/replies')->assertNotFound();
        $this->getJson("/api/topics/{$topic['id']}/replies?parent_id=0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192")->assertNotFound()->assertJsonPath('message.en-us', 'Comment not found.');
        $this->getJson("/api/topics/{$topic['id']}/replies?parent_id=abc")->assertNotFound();
    });
});
