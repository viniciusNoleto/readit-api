<?php

use App\Actions\Catalog\Book\DeleteBookAction;
use App\Actions\Catalog\Review\CreateReviewAction;
use App\Actions\Conversation\Comment\CreateCommentAction;
use App\Actions\Conversation\Topic\CreateTopicAction;
use App\Actions\Reading\ReadingLog\CreateReadingLogAction;
use App\Actions\Reading\Shelf\SaveShelfItemAction;
use App\Base\Graph\Graph;
use App\Data\Catalog\SaveReviewDTO;
use App\Data\Conversation\CreateCommentDTO;
use App\Data\Conversation\CreateTopicDTO;
use App\Data\Reading\CreateReadingLogDTO;
use App\Data\Reading\SaveShelfItemDTO;
use App\Enum\Reading\ShelfStatusEnum;
use App\Models\Catalog\Book;
use App\Models\Catalog\Review;
use App\Models\Reading\ShelfItem;
use App\Models\User;

/*
| Processos de verdade (pcntl_fork), cada um com as próprias conexões ao Postgres e ao Neo4j, largando no
| mesmo instante e **sem retry** (`withoutTransactionRetries`): um deadlock aparece como falha no resultado
| do processo em vez de ser absorvido. Depois de cada teste, `graphTreeViolations()` confere a árvore.
| O mecanismo de cada garantia está em docs/consistency.md.
*/

it('keeps a book on one shelf only when shelf changes and diary entries arrive at once', function () {
    $user = User::factory()->create();
    $book = Book::factory()->create();

    $results = withoutTransactionRetries(fn() => runConcurrently(8, function (int $worker) use ($user, $book) {
        if ($worker % 2 === 0) {
            return app(SaveShelfItemAction::class)->handle($book->id, new SaveShelfItemDTO(ShelfStatusEnum::WANT_TO_READ), $user->fresh())->status->value;
        }

        return app(CreateReadingLogAction::class)->handle(new CreateReadingLogDTO($book->id, now()->toDateString(), 10, null), $user->fresh())->id;
    }));

    expect(collect($results)->where('ok', false)->all())->toBe([])
        ->and(ShelfItem::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('keeps one review per user and book when the same review arrives many times at once', function () {
    $user = User::factory()->create();
    $book = Book::factory()->create();
    ShelfItem::factory()->read()->for($user)->for($book)->create();

    $results = withoutTransactionRetries(fn() => runConcurrently(8, function () use ($user, $book) {
        return app(CreateReviewAction::class)->handle($book->id, new SaveReviewDTO(rating: 4, body: null), $user->fresh())->id;
    }));

    expect(collect($results)->where('ok', true))->toHaveCount(1)
        ->and(collect($results)->where('ok', false)->pluck('key')->unique()->values()->all())->toBe(['messages.reviews.already_reviewed'])
        ->and(Review::query()->count())->toBe(1);
});

it('keeps the reply counters exact and never deadlocks when many people answer the same node at once', function () {
    $topic = app(CreateTopicAction::class)->handle(new CreateTopicDTO('T', 'B', null), User::factory()->create());
    $parent = app(CreateCommentAction::class)->handle($topic->id, new CreateCommentDTO(null, 'Pai'), User::factory()->create());
    $users = User::factory()->count(12)->create();

    // Metade responde o comentário (trava o pai e depois o tópico), metade responde a raiz (trava só o
    // tópico): os dois caminhos disputam o nó do tópico ao mesmo tempo.
    $results = withoutTransactionRetries(fn() => runConcurrently(12, function (int $worker) use ($topic, $parent, $users) {
        $parent_id = $worker % 2 === 0 ? $parent->id : null;

        return app(CreateCommentAction::class)->handle($topic->id, new CreateCommentDTO($parent_id, "R{$worker}"), $users[$worker])->id;
    }));

    expect(collect($results)->where('ok', false)->all())->toBe([]);

    $counts = app(Graph::class)->read(<<<'CYPHER'
        MATCH (t:Topic {id: $topic}), (p:Comment {id: $parent})
        RETURN t.replies_count AS topic_replies, t.comments_count AS comments, p.replies_count AS parent_replies
        CYPHER, ['topic' => $topic->id, 'parent' => $parent->id]);

    expect($counts)->toBe([['topic_replies' => 7, 'comments' => 13, 'parent_replies' => 6]]);
});

it('never leaves a topic pointing to a deleted book when the book is deleted while topics are being created', function () {
    // Sem a trava `FOR KEY SHARE` do livro na criação do tópico, a exclusão pode contar "0 tópicos" entre o
    // `SELECT` do livro e o commit no Neo4j, e o tópico fica órfão. Algumas rodadas aumentam a chance de
    // cair nessa janela.
    $admin = User::factory()->admin()->create();
    $users = User::factory()->count(6)->create();

    foreach (range(1, 4) as $round) {
        $book = Book::factory()->create();

        $results = withoutTransactionRetries(fn() => runConcurrently(7, function (int $worker) use ($book, $users) {
            if ($worker === 0) {
                app(DeleteBookAction::class)->handle($book->id);

                return 'deleted';
            }

            return app(CreateTopicAction::class)->handle(new CreateTopicDTO("T{$worker}", 'B', $book->id), $users[$worker - 1])->id;
        }));

        $topics = (int)app(Graph::class)->read('MATCH (t:Topic {book_id: $id}) RETURN count(t) AS total', ['id' => $book->id])[0]['total'];
        $book_exists = Book::query()->whereKey($book->id)->exists();
        $created = collect($results)->filter(fn($r) => $r['ok'] && $r['value'] !== 'deleted')->count();
        $errors = collect($results)->where('ok', false)->pluck('key')->unique()->sort()->values()->all();

        // Ou o livro saiu e nenhum tópico aponta para ele, ou ficou e a exclusão respondeu "tem tópicos".
        expect($topics)->toBe($created, "rodada {$round}")
            ->and($book_exists ? $topics > 0 : $topics === 0)->toBeTrue("rodada {$round}: livro " . ($book_exists ? 'ficou' : 'saiu') . " com {$topics} tópicos")
            ->and(array_diff($errors, ['messages.books.has_topics', 'messages.topics.book_not_found']))->toBe([], "rodada {$round}");
    }
});
