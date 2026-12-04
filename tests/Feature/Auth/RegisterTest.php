<?php

use App\Models\Auth\AccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

describe('POST /api/auth/register', function () {
    it('creates the account at once (no confirmation) and returns a session, like the login', function () {
        $response = $this->postJson('/api/auth/register', [
            'name' => '  Ana Leitora ',
            'email' => ' ANA@Example.com ',
            'password' => 'secret123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message.pt-br', 'Conta criada. Boas leituras!')
            ->assertJsonPath('data.user.name', 'Ana Leitora')
            ->assertJsonPath('data.user.email', 'ana@example.com')
            ->assertJsonPath('data.user.is_admin', false);

        expect(array_keys($response->json('data')))->toBe(['user', 'access_token', 'refresh_token', 'expires_in', 'refresh_expires_in'])
            ->and(array_keys($response->json('data.user')))->toBe(['id', 'name', 'avatar_url', 'email', 'is_admin', 'created_at']);

        $user = User::query()->where('email', 'ana@example.com')->sole();
        expect(Hash::check('secret123', $user->password))->toBeTrue()
            ->and($user->is_admin)->toBeFalse();

        $this->withToken($response->json('data.access_token'))->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->postJson('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'secret123'])->assertOk();
    });

    it('never creates an admin, even if the payload asks for it', function () {
        $this->postJson('/api/auth/register', ['name' => 'Eve', 'email' => 'eve@example.com', 'password' => 'secret123', 'is_admin' => true])
            ->assertCreated()
            ->assertJsonPath('data.user.is_admin', false);
    });

    it('answers 409 for an e-mail that already has an account, whatever the case', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/auth/register', ['name' => 'Ana', 'email' => 'ANA@example.com', 'password' => 'secret123'])
            ->assertConflict()
            ->assertJsonPath('data', null)
            ->assertJsonPath('message.en-us', 'An account with this e-mail already exists.');

        expect(User::query()->count())->toBe(1);
    });

    it('validates the payload', function (array $payload, string $message) {
        $this->postJson('/api/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', $message);
    })->with([
        'missing name' => [['email' => 'a@example.com', 'password' => 'secret123'], 'Name, e-mail and password are required.'],
        'invalid e-mail' => [['name' => 'A', 'email' => 'not-an-email', 'password' => 'secret123'], 'Invalid e-mail.'],
        'short password' => [['name' => 'A', 'email' => 'a@example.com', 'password' => 'short'], 'The password must have at least 8 characters.'],
        'long name' => [['name' => str_repeat('a', 151), 'email' => 'a@example.com', 'password' => 'secret123'], 'The name can have at most 150 characters.'],
    ]);

    it('does not leave the account behind when issuing the session fails, so the retry still works', function () {
        failTable('access_tokens');

        $this->postJson('/api/auth/register', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret123'])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error creating the account.');

        // A transação do teste foi abortada pela falha; a conferência é que a conta não ficou gravada.
        DB::rollBack();
        DB::beginTransaction();
        expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse()
            ->and(AccessToken::query()->count())->toBe(0);
    });

    it('limits sign-ups per IP', function () {
        foreach (range(1, 3) as $i) {
            $this->postJson('/api/auth/register', ['name' => 'A', 'email' => "a{$i}@example.com", 'password' => 'secret123'])->assertCreated();
        }

        $this->postJson('/api/auth/register', ['name' => 'A', 'email' => 'a4@example.com', 'password' => 'secret123'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    });
});
