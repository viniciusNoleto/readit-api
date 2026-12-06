<?php

use App\Base\Graph\Graph;
use App\Events\Conversation\CommentCreated;
use App\Events\Conversation\CommentDeleted;
use App\Jobs\NotifyCommentParticipantsJob;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

describe('POST /api/topics/{id}/comments', function () {
    it('replies to the root with the exact shape and updates the counters', function () {
        $user = User::factory()->create(['name' => 'Ana']);
        $topic = createTopic(User::factory()->create());

        $response = $this->withToken(accessToken($user))
            ->postJson("/api/topics/{$topic['id']}/comments", ['body' => '  Primeira! ']);

        $response->assertCreated()
            ->assertJsonPath('message.pt-br', 'Comentário publicado.')
            ->assertJsonPath('data.topic_id', $topic['id'])
            ->assertJsonPath('data.parent_id', $topic['id'])
            ->assertJsonPath('data.path', [$topic['id']])
            ->assertJsonPath('data.depth', 1)
            ->assertJsonPath('data.body', 'Primeira!')
            ->assertJsonPath('data.author', ['id' => $user->id, 'name' => 'Ana', 'avatar_url' => null])
            ->assertJsonPath('data.is_deleted', false)
            ->assertJsonPath('data.replies_count', 0)
            ->assertJsonPath('data.replies', null);

        $this->getJson("/api/topics/{$topic['id']}")
            ->assertJsonPath('data.topic.replies_count', 1)
            ->assertJsonPath('data.topic.comments_count', 1);
    });

    it('treats the topic id as parent_id like a reply to the root', function () {
        $topic = createTopic(User::factory()->create());

        expect(reply(User::factory()->create(), $topic['id'], $topic['id'])['parent_id'])->toBe($topic['id']);
    });

    it('nests replies at any depth, each answering the innermost node', function () {
        $topic = createTopic(User::factory()->create());
        $parent = null;
        $path = [$topic['id']];

        foreach (range(1, 12) as $depth) {
            $comment = reply(User::factory()->create(), $topic['id'], $parent, "nível {$depth}");

            expect($comment['depth'])->toBe($depth)->and($comment['path'])->toBe($path);

            $path[] = $comment['id'];
            $parent = $comment['id'];
        }

        $this->getJson("/api/topics/{$topic['id']}")->assertJsonPath('data.topic.comments_count', 12)->assertJsonPath('data.topic.replies_count', 1);
        $this->getJson("/api/topics/{$topic['id']}/comments/{$parent}")->assertJsonCount(11, 'data.ancestors');
    });

    it('copies the book of the topic to the comment (popular books count it)', function () {
        $book = Book::factory()->create();
        $topic = createTopic(User::factory()->create(), ['book_id' => $book->id]);
        $comment = reply(User::factory()->create(), $topic['id']);

        expect(app(Graph::class)->read('MATCH (c:Comment {id: $id}) RETURN c.book_id AS book_id', ['id' => $comment['id']]))
            ->toBe([['book_id' => $book->id]]);
    });

    it('validates the payload', function (array $payload, string $message) {
        $topic = createTopic(User::factory()->create());

        $this->withToken(accessToken())->postJson("/api/topics/{$topic['id']}/comments", [...['body' => 'Oi'], ...$payload])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', $message);
    })->with([
        'missing body' => [['body' => null], 'Write the comment.'],
        'blank body' => [['body' => '  '], 'Write the comment.'],
        'long body' => [['body' => str_repeat('a', 5001)], 'The comment can have at most 5000 characters.'],
        'parent not a uuid' => [['parent_id' => '12'], 'The comment being replied to does not exist in this topic.'],
    ]);

    it('rejects a parent from another topic or that does not exist, writing nothing', function () {
        $topic = createTopic(User::factory()->create());
        $other = createTopic(User::factory()->create());
        $foreign = reply(User::factory()->create(), $other['id']);

        foreach ([$foreign['id'], '0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192'] as $parent_id) {
            $this->withToken(accessToken())->postJson("/api/topics/{$topic['id']}/comments", ['parent_id' => $parent_id, 'body' => 'Oi'])
                ->assertUnprocessable()
                ->assertJsonPath('message.en-us', 'The comment being replied to does not exist in this topic.');
        }

        $this->getJson("/api/topics/{$topic['id']}")->assertJsonPath('data.topic.comments_count', 0);
    });

    it('rejects a reply to a removed comment and rolls back the counters', function () {
        $author = User::factory()->create();
        $topic = createTopic(User::factory()->create());
        $comment = reply($author, $topic['id']);
        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")->assertOk();

        $this->withToken(accessToken())->postJson("/api/topics/{$topic['id']}/comments", ['parent_id' => $comment['id'], 'body' => 'Oi'])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'The comment being replied to was removed.');

        // A conferência da árvore (afterEach) também prova que os contadores voltaram.
        $this->getJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")->assertJsonPath('data.node.replies_count', 0);
    });

    it('answers 404 for an unknown or invalid topic', function (string $id) {
        $this->withToken(accessToken())->postJson("/api/topics/{$id}/comments", ['body' => 'Oi'])
            ->assertNotFound()
            ->assertJsonPath('message.en-us', 'Topic not found.');
    })->with(['0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192', 'abc']);

    it('requires a session', function () {
        $topic = createTopic(User::factory()->create());

        $this->postJson("/api/topics/{$topic['id']}/comments", ['body' => 'Oi'])->assertUnauthorized();
    });

    it('broadcasts the new comment on the parent node channel and on the topic channel, after the commit', function () {
        Event::fake([CommentCreated::class]);
        $topic = createTopic(User::factory()->create());
        $parent = reply(User::factory()->create(), $topic['id']);

        $comment = reply(User::factory()->create(), $topic['id'], $parent['id'], 'Ao vivo');

        Event::assertDispatched(CommentCreated::class, function (CommentCreated $event) use ($comment, $parent, $topic) {
            return $event->comment->id === $comment['id']
                && array_map(fn($channel) => $channel->name, $event->broadcastOn()) === ["nodes.{$parent['id']}", "topics.{$topic['id']}"]
                && $event->broadcastAs() === 'comment.created'
                && $event->broadcastWith()['comment']['body'] === 'Ao vivo'
                && $event->broadcastWith()['comment']['path'] === [$topic['id'], $parent['id']];
        });
    });

    it('queues the notification fan-out instead of doing it in the request', function () {
        Queue::fake();
        $topic = createTopic(User::factory()->create());

        $comment = reply(User::factory()->create(), $topic['id']);

        Queue::assertPushed(NotifyCommentParticipantsJob::class, fn(NotifyCommentParticipantsJob $job) => $job->comment_id === $comment['id']);
    });

    it('puts the notification fan-out and the realtime broadcast on the Redis queue consumed by the queue container', function () {
        config(['queue.default' => 'redis']);
        $queue = Queue::connection('redis');
        $queue->clear('default');
        $topic = createTopic(User::factory()->create());

        $comment = reply(User::factory()->create(), $topic['id']);

        $jobs = collect(Redis::connection()->lrange('queues:default', 0, -1))->map(fn(string $raw) => json_decode($raw, true));
        $notify = $jobs->firstWhere('displayName', NotifyCommentParticipantsJob::class);
        expect($jobs->pluck('displayName')->sort()->values()->all())->toBe([CommentCreated::class, NotifyCommentParticipantsJob::class])
            ->and(unserialize($notify['data']['command'])->comment_id)->toBe($comment['id']);

        $queue->clear('default');
    });

    it('still answers 201 when the side effects cannot be queued, because the comment is already saved', function () {
        $token = accessToken();
        $topic = createTopic(User::factory()->create());
        config(['queue.default' => 'redis']);
        failRedis();
        Log::spy();

        $this->withToken($token)->postJson("/api/topics/{$topic['id']}/comments", ['body' => 'Oi'])->assertCreated();

        Log::shouldHaveReceived('error')->with('conversation.comment_side_effects_failed', Mockery::type('array'))->once();

        expect(app(Graph::class)->read('MATCH (c:Comment) RETURN count(c) AS total')[0]['total'])->toBe(1);
    });
});

describe('DELETE /api/topics/{id}/comments/{comment_id}', function () {
    it('removes the text and the author but keeps the node, so the replies below stay', function () {
        Event::fake([CommentDeleted::class]);
        $author = User::factory()->create();
        $topic = createTopic(User::factory()->create());
        $comment = reply($author, $topic['id'], null, 'Spoiler!');
        $child = reply(User::factory()->create(), $topic['id'], $comment['id'], 'Ei!');

        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")
            ->assertOk()
            ->assertJsonPath('message.en-us', 'Comment removed.')
            ->assertJsonPath('data.body', null)
            ->assertJsonPath('data.author', null)
            ->assertJsonPath('data.is_deleted', true);

        $view = $this->getJson("/api/topics/{$topic['id']}")->assertOk();
        expect($view->json('data.replies.0.is_deleted'))->toBeTrue()
            ->and($view->json('data.replies.0.replies.0.id'))->toBe($child['id'])
            ->and($view->json('data.topic.comments_count'))->toBe(2);

        Event::assertDispatched(CommentDeleted::class, fn(CommentDeleted $event) => array_map(fn($channel) => $channel->name, $event->broadcastOn())
            === ["nodes.{$topic['id']}", "nodes.{$comment['id']}", "topics.{$topic['id']}"]);
    });

    it('lets an admin remove any comment (moderation), nobody else', function () {
        $topic = createTopic(User::factory()->create());
        $comment = reply(User::factory()->create(), $topic['id']);

        $this->withToken(accessToken())->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")
            ->assertForbidden()
            ->assertJsonPath('message.en-us', 'Only the author can remove this comment.');
        $this->withToken(accessToken(User::factory()->admin()->create()))->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")->assertOk();
    });

    it('answers 422 for a comment already removed and 404 for an unknown one', function () {
        $author = User::factory()->create();
        $topic = createTopic(User::factory()->create());
        $comment = reply($author, $topic['id']);
        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")->assertOk();

        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'This comment was already removed.');
        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$topic['id']}/comments/0193a6f0-7c1e-7d2a-9b3c-4d5e6f708192")->assertNotFound();
        $this->withToken(accessToken($author))->deleteJson("/api/topics/{$topic['id']}/comments/abc")->assertNotFound();
    });
});

describe('tree invariants', function () {
    it('detects a counter changed outside the actions (proves the afterEach check works)', function () {
        $topic = createTopic(User::factory()->create());
        reply(User::factory()->create(), $topic['id']);
        $graph = app(Graph::class);

        $graph->statement('MATCH (t:Topic {id: $id}) SET t.replies_count = 5', ['id' => $topic['id']]);
        expect(graphTreeViolations())->toBe([['id' => $topic['id'], 'problem' => 'replies_count']]);

        $graph->statement('MATCH (t:Topic {id: $id}) SET t.replies_count = 1', ['id' => $topic['id']]);
        expect(graphTreeViolations())->toBe([]);
    });

    it('detects a comment hanging from a node that is not its parent', function () {
        $topic = createTopic(User::factory()->create());
        $a = reply(User::factory()->create(), $topic['id']);
        $b = reply(User::factory()->create(), $topic['id']);
        $graph = app(Graph::class);

        $graph->statement('MATCH (b:Comment {id: $b}) SET b.parent_id = $a', ['a' => $a['id'], 'b' => $b['id']]);
        expect(array_column(graphTreeViolations(), 'problem'))->toBe(['parent_id']);

        $graph->statement('MATCH (b:Comment {id: $b}) SET b.parent_id = $topic', ['topic' => $topic['id'], 'b' => $b['id']]);
    });
});
