<?php

use App\Actions\Conversation\Notification\NotifyCommentParticipantsAction;
use App\Events\Conversation\NotificationCreated;
use App\Models\Conversation\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Event;

/**
 * Notificações de um usuário: `[tipo, nome de quem comentou]`, mais recentes primeiro.
 *
 * @return list<array{0: string, 1: string}>
 */
function notificationsOf(User $user): array {
    return Notification::query()->where('user_id', $user->id)->orderByDesc('id')->get()
        ->map(fn(Notification $n) => [$n->type->value, $n->actor_name])->all();
}

describe('who is notified of a new comment', function () {
    it('notifies the topic author of a reply to the root', function () {
        $author = User::factory()->create();
        $topic = createTopic($author);

        reply(User::factory()->create(['name' => 'Bia']), $topic['id']);

        expect(notificationsOf($author))->toBe([['topic_reply', 'Bia']]);
    });

    it('notifies the author of the replied comment and the authors at the same level, each once', function () {
        $topic_author = User::factory()->create();
        $ana = User::factory()->create(['name' => 'Ana']);
        $bia = User::factory()->create(['name' => 'Bia']);
        $caio = User::factory()->create(['name' => 'Caio']);
        $duda = User::factory()->create(['name' => 'Duda']);
        $topic = createTopic($topic_author);
        $parent = reply($ana, $topic['id']);
        reply($bia, $topic['id'], $parent['id']);
        reply($bia, $topic['id'], $parent['id']);
        reply($caio, $topic['id'], $parent['id']);

        Notification::query()->delete();
        reply($duda, $topic['id'], $parent['id'], 'Mais um nível 2');

        expect(notificationsOf($ana))->toBe([['comment_reply', 'Duda']])
            ->and(notificationsOf($bia))->toBe([['sibling_comment', 'Duda']])
            ->and(notificationsOf($caio))->toBe([['sibling_comment', 'Duda']])
            // O tópico não é o pai nem tem comentário neste nível: não é notificado.
            ->and(notificationsOf($topic_author))->toBe([])
            ->and(notificationsOf($duda))->toBe([]);
    });

    it('never notifies the commenter, and a reply to your own comment does not notify you', function () {
        $ana = User::factory()->create();
        $topic = createTopic($ana);
        $comment = reply($ana, $topic['id']);

        reply($ana, $topic['id'], $comment['id']);

        expect(Notification::query()->count())->toBe(0);
    });

    it('prefers the direct reply over the sibling when the parent author also commented at that level', function () {
        $ana = User::factory()->create();
        $topic = createTopic($ana);
        reply($ana, $topic['id']);

        reply(User::factory()->create(['name' => 'Bia']), $topic['id']);

        expect(notificationsOf($ana))->toBe([['topic_reply', 'Bia']]);
    });

    it('does not count removed comments as participation', function () {
        $ana = User::factory()->create();
        $topic = createTopic(User::factory()->create());
        $comment = reply($ana, $topic['id']);
        $this->withToken(accessToken($ana))->deleteJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")->assertOk();

        reply(User::factory()->create(), $topic['id']);

        expect(notificationsOf($ana))->toBe([]);
    });

    it('is idempotent: running the job again creates and broadcasts nothing new', function () {
        Event::fake([NotificationCreated::class]);
        $ana = User::factory()->create();
        $topic = createTopic($ana);
        $comment = reply(User::factory()->create(), $topic['id']);

        expect(app(NotifyCommentParticipantsAction::class)->handle($comment['id']))->toBe(0)
            ->and(Notification::query()->count())->toBe(1);
        Event::assertDispatchedTimes(NotificationCreated::class, 1);
    });

    it('pushes each new notification to the private channel of its user', function () {
        Event::fake([NotificationCreated::class]);
        $ana = User::factory()->create();
        $topic = createTopic($ana);

        reply(User::factory()->create(['name' => 'Bia']), $topic['id'], null, 'Olá, Ana');

        Event::assertDispatched(NotificationCreated::class, function (NotificationCreated $event) use ($ana) {
            return array_map(fn($channel) => $channel->name, $event->broadcastOn()) === ["private-users.{$ana->id}"]
                && $event->broadcastAs() === 'notification.created'
                && $event->broadcastWith()['notification']['excerpt'] === 'Olá, Ana';
        });
    });

    it('keeps a readable copy, so the list does not depend on the graph', function () {
        $ana = User::factory()->create();
        $topic = createTopic($ana, ['title' => 'Capitu traiu?']);
        $comment = reply(User::factory()->create(['name' => 'Bia']), $topic['id'], null, str_repeat('x', 400));

        $response = $this->withToken(accessToken($ana))->getJson('/api/notifications')->assertOk();

        expect($response->json('data.items.0'))->toMatchArray([
            'type' => 'topic_reply',
            'topic' => ['id' => $topic['id'], 'title' => 'Capitu traiu?'],
            'comment_id' => $comment['id'],
            'parent_id' => $topic['id'],
            'read_at' => null,
        ])->and(mb_strlen($response->json('data.items.0.excerpt')))->toBe(280)
            ->and(array_keys($response->json('data.items.0')))->toBe(['id', 'type', 'actor', 'topic', 'comment_id', 'parent_id', 'excerpt', 'read_at', 'created_at']);
    });
});

describe('notification endpoints', function () {
    it('lists only my notifications, newest first, and filters unread', function () {
        $ana = User::factory()->create();
        $topic = createTopic($ana);
        reply(User::factory()->create(['name' => 'Bia']), $topic['id']);
        reply(User::factory()->create(['name' => 'Caio']), $topic['id']);
        Notification::query()->where('actor_name', 'Bia')->update(['read_at' => now()]);
        createTopic(User::factory()->create());

        $token = accessToken($ana);
        $all = $this->withToken($token)->getJson('/api/notifications')->assertOk();
        $unread = $this->withToken($token)->getJson('/api/notifications?unread=1')->assertOk();

        expect(array_column(array_column($all->json('data.items'), 'actor'), 'name'))->toBe(['Caio', 'Bia'])
            ->and(array_column(array_column($unread->json('data.items'), 'actor'), 'name'))->toBe(['Caio']);
        $this->withToken($token)->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('data', ['unread' => 1]);
    });

    it('marks one as read (idempotent) and 404 for someone else\'s', function () {
        $ana = User::factory()->create();
        $topic = createTopic($ana);
        reply(User::factory()->create(), $topic['id']);
        $notification = Notification::query()->sole();

        $first = $this->withToken(accessToken($ana))->postJson("/api/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('message.en-us', 'Notification marked as read.')
            ->json('data.read_at');
        $again = $this->withToken(accessToken($ana))->postJson("/api/notifications/{$notification->id}/read")->json('data.read_at');

        expect($first)->not->toBeNull()->and($again)->toBe($first);
        $this->withToken(accessToken())->postJson("/api/notifications/{$notification->id}/read")->assertNotFound()->assertJsonPath('message.en-us', 'Notification not found.');
        $this->withToken(accessToken($ana))->postJson('/api/notifications/abc/read')->assertNotFound();
    });

    it('marks all as read', function () {
        $ana = User::factory()->create();
        $topic = createTopic($ana);
        reply(User::factory()->create(), $topic['id']);
        reply(User::factory()->create(), $topic['id']);

        $this->withToken(accessToken($ana))->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data', ['updated' => 2]);
        expect(Notification::query()->where('user_id', $ana->id)->unread()->count())->toBe(0)
            // A notificação de "mesmo nível" do primeiro a responder não é da Ana: continua não lida.
            ->and(Notification::query()->unread()->count())->toBe(1);
    });

    it('answers 500 with the specific message when the database fails', function () {
        $token = accessToken();
        failTable('notifications');

        $this->withToken($token)->getJson('/api/notifications')->assertServerError()->assertJsonPath('message.en-us', 'Error fetching notifications.');
    });
});

describe('POST /api/broadcasting/auth', function () {
    beforeEach(function () {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
        ]);
        // Os canais são registrados no broadcaster padrão do boot (`null` nos testes): de novo, no Reverb.
        require base_path('routes/channels.php');
    });

    it('signs the subscription to my own private channel', function () {
        $ana = User::factory()->create();

        $response = $this->withToken(accessToken($ana))
            ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-users.{$ana->id}"])
            ->assertOk();

        $signature = hash_hmac('sha256', "1234.5678:private-users.{$ana->id}", 'test-secret');
        expect($response->json('auth'))->toBe("test-key:{$signature}");
    });

    it('refuses the channel of another user and requires a session', function () {
        $ana = User::factory()->create();
        $bia = User::factory()->create();

        $this->withToken(accessToken($ana))
            ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-users.{$bia->id}"])
            ->assertForbidden();
        $this->withoutToken()->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-users.{$ana->id}"])
            ->assertUnauthorized();
    });
});
