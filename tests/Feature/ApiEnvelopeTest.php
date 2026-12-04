<?php

use App\Base\Graph\Graph;
use App\Models\Catalog\Book;
use App\Models\User;

it('rejects a malformed JSON body with 400 instead of treating it as empty', function () {
    $this->withToken(accessToken(User::factory()->admin()->create()))
        ->call('POST', '/api/books', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{"title": "Dom')
        ->assertStatus(400)
        ->assertJsonPath('data', null)
        ->assertJsonPath('message.en-us', 'Invalid data.');
});

it('answers 500 with the message of each read operation when its database fails', function (string $table, string $path, string $message) {
    Book::factory()->create();
    failTable($table);

    $this->getJson($path)->assertServerError()->assertJsonPath('message.en-us', $message)->assertJsonPath('data', null);
})->with([
    'books' => ['books', '/api/books', 'Error fetching books.'],
    'popular books' => ['reviews', '/api/books/popular', 'Error fetching books.'],
    'user profile' => ['reviews', '/api/users/1', 'Error fetching the profile.'],
]);

it('answers 500 with the message of each conversation read when the graph is down', function (string $path, string $message) {
    config(['graph.uri' => 'bolt://127.0.0.1:1']);
    app(Graph::class)->disconnect();

    try {
        $this->getJson($path)->assertServerError()->assertJsonPath('message.en-us', $message);
    } finally {
        config(['graph.uri' => config('graph.testing_uri')]);
        app(Graph::class)->disconnect();
    }
})->with([
    'topics' => ['/api/topics', 'Error fetching topics.'],
    'popular topics' => ['/api/topics/popular', 'Error fetching topics.'],
]);

it('answers 500 with the specific message when marking notifications fails', function () {
    $user = User::factory()->create();
    $token = accessToken($user);
    failTable('notifications');

    $this->withToken($token)->postJson('/api/notifications/read-all')->assertServerError()->assertJsonPath('message.en-us', 'Error updating notifications.');
});
