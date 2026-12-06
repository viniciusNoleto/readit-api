<?php

namespace App\Actions\Conversation\Comment;

use App\Base\Graph\Graph;
use App\Base\Graph\GraphTransaction;
use App\Data\Conversation\CommentDTO;
use App\Data\Conversation\CreateCommentDTO;
use App\Events\Conversation\CommentCreated;
use App\Exceptions\ApiException;
use App\Jobs\NotifyCommentParticipantsJob;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class CreateCommentAction {

    /**
     * Espaço do advisory lock por tópico (`pg_advisory_xact_lock(espaço, hashtext(topic_id))`, forma de
     * duas chaves: família de locks por valor).
     */
    public const TOPIC_WRITE_LOCK_SPACE = 1;

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Pendura um comentário novo num nó do tópico (a raiz ou outro comentário), em qualquer profundidade.
     * Serialização por tópico: antes de tocar o grafo, uma transação do Postgres pega o advisory lock do
     * tópico e o segura até o fim. Criar a aresta `REPLIES_TO` faz o Neo4j travar, por conta própria, o
     * "grupo de relacionamentos" do pai, numa ordem que a aplicação não controla; com respostas simultâneas
     * no mesmo nó isso fechava ciclo com o lock do nó (DeadlockDetected em todas as execuções do teste de
     * concorrência). Com o advisory lock, só uma escrita por tópico chega ao grafo por vez; tópicos
     * diferentes seguem em paralelo. Quem segura esse lock não pega nenhum outro lock no Postgres (a
     * transação não grava nada lá), então ele não fecha ciclo do lado do Postgres (rule 05.7).
     *
     * Na transação do grafo:
     *  1. incrementa os contadores do tópico (`comments_count`, `last_activity_at`) e depois os do pai
     *     (`replies_count`). O `SET n.x = n.x + 1` trava o nó antes de ler (Cypher, "direct dependency"),
     *     então o contador não perde incremento nem contra a remoção de comentário, que não passa pelo
     *     advisory lock (ela trava só o nó removido e não cria aresta: um lock só, não fecha ciclo);
     *  2. com o pai travado, confere se ele foi removido (→ 422 `messages.comments.parent_deleted`, desfaz);
     *  3. cria o nó com `path` (ids da raiz até o pai), `depth` e cópias de `topic_id`/`book_id` (as
     *     listas de populares contam comentários por tópico e por livro sem percorrer a árvore).
     *
     * Erros: tópico inexistente → 404; pai que não é deste tópico → 422 `messages.comments.parent_not_found`.
     *
     * Depois do commit (nunca dentro da transação, que pode ser repetida): evento de tempo real
     * (`CommentCreated`, canais do tópico e do nó pai) e o job das notificações. Os dois vão para a fila;
     * se nem enfileirar der certo, o comentário **já está gravado**: o erro é logado e a resposta é 201
     * mesmo assim (devolver erro levaria o app a repetir e duplicar o comentário).
     *
     * @param string $topic_id id da rota (já validado como UUID pelo controller)
     * @param CreateCommentDTO $dto
     * @param User $author
     * @return CommentDTO
     * @throws ApiException
     * @throws Throwable
     */
    public function handle(string $topic_id, CreateCommentDTO $dto, User $author): CommentDTO {
        $parent_id = $dto->parent_id === null || $dto->parent_id === $topic_id ? null : $dto->parent_id;

        $comment = DB::transaction(function () use ($topic_id, $parent_id, $dto, $author) {
            DB::statement('SELECT pg_advisory_xact_lock(?, hashtext(?))', [self::TOPIC_WRITE_LOCK_SPACE, $topic_id]);

            return $this->write($topic_id, $parent_id, $dto, $author);
        }, attempts: config('database.transaction_attempts'));

        try {
            CommentCreated::dispatch($comment);
            NotifyCommentParticipantsJob::dispatch($comment->id);
        } catch (Throwable $exception) {
            Log::error('conversation.comment_side_effects_failed', ['comment_id' => $comment->id, 'exception' => $exception->getMessage()]);
            report($exception);
        }

        return $comment;
    }

    /**
     * A escrita no grafo (passos 1 a 3 do `handle`). Roda com o advisory lock do tópico já pego.
     *
     * @param string $topic_id
     * @param string|null $parent_id
     * @param CreateCommentDTO $dto
     * @param User $author
     * @return CommentDTO
     * @throws Throwable
     */
    private function write(string $topic_id, ?string $parent_id, CreateCommentDTO $dto, User $author): CommentDTO {
        return $this->graph->transaction(function (GraphTransaction $tx) use ($topic_id, $parent_id, $dto, $author) {
            $parent = $parent_id === null ? $this->lockTopicAsParent($tx, $topic_id) : $this->lockCommentAsParent($tx, $topic_id, $parent_id);

            if ($parent['deleted_at'] !== null) {
                throw new ApiException('messages.comments.parent_deleted');
            }

            $rows = $tx->run(<<<'CYPHER'
                MATCH (p:Node {id: $parent_id})
                CREATE (c:Comment:Node {
                    id: $id, topic_id: $topic_id, book_id: $book_id, parent_id: $parent_id,
                    path: $path, depth: size($path), body: $body,
                    author_id: $author_id, author_name: $author_name,
                    created_at: $now, replies_count: 0
                })-[:REPLIES_TO]->(p)
                RETURN c {.*} AS comment
                CYPHER, [
                'parent_id' => $parent['id'],
                'id' => (string)Str::uuid7(),
                'topic_id' => $topic_id,
                'book_id' => $parent['book_id'],
                'path' => [...$parent['path'], $parent['id']],
                'body' => $dto->body,
                'author_id' => $author->id,
                'author_name' => $author->name,
                'now' => $parent['now'],
            ]);

            return CommentDTO::fromGraph($rows[0]['comment'])->withAuthorAvatar([$author->id => $author->avatarUrl()]);
        });
    }

    /**
     * Resposta direta ao tópico: trava o tópico (contadores) e devolve o que o comentário copia dele.
     *
     * @param GraphTransaction $tx
     * @param string $topic_id
     * @return array{id: string, book_id: int|null, path: list<string>, deleted_at: null, now: string}
     */
    private function lockTopicAsParent(GraphTransaction $tx, string $topic_id): array {
        $now = graph_timestamp();
        $rows = $tx->run(<<<'CYPHER'
            MATCH (t:Topic:Node {id: $topic_id})
            SET t.comments_count = t.comments_count + 1, t.last_activity_at = $now
            SET t.replies_count = t.replies_count + 1
            RETURN t.book_id AS book_id
            CYPHER, ['topic_id' => $topic_id, 'now' => $now]);

        if ($rows === []) {
            throw new ModelNotFoundException('messages.topics.not_found');
        }

        return ['id' => $topic_id, 'book_id' => $rows[0]['book_id'], 'path' => [], 'deleted_at' => null, 'now' => $now];
    }

    /**
     * Resposta a um comentário: trava o tópico e depois o pai (sempre nessa ordem).
     *
     * @param GraphTransaction $tx
     * @param string $topic_id
     * @param string $parent_id
     * @return array{id: string, book_id: int|null, path: list<string>, deleted_at: string|null, now: string}
     */
    private function lockCommentAsParent(GraphTransaction $tx, string $topic_id, string $parent_id): array {
        $now = graph_timestamp();
        $rows = $tx->run(<<<'CYPHER'
            MATCH (t:Topic:Node {id: $topic_id})
            MATCH (p:Comment:Node {id: $parent_id}) WHERE p.topic_id = t.id
            SET t.comments_count = t.comments_count + 1, t.last_activity_at = $now
            SET p.replies_count = p.replies_count + 1
            RETURN p.path AS path, p.deleted_at AS deleted_at, t.book_id AS book_id
            CYPHER, ['topic_id' => $topic_id, 'parent_id' => $parent_id, 'now' => $now]);

        if ($rows === []) {
            if ($tx->run('MATCH (t:Topic:Node {id: $id}) RETURN t.id AS id', ['id' => $topic_id]) === []) {
                throw new ModelNotFoundException('messages.topics.not_found');
            }

            throw new ApiException('messages.comments.parent_not_found');
        }

        return [
            'id' => $parent_id,
            'book_id' => $rows[0]['book_id'],
            'path' => array_values(array_map('strval', (array)$rows[0]['path'])),
            'deleted_at' => $rows[0]['deleted_at'],
            'now' => $now,
        ];
    }
}
