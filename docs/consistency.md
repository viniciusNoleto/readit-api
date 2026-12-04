# Consistency: two databases, one conversation tree

This is the human explanation of how Readit stays correct when requests race. [`AGENTS.md`](../AGENTS.md) has the short rules for whoever writes code; the proofs are the tests in [`tests/Concurrency`](../tests/Concurrency), which fork real processes against Postgres and Neo4j **with transaction retries turned off**, so a deadlock shows up as a failed process instead of being hidden by a retry.

Readit keeps users, books, reviews and notifications in **Postgres** and the conversations in **Neo4j**: a topic is the root node `(:Topic:Node)` and every comment is a `(:Comment:Node)` pointing to its parent with `[:REPLIES_TO]`. There is no transaction that spans both databases and no foreign key between them. Everything below is about living with that.

## 1. The tree must not lie about itself

Every node carries numbers and copies that the screens read without walking the tree:

| Property | Meaning | Who writes it |
|---|---|---|
| `Topic.comments_count` | comments in the whole tree | `CreateCommentAction`, +1 per comment |
| `Node.replies_count` | direct children (topic or comment) | `CreateCommentAction`, +1 on the parent |
| `Topic.last_activity_at` | last comment (or the creation) | `CreateCommentAction` |
| `Comment.path`, `depth` | ids from the root to the parent; `size(path)` | `CreateCommentAction`, once, at creation |
| `Comment.topic_id`, `book_id` | copies of the topic's | `CreateCommentAction`, once |

`path` and the copies never change because the tree never changes shape: comments are not moved, and a removed comment stays as a node without text (`deleted_at`), so its replies keep hanging from it. The counters count **nodes**, so removal does not touch them either.

**How it is guaranteed.** Two nets, as in the project it was inherited from:

- *Dynamic (behavior):* after **every** Feature and Concurrency test, `graphTreeViolations()` (`tests/Pest.php`) recomputes each property from the real structure (children per node, comments per topic, the parent edge, the path of the parent + the parent) and the test fails if anything differs. Any write that skipped a rule, from anywhere, breaks the test that exercised it. `CommentTest` › *tree invariants* proves the check detects a counter changed by hand and a comment hanging from the wrong parent.
- *Static (heuristic):* `ArchitectureTest` fails when Cypher with a write clause (`CREATE`, `SET`, `MERGE`, `DELETE`…) appears outside an Action that uses `$this->graph->transaction(`. It catches the common slip (a write in a Query, in auto-commit, without retry); it does not prove every path is right.

## 2. Counters under concurrency

Twelve people answer the same comment at the same instant. Each transaction does `SET p.replies_count = p.replies_count + 1`.

- In Cypher, when the right side of a `SET` reads the property being written ("direct dependency"), Neo4j takes the node's **write lock before reading**. So increments are never lost.
- But creating the edge `(c)-[:REPLIES_TO]->(p)` makes Neo4j take, on its own, a lock on the **relationship group** of `p`, and its order relative to the node lock is not under our control. With parallel replies to the same node this formed a cycle — `NODE(p) → tx A → RELATIONSHIP_GROUP(p) → tx B → NODE(p)` — in **every** run of the concurrency test, even after reordering the `SET`s.

**The fix: one writer per topic.** `CreateCommentAction` opens a Postgres transaction and takes `pg_advisory_xact_lock(1, hashtext(topic_id))` **before** touching the graph, holding it until the graph transaction commits. Comments on the same topic now reach Neo4j one at a time; different topics still run in parallel.

Why that lock cannot deadlock on the Postgres side: the transaction that holds it takes no other Postgres lock (it writes nothing there). A transaction that holds a lock and never waits for another one cannot be part of a cycle.

Why comment removal does not need it: `DeleteCommentAction` locks only the removed node and creates no edge — one lock, no cycle. Its `SET` still serializes it with a concurrent reply to the same node, so "reply to a removed comment" is decided on the committed state (→ 422).

Proof: `ConversationConcurrencyTest` › *keeps the reply counters exact and never deadlocks when many people answer the same node at once* — 12 processes, half replying to a comment and half to the root, no retries; every process succeeds and the counters are exactly 7, 13 and 6. Without the advisory lock the same test failed with `Neo.TransientError.Transaction.DeadlockDetected` in all five runs.

## 3. A topic must not point to a deleted book

A topic may be about a book (`Topic.book_id`). The book lives in Postgres; nothing stops the graph from keeping an id of a book that no longer exists. The moderation can delete a book only if it has no topics and no reviews. The race:

```
admin: DELETE book 7                    reader: create topic about book 7
  1. count topics of book 7 → 0
                                          2. SELECT book 7 → exists
                                          3. CREATE topic {book_id: 7} in Neo4j, commit
  4. DELETE book 7, commit                → orphan topic
```

**The fix: a Postgres row lock that spans the graph write.**

- `CreateTopicAction` opens a Postgres transaction, reads the book with **`FOR KEY SHARE`** (`Book::lockedAgainstDeletion()`), writes the topic to Neo4j and only then commits Postgres.
- `DeleteBookAction` locks the book with **`FOR UPDATE`** first and only then counts topics in Neo4j.

`FOR UPDATE` conflicts with `FOR KEY SHARE`, so one always waits for the other:

- topic first: the deletion waits; when it gets the lock, the topic is already committed in Neo4j → count 1 → **409** `books.has_topics`;
- deletion first: the topic creation waits; when it gets the lock, the row is gone → **422** `topics.book_not_found`, nothing written to Neo4j.

`FOR KEY SHARE` does not conflict with another `FOR KEY SHARE` nor with a plain `UPDATE` of the book, so topics about the same book are still created in parallel and the moderation can still edit the book.

The Postgres transaction of the topic writes nothing. If its commit failed after the graph commit, there would be nothing to undo in Postgres; the topic would exist, which is the correct outcome.

Proof: `ConversationConcurrencyTest` › *never leaves a topic pointing to a deleted book when the book is deleted while topics are being created* — four rounds of six topic creators against one deletion, no retries; the invariant is "book deleted ⇒ zero topics; book kept ⇒ the deletion said *has topics*". With the `FOR KEY SHARE` removed, it failed in three out of three runs ("book deleted with 6 topics").

## 4. Side effects happen after the commit, and never undo it

Creating a comment has two consequences outside the graph: the realtime event (`CommentCreated`, to Reverb) and the notification fan-out (`NotifyCommentParticipantsJob`). Both are **dispatched after** the graph transaction returns, never inside it — the transaction callback may run more than once (retry), and an event sent from inside it could announce a comment that was rolled back. `ArchitectureTest` checks this heuristically.

Both go through the queue (`QUEUE_CONNECTION=redis`, the `queue` container), so the request does not wait for Reverb nor for hundreds of notification inserts. If even queuing fails, the comment **is already saved**: the error is logged and the answer is still `201`. Answering an error would make the app retry and post the comment twice.

The fan-out is idempotent: `INSERT … ON CONFLICT (user_id, comment_id) DO NOTHING RETURNING id`, and only the rows inserted now are broadcast. A retried job neither duplicates nor re-sends (`NotificationTest` › *is idempotent*).

## 5. What the API does, by situation

| Situation | Source | API answer | Why |
|---|---|---|---|
| Postgres deadlock / serialization after the retries | SQLSTATE `40P01` / `40001` | 409 `concurrency_conflict` | nothing was saved; try again |
| Postgres lock not obtained in `lock_timeout` | SQLSTATE `55P03` | 409, no retry | it already waited 5 s |
| Neo4j transient error after the retries | `Neo.TransientError.*` (`DeadlockDetected`, `LockAcquisitionTimeout`) | 409 | same as above; retried by `Graph::transaction` up to `NEO4J_TRANSACTION_ATTEMPTS` |
| Neo4j client error | `Neo.ClientError.*` | 500 with the operation message, logged | a bug, not a race; never retried |
| Neo4j unreachable | connection exception | 500 with the operation message; `/up` → 500 | the healthcheck and the external monitor see it |
| Two identical reviews at once | unique `(user_id, book_id)`, `23505` | 201 for one, 409 `already_reviewed` for the others | the index decides, not an `exists()` |
| Two identical sign-ups at once | unique `email`, `23505` | 201 / 409 `email_taken` | same |

The retry of the graph is ours (`App\Base\Graph\Graph::transaction`), not the client library's, which retries three times, fixed, with no way to turn it off. Ours reads the attempts from config, so the concurrency tests run with one attempt (`withoutTransactionRetries()` sets both `database.transaction_attempts` and `graph.transaction_attempts`), and decides by the error classification, never by the message text (`GraphTransactionRetryTest`).

## 6. Checklist for the next write

- [ ] Graph write in an Action, inside `$this->graph->transaction(...)`; side effects after it returns.
- [ ] A new write that adds a node or an edge under a topic takes the topic's advisory lock first (`CreateCommentAction::TOPIC_WRITE_LOCK_SPACE`), or a concurrency test proves it does not need it.
- [ ] A new graph property derived from the structure is added to `graphTreeViolations()`.
- [ ] A new reference from the graph to a Postgres row (like `book_id`) has a deletion rule: lock the row in both paths, or forbid the deletion, with a concurrency test.
- [ ] A new fan-out is idempotent (unique index + `ON CONFLICT DO NOTHING`).
- [ ] The concurrency test runs inside `withoutTransactionRetries()` and was seen failing without the protection.
