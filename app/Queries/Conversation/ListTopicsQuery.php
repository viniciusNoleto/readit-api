<?php

namespace App\Queries\Conversation;

use App\Base\Graph\Graph;
use App\Data\Conversation\ListTopicsDTO;
use App\Data\Conversation\TopicDTO;
use App\Enum\Common\PopularityPeriodEnum;
use App\Enum\Conversation\TopicSortEnum;
use App\Models\Catalog\Book;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

final class ListTopicsQuery {

    public function __construct(private readonly Graph $graph) {
    }

    /**
     * Tópicos (todos públicos), de todos os livros ou de um, paginados: última atividade, criação mais
     * recente ou populares (quantas pessoas diferentes comentaram nos últimos 7 dias, sem contar comentários
     * removidos; empate pela última atividade). O título do livro vem do Postgres numa consulta só.
     *
     * @param ListTopicsDTO $dto
     * @return LengthAwarePaginator<int, TopicDTO>
     */
    public function get(ListTopicsDTO $dto): LengthAwarePaginator {
        $filter = $dto->book_id === null ? '' : 'WHERE t.book_id = $book_id';
        $parameters = ['book_id' => $dto->book_id, 'skip' => ($dto->page - 1) * $dto->per_page, 'limit' => $dto->per_page];

        $total = (int)$this->graph->read("MATCH (t:Topic) {$filter} RETURN count(t) AS total", $parameters)[0]['total'];
        $rows = $dto->sort === TopicSortEnum::POPULAR
            ? $this->graph->read(<<<CYPHER
                MATCH (t:Topic) {$filter}
                OPTIONAL MATCH (c:Comment {topic_id: t.id}) WHERE c.created_at >= \$since AND c.deleted_at IS NULL
                WITH t, count(DISTINCT c.author_id) AS people
                RETURN t {.*} AS topic ORDER BY people DESC, t.last_activity_at DESC, t.id DESC SKIP \$skip LIMIT \$limit
                CYPHER, [...$parameters, 'since' => graph_timestamp(PopularityPeriodEnum::WEEK->since())])
            : $this->graph->read("MATCH (t:Topic) {$filter} RETURN t {.*} AS topic ORDER BY {$this->order($dto->sort)} SKIP \$skip LIMIT \$limit", $parameters);

        $topics = array_map(fn(array $row) => TopicDTO::fromGraph($row['topic']), $rows);
        $titles = Book::titlesFor(array_values(array_filter(array_map(fn(TopicDTO $topic) => $topic->book_id, $topics))));
        $urls = User::avatarUrlsFor(array_map(fn(TopicDTO $topic) => $topic->author_id, $topics));

        return new LengthAwarePaginator(
            items: array_map(fn(TopicDTO $topic) => $topic->withBookTitle($titles)->withAuthorAvatar($urls), $topics),
            total: $total,
            perPage: $dto->per_page,
            currentPage: $dto->page,
        );
    }

    /**
     * @param TopicSortEnum $sort
     * @return string
     */
    private function order(TopicSortEnum $sort): string {
        return $sort === TopicSortEnum::RECENT ? 't.created_at DESC, t.id DESC' : 't.last_activity_at DESC, t.id DESC';
    }
}
