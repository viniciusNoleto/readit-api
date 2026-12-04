<?php

use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| Um clube do livro do cadastro à conversa: documentação executável do produto. Tudo pelos endpoints,
| como o app faria.
*/

it('runs a book club: sign-up, catalog, reviews, a threaded conversation, notifications and popularity', function () {
    Carbon::setTestNow('2026-12-01 19:00:00');

    // 1. Três leitores criam conta (sem confirmação) e já saem logados.
    $session = fn(string $name, string $email) => $this->postJson('/api/auth/register', ['name' => $name, 'email' => $email, 'password' => 'secret123'])
        ->assertCreated()->json('data');
    $ana = $session('Ana', 'ana@example.com');
    $bia = $session('Bia', 'bia@example.com');
    $caio = $session('Caio', 'caio@example.com');

    // 2. O catálogo é curado: Ana não adiciona livros; o admin (criado na instalação) adiciona o livro do mês.
    // Todos navegam pela lista sem precisar de conta.
    $this->withToken($ana['access_token'])->postJson('/api/books', ['title' => 'Dom Casmurro', 'author' => 'Machado de Assis'])->assertForbidden();
    $book = $this->withToken(accessToken(User::factory()->admin()->create()))
        ->postJson('/api/books', ['title' => 'Dom Casmurro', 'author' => 'Machado de Assis', 'isbn' => '978-85-359-0277-1', 'published_year' => 1899])
        ->assertCreated()->json('data');
    Book::factory()->create(['title' => 'Memórias Póstumas de Brás Cubas']);
    $this->withoutToken()->getJson('/api/books?search=casmurro')->assertOk()->assertJsonPath('data.items.0.id', $book['id']);

    // 3. Bia e Caio leem e avaliam (só avalia quem marcou como lido). Avaliação não é conversa: não tem respostas.
    $this->withToken($bia['access_token'])->postJson('/api/reading-logs', ['book_id' => $book['id'], 'read_on' => now()->toDateString(), 'pages' => 80])->assertCreated();
    $this->withToken($bia['access_token'])->getJson("/api/books/{$book['id']}/shelf")->assertJsonPath('data.status', 'reading');
    $this->withToken($caio['access_token'])->postJson("/api/books/{$book['id']}/reviews", ['rating' => 4])->assertUnprocessable();
    foreach ([$bia, $caio] as $reader) {
        $this->withToken($reader['access_token'])->putJson("/api/books/{$book['id']}/shelf", ['status' => 'read'])->assertOk();
    }
    $this->withToken($bia['access_token'])->postJson("/api/books/{$book['id']}/reviews", ['rating' => 5, 'body' => 'Capitu é genial.'])->assertCreated();
    $this->withToken($caio['access_token'])->postJson("/api/books/{$book['id']}/reviews", ['rating' => 4])->assertCreated();
    $this->withToken($caio['access_token'])->postJson("/api/books/{$book['id']}/reviews", ['rating' => 1])->assertConflict();
    $this->withoutToken()->getJson("/api/books/{$book['id']}")->assertJsonPath('data.rating_average', '4.50');

    // 4. Ana abre um tópico sobre o livro; a conversa vira uma árvore.
    $topic = $this->withToken($ana['access_token'])
        ->postJson('/api/topics', ['title' => 'Capitu traiu?', 'body' => 'Vamos à pergunta de sempre.', 'book_id' => $book['id']])
        ->assertCreated()->json('data');
    $comment = fn(array $who, ?string $parent, string $body) => $this->withToken($who['access_token'])
        ->postJson("/api/topics/{$topic['id']}/comments", ['parent_id' => $parent, 'body' => $body])
        ->assertCreated()->json('data');

    $bia_root = $comment($bia, null, 'Traiu, os olhos de ressaca não mentem.');
    $caio_reply = $comment($caio, $bia_root['id'], 'Bentinho é narrador suspeito!');
    $bia_deeper = $comment($bia, $caio_reply['id'], 'Suspeito, mas tem o Ezequiel...');
    $ana_deepest = $comment($ana, $bia_deeper['id'], 'A semelhança pode ser só ciúme do Bentinho.');

    // 5. Quem está "dentro" do nó do Caio vê o caminho e as respostas abaixo dele (e assina `nodes.{id}`).
    $node = $this->withoutToken()->getJson("/api/topics/{$topic['id']}/comments/{$caio_reply['id']}?depth=3")->assertOk();
    expect(array_column($node->json('data.ancestors'), 'id'))->toBe([$bia_root['id']])
        ->and($node->json('data.replies.0.id'))->toBe($bia_deeper['id'])
        ->and($node->json('data.replies.0.replies.0.id'))->toBe($ana_deepest['id'])
        ->and($node->json('data.channel'))->toBe("nodes.{$caio_reply['id']}");

    // 6. Notificações: Ana soube da resposta ao tópico; Caio, da resposta ao comentário dele; Bia, da
    //    resposta da Ana ao comentário dela.
    $types = fn(array $who) => array_column($this->withToken($who['access_token'])->getJson('/api/notifications')->json('data.items'), 'type');
    expect($types($ana))->toBe(['topic_reply'])
        ->and($types($caio))->toBe(['comment_reply'])
        ->and($types($bia))->toBe(['comment_reply', 'comment_reply']);

    // 7. Caio comenta na raiz, no mesmo nível da Bia: ela é avisada como "mesmo nível", Ana como dona do tópico.
    $comment($caio, null, 'Para mim, foi Escobar.');
    expect($types($bia)[0])->toBe('sibling_comment')
        ->and($types($ana)[0])->toBe('topic_reply');

    // 8. Os populares da semana mostram a conversa e o livro; o perfil da Bia mostra a avaliação dela.
    $this->withoutToken()->getJson('/api/topics/popular?period=7')->assertJsonPath('data.0.topic.id', $topic['id'])->assertJsonPath('data.0.score', 5);
    $this->getJson('/api/books/popular?period=7')->assertJsonPath('data.0.book.id', $book['id'])->assertJsonPath('data.0.activity', ['reviews' => 2, 'topics' => 1, 'comments' => 5]);
    $this->getJson("/api/users/{$bia['user']['id']}/reviews")->assertJsonPath('data.items.0.body', 'Capitu é genial.');
    $this->getJson("/api/users/{$bia['user']['id']}")->assertJsonPath('data.comments_count', 2);

    // 9. O livro tem conversa: a moderação não consegue excluí-lo.
    $admin = User::factory()->admin()->create();
    $this->withToken(accessToken($admin))->deleteJson("/api/books/{$book['id']}")->assertConflict();

    Carbon::setTestNow();
});
