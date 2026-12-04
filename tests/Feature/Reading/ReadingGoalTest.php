<?php

use App\Enum\Reading\ReadingGoalPeriodEnum;
use App\Enum\Reading\ReadingGoalUnitEnum;
use App\Models\Reading\ReadingGoal;
use App\Models\User;

/**
 * Versões da meta do leitor como `[período, unidade, alvo, início, fim]`, em ordem de início.
 *
 * @return list<array{string, string, int, string, string|null}>
 */
function goalVersions(User $user): array {
    return ReadingGoal::query()->where('user_id', $user->id)->orderBy('starts_on')->get()
        ->map(fn(ReadingGoal $goal) => [$goal->period->value, $goal->unit->value, $goal->target, $goal->starts_on->toDateString(), $goal->ends_on?->toDateString()])
        ->all();
}

describe('PUT /api/reading-goal', function () {
    it('creates the goal from the given day with the exact shape', function () {
        $user = User::factory()->create();
        $today = now()->toDateString();

        $response = $this->withToken(accessToken($user))
            ->putJson('/api/reading-goal', ['period' => 'week', 'unit' => 'pages', 'target' => 150, 'starts_on' => $today]);

        $response->assertOk()
            ->assertJsonPath('message.pt-br', 'Meta salva.')
            ->assertJsonPath('data', ['period' => 'week', 'unit' => 'pages', 'target' => 150, 'starts_on' => $today, 'ends_on' => null]);

        expect(goalVersions($user))->toBe([['week', 'pages', 150, $today, null]]);
    });

    it('keeps one goal: a change closes the previous version on the day of the change', function () {
        $user = User::factory()->create();
        ReadingGoal::factory()->for($user)->create(['period' => ReadingGoalPeriodEnum::WEEK, 'target' => 100, 'starts_on' => '2026-04-01']);
        $today = now()->toDateString();

        $this->withToken(accessToken($user))
            ->putJson('/api/reading-goal', ['period' => 'month', 'unit' => 'minutes', 'target' => 600, 'starts_on' => $today])
            ->assertOk();

        expect(goalVersions($user))->toBe([
            ['week', 'pages', 100, '2026-04-01', $today],
            ['month', 'minutes', 600, $today, null],
        ]);
    });

    it('replaces a version that started on the same day instead of stacking another', function () {
        $user = User::factory()->create();
        $token = accessToken($user);
        $today = now()->toDateString();
        ReadingGoal::factory()->for($user)->create(['target' => 20, 'starts_on' => '2026-01-10']);

        $this->withToken($token)->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 40, 'starts_on' => $today])->assertOk();
        $this->withToken($token)->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 50, 'starts_on' => $today])->assertOk();

        expect(goalVersions($user))->toBe([
            ['day', 'pages', 20, '2026-01-10', $today],
            ['day', 'pages', 50, $today, null],
        ]);
    });

    it('saving the goal already in force keeps the same version open', function () {
        $user = User::factory()->create();
        ReadingGoal::factory()->for($user)->create(['target' => 20, 'starts_on' => '2026-01-10']);

        $this->withToken(accessToken($user))
            ->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 20, 'starts_on' => now()->toDateString()])
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2026-01-10');

        expect(goalVersions($user))->toBe([['day', 'pages', 20, '2026-01-10', null]]);
    });

    it('changing back on the same day reopens the previous version', function () {
        $user = User::factory()->create();
        $token = accessToken($user);
        $today = now()->toDateString();
        ReadingGoal::factory()->for($user)->create(['target' => 20, 'starts_on' => '2026-01-10']);

        $this->withToken($token)->putJson('/api/reading-goal', ['period' => 'week', 'unit' => 'pages', 'target' => 140, 'starts_on' => $today])->assertOk();
        $this->withToken($token)->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 20, 'starts_on' => $today])->assertOk();

        expect(goalVersions($user))->toBe([['day', 'pages', 20, '2026-01-10', null]]);
    });

    it('starts a new version after a gap without a goal', function () {
        $user = User::factory()->create();
        ReadingGoal::factory()->for($user)->create(['target' => 20, 'starts_on' => '2026-01-10', 'ends_on' => '2026-02-01']);
        $today = now()->toDateString();

        $this->withToken(accessToken($user))
            ->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 20, 'starts_on' => $today])
            ->assertOk();

        expect(goalVersions($user))->toBe([
            ['day', 'pages', 20, '2026-01-10', '2026-02-01'],
            ['day', 'pages', 20, $today, null],
        ]);
    });

    it('does not touch the goals of other readers', function () {
        $other = ReadingGoal::factory()->create(['starts_on' => '2026-01-10']);

        $this->withToken(accessToken())
            ->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 10, 'starts_on' => now()->toDateString()])
            ->assertOk();

        expect($other->fresh()->ends_on)->toBeNull();
    });

    it('accepts the cap of each period and refuses one more', function (string $period, string $unit, int $max) {
        $token = accessToken();
        $today = now()->toDateString();

        $this->withToken($token)->putJson('/api/reading-goal', ['period' => $period, 'unit' => $unit, 'target' => $max, 'starts_on' => $today])->assertOk();

        $this->withToken($token)->putJson('/api/reading-goal', ['period' => $period, 'unit' => $unit, 'target' => $max + 1, 'starts_on' => $today])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'The goal must be a whole number from 1 up to what fits in the period (2000 pages or 24 hours a day).');
    })->with([
        ['day', 'pages', 2000],
        ['day', 'minutes', 1440],
        ['week', 'pages', 14000],
        ['month', 'minutes', 44640],
    ]);

    it('validates the payload', function (array $payload, string $message) {
        $this->withToken(accessToken())->putJson('/api/reading-goal', [...['period' => 'month', 'unit' => 'pages', 'target' => 10, 'starts_on' => now()->toDateString()], ...$payload])
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', $message);
    })->with([
        [['period' => 'year'], 'Choose a daily, weekly or monthly goal.'],
        [['unit' => 'chapters'], 'Choose pages or minutes for the goal.'],
        [['target' => 0], 'The goal must be a whole number from 1 up to what fits in the period (2000 pages or 24 hours a day).'],
        [['target' => 2.5], 'The goal must be a whole number from 1 up to what fits in the period (2000 pages or 24 hours a day).'],
        [['starts_on' => '2026-13-01'], 'Send the current date (YYYY-MM-DD) for the goal to start from.'],
        'a past day' => [['starts_on' => '2020-01-01'], 'Send the current date (YYYY-MM-DD) for the goal to start from.'],
        'a future day' => [['starts_on' => now()->addDays(3)->toDateString()], 'Send the current date (YYYY-MM-DD) for the goal to start from.'],
    ]);

    it('requires a session', function () {
        $this->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 10, 'starts_on' => now()->toDateString()])->assertUnauthorized();
    });

    it('answers 500 with the specific message when the database fails', function () {
        $token = accessToken();
        failTable('reading_goal_versions');

        $this->withToken($token)->putJson('/api/reading-goal', ['period' => 'day', 'unit' => 'pages', 'target' => 10, 'starts_on' => now()->toDateString()])
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error saving the goal.');
    });
});

describe('GET /api/reading-goal', function () {
    it('returns my goal in force and every version in order', function () {
        $user = User::factory()->create();
        ReadingGoal::factory()->for($user)->create(['period' => ReadingGoalPeriodEnum::MONTH, 'unit' => ReadingGoalUnitEnum::MINUTES, 'target' => 600, 'starts_on' => '2026-11-01']);
        ReadingGoal::factory()->for($user)->create(['period' => ReadingGoalPeriodEnum::WEEK, 'target' => 100, 'starts_on' => '2026-04-01', 'ends_on' => '2026-11-01']);
        ReadingGoal::factory()->create(['period' => ReadingGoalPeriodEnum::DAY, 'starts_on' => '2026-01-01']);

        $this->withToken(accessToken($user))->getJson('/api/reading-goal')
            ->assertOk()
            ->assertJsonPath('data.current', ['period' => 'month', 'unit' => 'minutes', 'target' => 600, 'starts_on' => '2026-11-01', 'ends_on' => null])
            ->assertJsonPath('data.history', [
                ['period' => 'week', 'unit' => 'pages', 'target' => 100, 'starts_on' => '2026-04-01', 'ends_on' => '2026-11-01'],
                ['period' => 'month', 'unit' => 'minutes', 'target' => 600, 'starts_on' => '2026-11-01', 'ends_on' => null],
            ]);
    });

    it('answers current null with the past versions when the goal was removed', function () {
        $user = User::factory()->create();
        ReadingGoal::factory()->for($user)->create(['starts_on' => '2026-04-01', 'ends_on' => '2026-05-01']);

        $this->withToken(accessToken($user))->getJson('/api/reading-goal')
            ->assertOk()
            ->assertJsonPath('data.current', null)
            ->assertJsonCount(1, 'data.history');
    });

    it('requires a session', function () {
        $this->getJson('/api/reading-goal')->assertUnauthorized();
    });

    it('answers 500 with the specific message when the database fails', function () {
        $token = accessToken();
        failTable('reading_goal_versions');

        $this->withToken($token)->getJson('/api/reading-goal')
            ->assertServerError()
            ->assertJsonPath('message.en-us', 'Error fetching the reading goals.');
    });
});

describe('DELETE /api/reading-goal', function () {
    it('ends my goal on the given day and keeps the past versions', function () {
        $user = User::factory()->create();
        $today = now()->toDateString();
        ReadingGoal::factory()->for($user)->create(['period' => ReadingGoalPeriodEnum::WEEK, 'starts_on' => '2026-04-01']);
        $other = ReadingGoal::factory()->create(['starts_on' => '2026-04-01']);

        $this->withToken(accessToken($user))->deleteJson("/api/reading-goal?ends_on={$today}")
            ->assertOk()
            ->assertJsonPath('message.en-us', 'Goal removed.');

        expect(goalVersions($user))->toBe([['week', 'pages', 30, '2026-04-01', $today]])
            ->and($other->fresh()->ends_on)->toBeNull();
    });

    it('drops a version that started on the same day', function () {
        $user = User::factory()->create();
        $today = now()->toDateString();
        ReadingGoal::factory()->for($user)->create(['starts_on' => '2026-04-01', 'ends_on' => $today]);
        ReadingGoal::factory()->for($user)->create(['target' => 50, 'starts_on' => $today]);

        $this->withToken(accessToken($user))->deleteJson("/api/reading-goal?ends_on={$today}")->assertOk();

        expect(goalVersions($user))->toBe([['day', 'pages', 30, '2026-04-01', $today]]);
    });

    it('answers 404 when there is no goal in force', function () {
        $user = User::factory()->create();
        ReadingGoal::factory()->for($user)->create(['starts_on' => '2026-04-01', 'ends_on' => '2026-05-01']);

        $this->withToken(accessToken($user))->deleteJson('/api/reading-goal?ends_on=' . now()->toDateString())
            ->assertNotFound()
            ->assertJsonPath('message.en-us', 'Reading goal not found.');
    });

    it('requires a valid day', function () {
        $this->withToken(accessToken())->deleteJson('/api/reading-goal')
            ->assertUnprocessable()
            ->assertJsonPath('message.en-us', 'Send the current date (YYYY-MM-DD) for the goal to start from.');
    });

    it('requires a session', function () {
        $this->deleteJson('/api/reading-goal?ends_on=' . now()->toDateString())->assertUnauthorized();
    });
});
