<?php

use App\Actions\User\CreateAdminUserAction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/*
| A conta admin nasce na instalação (`make install`/`install-production` → `db:seed`) e é o único caminho até
| `is_admin = true`. Nenhum endpoint nem atribuição em massa promove alguém.
*/

function seedAdmin(array $admin = []): void {
    config(['seed.admin' => [...['name' => 'Admin', 'email' => ' Admin@Readit.Test ', 'password' => 'admin-secret'], ...$admin]]);
    test()->seed(DatabaseSeeder::class);
}

describe('admin account created at installation', function () {
    it('creates the admin from SEED_ADMIN_*, who can log in and moderate the catalog', function () {
        seedAdmin();

        $admin = User::query()->sole();
        expect($admin->is_admin)->toBeTrue()
            ->and($admin->email)->toBe('admin@readit.test')
            ->and(Hash::check('admin-secret', $admin->password))->toBeTrue();

        $token = $this->postJson('/api/auth/login', ['email' => 'admin@readit.test', 'password' => 'admin-secret'])
            ->assertOk()
            ->assertJsonPath('data.user.is_admin', true)
            ->json('data.access_token');

        $this->withToken($token)->postJson('/api/books', ['title' => 'Dom Casmurro', 'author' => 'Machado de Assis'])->assertCreated();
    });

    it('stops the installation when SEED_ADMIN_* is missing, so the API never runs without an admin', function (string $missing) {
        expect(fn() => seedAdmin([$missing => null]))->toThrow(RuntimeException::class, 'SEED_ADMIN_NAME, SEED_ADMIN_EMAIL e SEED_ADMIN_PASSWORD');

        expect(User::query()->count())->toBe(0);
    })->with(['name', 'email', 'password']);

    it('rejects an invalid admin account instead of creating a weak one', function (array $admin) {
        expect(fn() => seedAdmin($admin))->toThrow(InvalidArgumentException::class);

        expect(User::query()->count())->toBe(0);
    })->with([
        'short password' => [['password' => '1234567']],
        'not an e-mail' => [['email' => 'admin']],
    ]);

    it('is idempotent: seeding again keeps the same admin', function () {
        seedAdmin();
        seedAdmin(['password' => 'other-password']);

        expect(User::query()->count())->toBe(1)
            ->and(Hash::check('admin-secret', User::query()->sole()->password))->toBeTrue();
    });

    it('never promotes an existing regular account that registered with the admin e-mail', function () {
        // O cadastro é público: quem registrasse o e-mail do admin antes do seed viraria admin com a própria senha.
        $this->postJson('/api/auth/register', ['name' => 'Intruso', 'email' => 'admin@readit.test', 'password' => 'intruder-pw'])->assertCreated();

        expect(fn() => seedAdmin())->toThrow(RuntimeException::class, 'não é promovida');

        expect(User::query()->sole()->is_admin)->toBeFalse();
    });
});

describe('no way to become admin from the outside', function () {
    it('ignores is_admin in the sign-up payload', function () {
        $this->postJson('/api/auth/register', ['name' => 'Eva', 'email' => 'eva@example.com', 'password' => 'secret123', 'is_admin' => true])
            ->assertCreated()
            ->assertJsonPath('data.user.is_admin', false);

        expect(User::query()->where('email', 'eva@example.com')->sole()->is_admin)->toBeFalse();
    });

    it('ignores is_admin in every authenticated write about the user', function () {
        Storage::fake('local');
        $user = User::factory()->create();
        $token = accessToken($user);

        $this->withToken($token)->putJson('/api/auth/password', ['current_password' => 'secret123', 'password' => 'secret1234', 'is_admin' => true])->assertOk();
        $this->withToken(accessToken($user))->post('/api/auth/avatar', ['avatar' => pngFile('me.png', 64, 64), 'is_admin' => true], ['Accept' => 'application/json'])->assertOk();

        expect($user->fresh()->is_admin)->toBeFalse();
    });

    it('keeps is_admin out of mass assignment, so a future create() or update() with request data cannot promote', function () {
        $user = User::create(['name' => 'Eva', 'email' => 'eva@example.com', 'password' => 'secret123', 'is_admin' => true]);
        $user->update(['is_admin' => true]);
        $user->fill(['is_admin' => true])->save();

        expect($user->fresh()->is_admin)->toBeFalse();
    });

    it('creates the admin only through CreateAdminUserAction', function () {
        expect(app(CreateAdminUserAction::class)->handle('Admin', 'root@readit.test', 'admin-secret'))->toBeTrue()
            ->and(app(CreateAdminUserAction::class)->handle('Admin', 'root@readit.test', 'admin-secret'))->toBeFalse()
            ->and(User::query()->where('email', 'root@readit.test')->sole()->is_admin)->toBeTrue();
    });
});
