<?php

use App\Actions\User\SetUserAvatarAction;
use App\Models\Catalog\Book;
use App\Models\Reading\ShelfItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('local');
});

function uploadAvatar(User $user, UploadedFile $file): TestResponse {
    return test()->withToken(accessToken($user))->post('/api/auth/avatar', ['avatar' => $file], ['Accept' => 'application/json']);
}

describe('POST /api/auth/avatar', function () {
    it('stores the photo and returns the user with a versioned avatar_url', function () {
        $user = User::factory()->create();

        $response = uploadAvatar($user, pngFile('me.png', 512, 512))
            ->assertOk()
            ->assertJsonPath('message.pt-br', 'Foto do perfil atualizada.');

        $path = $user->refresh()->avatar_path;
        $url = $response->json('data.user.avatar_url');

        expect($path)->toStartWith(SetUserAvatarAction::DIRECTORY . "/{$user->id}/")
            ->and($url)->toContain("/api/users/{$user->id}/avatar?v=" . pathinfo($path, PATHINFO_FILENAME))
            ->and($response->json('data.user'))->not->toHaveKey('avatar_path');
        Storage::disk('local')->assertExists($path);

        // O perfil público e o `me` mostram a mesma URL.
        $this->getJson("/api/users/{$user->id}")->assertJsonPath('data.avatar_url', $url);
        $this->withToken(accessToken($user))->getJson('/api/auth/me')->assertJsonPath('data.user.avatar_url', $url);
    });

    it('replaces the previous file and changes the url', function () {
        $user = User::factory()->create();

        $first = uploadAvatar($user, pngFile('a.png', 300, 300))->json('data.user.avatar_url');
        $old = $user->refresh()->avatar_path;

        $second = uploadAvatar($user, pngFile('b.png', 300, 300))->assertOk()->json('data.user.avatar_url');

        expect($second)->not->toBe($first);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($user->refresh()->avatar_path);
    });

    it('rejects a missing, non-image, oversized or too large file', function (Closure $file, string $message) {
        $user = User::factory()->create();

        $request = test()->withToken(accessToken($user));
        $payload = ($made = $file()) ? ['avatar' => $made] : [];

        $request->post('/api/auth/avatar', $payload, ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', $message);

        expect($user->refresh()->avatar_path)->toBeNull();
    })->with([
        'missing' => [fn() => null, 'Send an image in the avatar field.'],
        'not an image' => [fn() => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'The photo must be a JPEG, PNG or WebP image up to 4096 px per side.'],
        'too wide' => [fn() => pngFile('wide.png', 5000, 10), 'The photo must be a JPEG, PNG or WebP image up to 4096 px per side.'],
        'too heavy' => [fn() => pngFile('heavy.png', 10, 10)->size(6000), 'The photo can be at most 5 MB.'],
    ]);

    it('requires a session', function () {
        $this->post('/api/auth/avatar', ['avatar' => pngFile('me.png', 64, 64)], ['Accept' => 'application/json'])->assertUnauthorized();
    });
});

describe('DELETE /api/auth/avatar', function () {
    it('removes the photo and the file', function () {
        $user = User::factory()->create();
        uploadAvatar($user, pngFile('me.png', 200, 200));
        $path = $user->refresh()->avatar_path;

        $this->withToken(accessToken($user))->deleteJson('/api/auth/avatar')
            ->assertOk()
            ->assertJsonPath('data.user.avatar_url', null)
            ->assertJsonPath('message.en-us', 'Profile photo removed.');

        expect($user->refresh()->avatar_path)->toBeNull();
        Storage::disk('local')->assertMissing($path);
    });

    it('answers 200 when there is no photo', function () {
        $user = User::factory()->create();

        $this->withToken(accessToken($user))->deleteJson('/api/auth/avatar')->assertOk()->assertJsonPath('data.user.avatar_url', null);
    });
});

describe('GET /api/users/{id}/avatar', function () {
    it('serves the photo publicly with a long cache', function () {
        $user = User::factory()->create();
        $url = uploadAvatar($user, pngFile('me.png', 64, 64))->json('data.user.avatar_url');

        $response = $this->get(parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY))->assertOk();

        expect($response->headers->get('Content-Type'))->toStartWith('image/')
            ->and($response->headers->get('Cache-Control'))->toContain('max-age=31536000');
    });

    it('answers 404 without a photo, when the file is gone or for an unknown user', function () {
        $user = User::factory()->create();

        $this->getJson("/api/users/{$user->id}/avatar")->assertNotFound()->assertJsonPath('message.en-us', 'This user has no photo.');

        $user->forceFill(['avatar_path' => 'avatars/sumiu.jpg'])->save();
        $this->getJson("/api/users/{$user->id}/avatar")->assertNotFound();

        $this->getJson('/api/users/999999/avatar')->assertNotFound()->assertJsonPath('message.en-us', 'User not found.');
    });
});

describe('avatar_url wherever the person appears', function () {
    it('goes with the author of reviews, topics, comments and notifications, and follows a new photo', function () {
        $ana = User::factory()->create();
        $bia = User::factory()->create();
        $book = Book::factory()->create();
        ShelfItem::factory()->read()->for($ana)->for($book)->create();
        $first = uploadAvatar($ana, pngFile('a.png', 64, 64))->json('data.user.avatar_url');

        $review = $this->withToken(accessToken($ana))->postJson("/api/books/{$book->id}/reviews", ['rating' => 5])
            ->assertCreated()->assertJsonPath('data.user.avatar_url', $first);
        $this->withoutToken();
        $topic = createTopic($ana);
        $comment = reply($ana, $topic['id']);
        reply($bia, $topic['id'], $comment['id']);

        expect($topic['author']['avatar_url'])->toBe($first)
            ->and($comment['author']['avatar_url'])->toBe($first);

        // A foto trocada aparece nas leituras seguintes: o grafo guarda só o nome, a foto vem do Postgres.
        $second = uploadAvatar($ana, pngFile('b.png', 64, 64))->json('data.user.avatar_url');

        $this->getJson("/api/books/{$book->id}/reviews")->assertJsonPath('data.items.0.user.avatar_url', $second);
        $this->getJson("/api/users/{$ana->id}/reviews")->assertJsonPath('data.items.0.id', $review->json('data.id'))
            ->assertJsonPath('data.items.0.user.avatar_url', $second);
        $this->getJson('/api/topics')->assertJsonPath('data.items.0.author.avatar_url', $second);
        $this->getJson('/api/topics/popular')->assertJsonPath('data.0.topic.author.avatar_url', $second);
        $this->getJson("/api/topics/{$topic['id']}?depth=2")
            ->assertJsonPath('data.topic.author.avatar_url', $second)
            ->assertJsonPath('data.replies.0.author.avatar_url', $second)
            ->assertJsonPath('data.replies.0.replies.0.author.avatar_url', null);
        $this->getJson("/api/topics/{$topic['id']}/comments/{$comment['id']}")
            ->assertJsonPath('data.node.author.avatar_url', $second);
        $this->getJson("/api/topics/{$topic['id']}/replies")->assertJsonPath('data.items.0.author.avatar_url', $second);

        // Bia (sem foto) respondeu a Ana; Ana responde de novo e Bia recebe o aviso com a foto dela.
        $this->withToken(accessToken($ana))->getJson('/api/notifications')->assertJsonPath('data.items.0.actor.avatar_url', null);
        reply($ana, $topic['id'], $comment['id'], 'De novo');

        $bia_token = accessToken($bia);
        $id = $this->withToken($bia_token)->getJson('/api/notifications')
            ->assertJsonPath('data.items.0.actor.avatar_url', $second)
            ->json('data.items.0.id');
        $this->withToken($bia_token)->postJson("/api/notifications/{$id}/read")->assertJsonPath('data.actor.avatar_url', $second);
    });
});
