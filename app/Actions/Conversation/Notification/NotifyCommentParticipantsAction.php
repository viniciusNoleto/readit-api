<?php

namespace App\Actions\Conversation\Notification;

use App\Base\Graph\Graph;
use App\Enum\Conversation\NotificationTypeEnum;
use App\Events\Conversation\NotificationCreated;
use App\Models\Conversation\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class NotifyCommentParticipantsAction {

    /** Linhas por INSERT (cada linha tem 9 parâmetros; o Postgres aceita até 65535 por consulta). */
    private const CHUNK = 500;

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Notifica quem participa do ponto da árvore onde o comentário novo caiu:
     * - o autor do nó pai: `topic_reply` (o pai é o tópico) ou `comment_reply` (o pai é um comentário dele);
     * - os autores dos outros comentários com o mesmo pai, os "irmãos": `sibling_comment`.
     * O autor do comentário novo nunca é notificado; cada pessoa recebe uma notificação só (resposta direta
     * vale mais que irmão); comentários removidos não contam como participação.
     *
     * Idempotente: `INSERT … ON CONFLICT (user_id, comment_id) DO NOTHING`. Só as linhas que entraram agora
     * geram o evento `NotificationCreated` (canal privado do usuário), então repetir o job não reenvia.
     *
     * @param string $comment_id
     * @return int quantas notificações foram criadas
     * @throws Throwable
     */
    public function handle(string $comment_id): int {
        $rows = $this->graph->read(<<<'CYPHER'
            MATCH (c:Comment:Node {id: $id})-[:REPLIES_TO]->(p:Node)
            MATCH (t:Topic:Node {id: c.topic_id})
            OPTIONAL MATCH (s:Comment)-[:REPLIES_TO]->(p)
                WHERE s.id <> c.id AND s.deleted_at IS NULL
            RETURN c {.*} AS comment, t.title AS topic_title,
                   p.author_id AS parent_author_id, p:Topic AS parent_is_topic, p.deleted_at AS parent_deleted_at,
                   collect(DISTINCT s.author_id) AS sibling_author_ids
            CYPHER, ['id' => $comment_id]);

        if ($rows === [] || isset($rows[0]['comment']['deleted_at'])) {
            return 0;
        }

        $row = $rows[0];
        $comment = $row['comment'];
        $actor_id = (int)$comment['author_id'];
        $recipients = [];

        foreach ($row['sibling_author_ids'] as $user_id) {
            $recipients[(int)$user_id] = NotificationTypeEnum::SIBLING_COMMENT;
        }

        if ($row['parent_deleted_at'] === null) {
            $recipients[(int)$row['parent_author_id']] = $row['parent_is_topic'] ? NotificationTypeEnum::TOPIC_REPLY : NotificationTypeEnum::COMMENT_REPLY;
        }

        unset($recipients[$actor_id]);

        $base = [
            'actor_id' => $actor_id,
            'actor_name' => Str::limit((string)$comment['author_name'], 150, ''),
            'topic_id' => $comment['topic_id'],
            'topic_title' => Str::limit((string)$row['topic_title'], 200, ''),
            'comment_id' => $comment['id'],
            'parent_id' => $comment['parent_id'],
            'excerpt' => Str::limit((string)$comment['body'], 277),
        ];

        $created = 0;

        foreach (array_chunk($recipients, self::CHUNK, true) as $chunk) {
            foreach ($this->insert($chunk, $base) as $notification) {
                NotificationCreated::dispatch($notification);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Insere as que ainda não existem e devolve só essas. Usuário que não existe mais no Postgres (FK) é
     * filtrado pelo `JOIN users`: não derruba o lote inteiro.
     *
     * @param array<int, NotificationTypeEnum> $recipients `user_id => tipo`
     * @param array<string, mixed> $base
     * @return list<Notification>
     */
    private function insert(array $recipients, array $base): array {
        $values = [];
        $bindings = [];

        foreach ($recipients as $user_id => $type) {
            $values[] = '(?::bigint, ?::varchar)';
            array_push($bindings, $user_id, $type->value);
        }

        $inserted = DB::select(
            'INSERT INTO notifications (user_id, type, actor_id, actor_name, topic_id, topic_title, comment_id, parent_id, excerpt, created_at)
             SELECT r.user_id, r.type, ?, ?, ?::uuid, ?, ?::uuid, ?::uuid, ?, now()
             FROM (VALUES ' . implode(', ', $values) . ') AS r (user_id, type)
             JOIN users ON users.id = r.user_id
             ON CONFLICT (user_id, comment_id) DO NOTHING
             RETURNING id',
            [
                $base['actor_id'], $base['actor_name'], $base['topic_id'], $base['topic_title'],
                $base['comment_id'], $base['parent_id'], $base['excerpt'], ...$bindings,
            ]
        );

        if ($inserted === []) {
            return [];
        }

        return Notification::query()->with(Notification::RESPONSE_RELATIONS)->whereIn('id', array_column($inserted, 'id'))->orderBy('id')->get()->all();
    }
}
