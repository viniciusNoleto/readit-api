// Árvore das conversas: (:Topic:Node) é a raiz, cada (:Comment:Node) aponta para o pai com [:REPLIES_TO].
// `:Node` é o rótulo comum aos dois: o pai de um comentário é procurado por `(:Node {id})`, com índice,
// seja ele o tópico ou outro comentário. Idempotente (rule 04/12.7): tudo `IF NOT EXISTS`.

CREATE CONSTRAINT node_id_unique IF NOT EXISTS FOR (n:Node) REQUIRE n.id IS UNIQUE;

// Tópicos de um livro, mais recentes e com atividade recente.
CREATE INDEX topic_book_id IF NOT EXISTS FOR (t:Topic) ON (t.book_id);
CREATE INDEX topic_created_at IF NOT EXISTS FOR (t:Topic) ON (t.created_at);
CREATE INDEX topic_last_activity_at IF NOT EXISTS FOR (t:Topic) ON (t.last_activity_at);
CREATE INDEX topic_author_id IF NOT EXISTS FOR (t:Topic) ON (t.author_id);

// Popularidade (comentários numa janela de tempo) e contagens por livro/tópico.
CREATE INDEX comment_created_at IF NOT EXISTS FOR (c:Comment) ON (c.created_at);
CREATE INDEX comment_topic_id IF NOT EXISTS FOR (c:Comment) ON (c.topic_id);
CREATE INDEX comment_book_id IF NOT EXISTS FOR (c:Comment) ON (c.book_id);

// Perfil: quantos comentários o usuário fez.
CREATE INDEX comment_author_id IF NOT EXISTS FOR (c:Comment) ON (c.author_id);
