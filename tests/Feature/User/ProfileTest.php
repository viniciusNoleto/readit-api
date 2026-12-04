<?php

use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\User;

describe('GET /api/users/{id}', function () {
    it('shows the public profile with the reviews and conversation counts, without the e-mail', function () {
        $user = User::factory()->create(['name' => 'Ana']);
        Review::factory()->for($user)->create(['rating' => 5]);
        Review::factory()->for($user)->create(['rating' => 4]);
        $topic = createTopic($user);
        $other = createTopic(User::factory()->create());
        reply($user, $other['id']);
        $removed = reply($user, $other['id']);
        $this->withToken(accessToken($user))->deleteJson("/api/topics/{$other['id']}/comments/{$removed['id']}")->assertOk();

        $response = $this->getJson("/api/users/{$user->id}")->assertOk();

        expect($response->json('data'))->toMatchArray([
            'id' => $user->id,
            'name' => 'Ana',
            'reviews_count' => 2,
            'rating_average' => '4.50',
            'topics_count' => 1,
            'comments_count' => 1,
        ])->and(array_keys($response->json('data')))->toBe(['id', 'name', 'avatar_url', 'reviews_count', 'rating_average', 'topics_count', 'comments_count', 'created_at'])
            ->and($topic['author']['id'])->toBe($user->id);
    });

    it('answers 404 for an unknown or invalid id', function (string $id) {
        $this->getJson("/api/users/{$id}")->assertNotFound()->assertJsonPath('message.en-us', 'User not found.');
    })->with(['999999', 'abc']);
});

describe('GET /api/users/{id}/reviews', function () {
    it('lists every review the user made, newest first, with the book', function () {
        $user = User::factory()->create();
        $first = Review::factory()->for($user)->for(Book::factory()->state(['title' => 'Primeiro']))->create(['created_at' => now()->subDays(2)]);
        $second = Review::factory()->for($user)->for(Book::factory()->state(['title' => 'Segundo']))->create();
        Review::factory()->create();

        $response = $this->getJson("/api/users/{$user->id}/reviews")->assertOk();

        expect(array_column($response->json('data.items'), 'id'))->toBe([$second->id, $first->id])
            ->and(array_column(array_column($response->json('data.items'), 'book'), 'title'))->toBe(['Segundo', 'Primeiro']);
    });

    it('answers 404 for an unknown user', function () {
        $this->getJson('/api/users/999999/reviews')->assertNotFound();
    });
});
