# Readit API

REST API of **Readit**, a social network for readers: browse a book catalog, rate and review books, keep a public profile with every review you made, and talk about books in public conversations shaped as trees, where every comment is a node and any node can be answered, as deep as the conversation goes. Replies notify the people involved, and whoever has a node of a conversation open sees new replies to it in real time.

Built with **Laravel 13** (PHP 8.5), **PostgreSQL 16**, **Neo4j** (the conversations), **Redis** (queue, cache, rate limit) and **Laravel Reverb** (WebSocket). The app that consumes this API is a separate project that comes next.

[![CI](../../actions/workflows/ci.yml/badge.svg)](../../actions/workflows/ci.yml)

## Why two databases

- **Neo4j holds the conversations.** A topic is the root node `(:Topic:Node)` and each comment is a `(:Comment:Node)` with an edge `[:REPLIES_TO]` to the node it answers. "The path from the root to this comment", "the replies under this node, three levels down" and "the authors at the same level as this reply" are graph questions; in a relational table they become recursive CTEs over an ever-growing adjacency list.
- **Postgres holds everything else that is data**: users and sessions, the book catalog, reviews, notifications and the jobs that exhausted their retries (`failed_jobs`). These are tables with foreign keys, unique indexes and `CHECK`s, which is where Postgres is strongest.
- **Redis holds what is transient and hot**: the job queue (notifications and realtime events), the cache, the rate limiter counters and the refresh dedupe lock. Every request with a rate limit and every comment touches it, and none of it needs a foreign key; keeping it off Postgres keeps polling and counter churn away from the relational data. AOF persistence (a queued job survives a restart) and `noeviction` (out of memory, a write fails loudly instead of dropping a job).

The price is that no transaction or foreign key spans both. How the API stays consistent anyway (a topic never points to a deleted book, reply counters are exact under concurrency, side effects never announce something that was rolled back) is explained in [`docs/consistency.md`](docs/consistency.md) and proven by the tests in [`tests/Concurrency`](tests/Concurrency).

## How the app will consume it

- JSON over HTTP, every response in the same envelope (below), messages already translated into the three languages the app supports.
- Sessions with opaque tokens: the app keeps them and sends `Authorization: Bearer <access_token>`; the API reads and writes no cookies.
- Realtime over WebSocket (Pusher protocol, served by Reverb behind the same host): `ws(s)://<api host>/app/<REVERB_APP_KEY>`. Any Pusher client (`pusher-js`, Laravel Echo, `pusher-websocket-swift`, `pusher-websocket-java`) works.

## Stack

| | |
|---|---|
| Language / framework | PHP 8.5, Laravel 13, `spatie/laravel-data` (DTOs) |
| Databases | PostgreSQL 16 (relational data, failed jobs), Redis 8 (queue, cache, rate limit, locks; `phpredis`), Neo4j 2026.10 community (conversation trees) through `laudis/neo4j-php-client` (Bolt) |
| Realtime | Laravel Reverb (WebSocket), events delivered through the queue |
| Runtime | Laravel Octane on RoadRunner (long-lived workers) behind nginx; Docker Compose: nginx, php (Octane), queue worker, Reverb, scheduler, Postgres, Neo4j, Redis |
| Tests | Pest against real Postgres and Neo4j servers, including forked-process concurrency tests and requests from different users through one Octane worker |

## Quality gates

| Gate | Tool | Command |
|---|---|---|
| Style | Pint (`pint.json`, the house style) | `make lint` |
| Static analysis | Larastan level 5, no baseline | `make analyse` |
| Vulnerabilities | `composer audit --locked` | `make audit` |
| Tests | Pest: Unit, Feature, Concurrency, Octane | `make test` |
| Coverage | pcov, minimum 95% (today ~97%) | `make test-coverage` |
| Ops scripts | ShellCheck | `make lint-scripts` |

`make ci` runs lint, analysis, audit and tests. GitHub Actions runs the same, with the tests **inside the production PHP image** and Postgres, Neo4j and Redis as services. Docker images are pinned by exact tag, Actions by commit SHA; Dependabot proposes updates as pull requests.

## Response format

```json
{
    "success": true,
    "message": { "pt-br": "Livro adicionado ao catálogo.", "es-mx": "Libro agregado al catálogo.", "en-us": "Book added to the catalog." },
    "data": { "id": 1, "title": "Dom Casmurro", "...": "..." }
}
```

Errors always have `data: null`. Lists are `{ "items": [...], "meta": { "page", "per_page", "total", "last_page" } }` (`?page=` and `?per_page=` from 1 to 100; invalid values fall back to the defaults). Keys are snake_case; Postgres ids are numbers, conversation ids (topics and comments) are UUID strings. Every response carries an `X-Request-Id` header (an incoming valid one is reused), which is also in every log line of the request.

| Status | When |
|---|---|
| 400 | malformed JSON body |
| 401 | no session, invalid or expired access token, wrong credentials |
| 403 | not allowed: admin route, someone else's review or comment, someone else's private channel |
| 404 | not found, including invalid ids (`abc` as a book id or as a topic id) and unknown routes, with or without a session |
| 409 | duplicate (second review of the same book, e-mail already registered), in use (book with topics or reviews), or a concurrency conflict that survived the retries: nothing was saved, try again |
| 422 | validation or business rule |
| 429 | rate limit, with `Retry-After` |
| 500 | unexpected; the message names the operation (`"Error publishing the comment."`) and the error is logged |
| 503 | maintenance (deploy), with `Retry-After` |

The only response outside the envelope is `POST /api/broadcasting/auth`, which must answer `{ "auth": "key:signature" }` because that is what WebSocket clients expect.

## Endpoints

All under `/api`. "Public" means no session needed; everything else needs `Authorization: Bearer`.

### Session

| Method | Path | | Notes |
|---|---|---|---|
| POST | `/auth/register` | public, `throttle:register` | `{ name, email, password }` → **201** with a session (same body as the login). Creates the account at once, no e-mail confirmation. Never creates an admin. E-mail taken → 409. |
| POST | `/auth/login` | public, `throttle:login` | `{ email, password }` → `{ user, access_token, refresh_token, expires_in, refresh_expires_in }`. |
| POST | `/auth/token/refresh` | public, `throttle:refresh` | `{ refresh_token }` → a new session; the old refresh token is revoked. |
| POST | `/auth/logout` | public | Bearer (optional) + `{ refresh_token }` (optional): revokes both. |
| GET | `/auth/me` | session | `{ user: { id, name, avatar_url, email, is_admin, created_at } }`. |
| PUT | `/auth/password` | session, `throttle:password` | `{ current_password, password }` → ends every session and returns a new one. |
| POST | `/auth/avatar` | session, `throttle:writes` | Multipart, field `avatar`: JPEG, PNG or WebP, up to 5 MB and 4096 px per side → `{ user }` with the new `avatar_url`. Replaces (and deletes) the previous photo. |
| DELETE | `/auth/avatar` | session | Removes the photo → `{ user }` with `avatar_url: null` (200 even with no photo). |

### Books and reviews

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/books` | public | `?search=` (title, author or ISBN; `%` and `_` match literally), `?sort=title\|recent\|rating\|reviews` (`reviews`: most reviewed first, ties by the highest average). Each book has `reviews_count` and `rating_average` (string with two decimals, `"4.50"`, or `null`). |
| GET | `/books/popular` | public | `?period=7\|30\|90` (days, default 30), `?limit=` (1–50, default 10). `[{ book, score, activity: { reviews, topics, comments } }]`: one point per review, topic and comment about the book in the period. |
| GET | `/books/{id}` | public | Also `topics_count`. |
| POST | `/books` | admin, `throttle:writes` | `{ title, author, isbn?, description?, published_year?, cover_url? }`. The catalog is curated: only an admin adds books (403 for anyone else). ISBN-10 or 13, hyphens and spaces allowed, stored as digits only; repeated ISBN → 422. |
| PUT | `/books/{id}` | admin | Same body; replaces every field. |
| DELETE | `/books/{id}` | admin | With topics → 409 `has_topics`; with reviews → 409 `has_reviews`. |
| GET | `/books/{id}/reviews` | public | Newest first. |
| GET | `/books/{id}/reviews/mine` | session | The caller's review of the book, or 404. |
| POST | `/books/{id}/reviews` | session, `throttle:writes` | `{ rating: 1..5, body? }`. Only after marking the book as read (shelf `read`) → 422 `not_read` otherwise. One per user and book → 409 on the second. Leaving `read` later keeps the review (the reader may be rereading). |
| PUT | `/reviews/{id}` | session | Author only (403 for anyone else, admins included). |
| DELETE | `/reviews/{id}` | session | Author or admin. |

A review is `{ id, rating, body, user: { id, name, avatar_url }, book: { id, title, author, cover_url }, created_at, updated_at }`. Reviews are **not** conversations: they have no comments.

### Profiles

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/users/{id}` | public | `{ id, name, avatar_url, reviews_count, rating_average, topics_count, comments_count, created_at }`. No e-mail. |
| GET | `/users/{id}/avatar` | public | The photo itself (`avatar_url` points here, with `?v=` changing on every upload, so it is cached for a year). No photo → 404. Files live on the private `local` disk under `avatars/{user_id}/`. The photo is public like the profile: every person in a response (review `user`, topic and comment `author`, notification `actor`) carries the current `avatar_url` (`null` without a photo). The graph stores only the author's id and name, so the readers fill the photo from Postgres in one query (`User::avatarUrlsFor`); a new photo shows everywhere at once (`AvatarTest`). |
| GET | `/users/{id}/reviews` | public | Every review the user made, newest first, with the book. |
| GET | `/users/{id}/shelf` | public | The user's shelf, paginated, last changed first: `?status=reading\|want_to_read\|read` for one shelf (unknown or missing = all). Items are `{ status, book: { id, title, author, cover_url }, updated_at }`. |

### Shelf and notes

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/books/{id}/shelf` | session | Where the book is on my shelf, or 404 when it is not there. |
| PUT | `/books/{id}/shelf` | session | `{ status }`: `reading`, `want_to_read` or `read`. A book is on one shelf at a time (unique per reader and book): putting it on another takes it off the first. |
| DELETE | `/books/{id}/shelf` | session | Takes the book off the shelf (any shelf). Idempotent; the review and the notes stay. |
| GET | `/books/{id}/note` | session | My notes on the book `{ book_id, body, updated_at }`, or 404 when there are none. |
| PUT | `/books/{id}/note` | session, `throttle:writes` | `{ body }`: the whole text (trimmed, up to 20000 characters) replaces the previous one; empty or `null` deletes the notes. |

Logging a book in the diary (`POST /reading-logs`) puts it on `reading`, in the same transaction, when it is off the shelf or on `want_to_read`; a book already on `read` stays there (the entry may be the last day, logged after finishing; to reread, the reader puts it back on `reading`). Notes are a private notepad per reader and book, not a topic: nobody else reads them. A book deleted by the moderation takes its shelf entries and notes with it.

### Reading diary

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/reading-logs` | session | My diary in a range of days: `?from=YYYY-MM-DD&to=YYYY-MM-DD` (inclusive, up to 93 days; default the current month). `{ from, to, totals: { pages, minutes, days }, items }`, items in day order, not paginated. Bad or too long range → 422. |
| POST | `/reading-logs` | session, `throttle:writes` | `{ book_id, read_on, pages?, minutes? }`: at least one amount (pages 1–2000, minutes 1–1440, for paper and audiobook readers). `read_on` is the reader's local day, from 2000-01-01 up to tomorrow in UTC (covers every time zone). Several entries per book and day are allowed; the app sums them. Unknown book → 404. |
| DELETE | `/reading-logs/{id}` | session | Only the owner (the diary is personal, not moderated): anyone else → 403. |

An entry is `{ id, read_on, pages, minutes, book: { id, title, author, cover_url }, created_at }`. The diary is private: there is no public read. A book deleted by the moderation takes its entries with it.

### Reading goals

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/reading-goal` | session | `{ current, history }`: `current` is the goal in force (or `null`); `history` every version, oldest first. |
| PUT | `/reading-goal` | session, `throttle:writes` | `{ period, unit, target, starts_on }`: `period` is `day`, `week` or `month`; `unit` is `pages` or `minutes`; `target` a whole number from 1 up to the diary's daily cap times the days of the period (2000 pages or 1440 minutes a day; 7 days a week, 31 a month); `starts_on` is the reader's local today (yesterday to tomorrow in UTC). The goal holds from that day on, forever: the version in force ends on `starts_on` and the new one starts there (a version that started on the same day is replaced; saving the goal already in force changes nothing). |
| DELETE | `/reading-goal?ends_on=` | session | The goal in force ends on `ends_on` (the reader's local today); none → 404. Past versions stay. |

One goal per reader, kept as versions: `{ period, unit, target, starts_on, ends_on }`, valid from `starts_on` (inclusive) to `ends_on` (exclusive, `null` = in force). Nothing is created ahead of time: every past day, week or month is checked against the version in force in it (a week or month by the version in force on its last day), so a goal changed in November still judges April to October with the old one. Progress is not stored: the app sums the diary (`GET /reading-logs`). Private like the diary.

### Conversations

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/topics` | public | Every topic (all are public). `?sort=activity\|recent\|popular` (`popular`: most different people commenting in the last 7 days, removed comments don't count; ties by latest activity). |
| GET | `/topics/popular` | public | `?period=`, `?limit=` as above. `[{ topic, score }]`: comments (not removed) made in the topic in the period, at any depth. |
| GET | `/books/{id}/topics` | public | Topics about one book. |
| POST | `/topics` | session, `throttle:writes` | `{ title, body, book_id? }`. Unknown book → 422. |
| GET | `/topics/{id}` | public | Opens the **root**: `{ topic, node: null, ancestors: [], replies, channel }`. |
| GET | `/topics/{id}/comments/{comment_id}` | public | Opens a **comment** as the current node: `{ topic, node, ancestors, replies, channel }`. |
| GET | `/topics/{id}/replies` | public | Direct replies of one node, paginated, oldest first: `?parent_id=` (absent = the root). The "load more" of the tree. |
| POST | `/topics/{id}/comments` | session, `throttle:writes` | `{ body, parent_id? }`. Without `parent_id` (or with the topic id) it answers the root; with a comment id of the same topic, it answers that comment, at any depth. Parent from another topic → 422; removed parent → 422. |
| DELETE | `/topics/{id}/comments/{comment_id}` | session | Author or admin. The node stays (its replies keep hanging from it) without text and author. |

Tree views take `?depth=` (levels of replies, 1–5, default 2) and `?limit=` (replies per node, 1–50, default 10). A topic is `{ id, title, body, book: { id, title } | null, author: { id, name, avatar_url }, replies_count, comments_count, created_at, last_activity_at }`. A comment is `{ id, topic_id, parent_id, path, depth, body, author, is_deleted, replies_count, created_at, replies }`, where `path` is the ids from the root to the parent, `replies_count` the direct replies, and `replies` is a list when loaded or `null` when below the requested depth.

### Notifications

| Method | Path | | Notes |
|---|---|---|---|
| GET | `/notifications` | session | Newest first; `?unread=1` only unread. |
| GET | `/notifications/unread-count` | session | `{ unread }`. |
| POST | `/notifications/{id}/read` | session | Idempotent; someone else's → 404. |
| POST | `/notifications/read-all` | session | `{ updated }`. |

A notification is `{ id, type, actor: { id, name, avatar_url }, topic: { id, title }, comment_id, parent_id, excerpt, read_at, created_at }`. To open it, the app shows `/topics/{topic.id}/comments/{parent_id}` (or the root when `parent_id` is the topic id): the new comment is among its replies.

Who is notified when a comment is posted:

| Type | Who |
|---|---|
| `topic_reply` | the topic author, when the comment answers the root |
| `comment_reply` | the author of the comment that was answered |
| `sibling_comment` | the authors of the other comments with the same parent ("the same level") |

One notification per person per comment (a direct reply wins over "same level"), never to the author of the new comment, and removed comments do not count as participation.

### Realtime

| Channel | Type | Events | Use |
|---|---|---|---|
| `nodes.{node_id}` | public | `comment.created`, `comment.deleted` | The screen of a node (the root or a comment). Every tree view returns the channel to subscribe in `channel`. |
| `topics.{topic_id}` | public | `comment.created`, `comment.deleted` | The whole topic. `comment.path` tells where in the tree the comment landed. |
| `private-users.{user_id}` | private | `notification.created` | The user's notifications. Signed by `POST /api/broadcasting/auth` (`socket_id`, `channel_name`) with the Bearer token; someone else's channel → 403. |

Payloads are the same resources as the REST responses: `{ "comment": {...} }` and `{ "notification": {...} }`.

### Health

`GET /up` answers 200 only if Laravel, Postgres, Neo4j **and** Redis answer (without Redis there is no queue and no rate limit: every limited write would answer 500).

## Rules and the guarantees behind them

"Static" checks read the code (heuristic: they catch the common slip, they do not prove behavior). "Dynamic" checks run the behavior.

| Rule | How it is guaranteed | Proof (and its reach) |
|---|---|---|
| A book sits on one shelf per reader, even with simultaneous shelf changes and diary entries | unique index `(user_id, book_id)` + `ON CONFLICT` (upsert; `insertOrIgnore` then a conditional update from the diary) | `ConversationConcurrencyTest` › *keeps a book on one shelf only…* (8 processes, 1 row) |
| Only a reader who marked the book as read reviews it | the shelf row is read `FOR SHARE` in the review transaction | `ReviewTest` › *only lets a reader who marked the book as read review it…* |
| One review per user and book, even with simultaneous requests | unique index `(user_id, book_id)`, 23505 → 409 | `ConversationConcurrencyTest` › *keeps one review per user and book…* (8 processes, 1 review) |
| Reply counters (`replies_count`, `comments_count`) are exact under concurrency, and parallel replies never deadlock | `SET n.x = n.x + 1` (Cypher locks before reading) + one writer per topic through a Postgres advisory lock taken before the graph write | `ConversationConcurrencyTest` › *keeps the reply counters exact and never deadlocks…* (12 processes, no retries). Failed in 5/5 runs without the advisory lock (`DeadlockDetected`) |
| A topic never points to a deleted book | topic creation holds `FOR KEY SHARE` on the book until the graph commits; deletion takes `FOR UPDATE` before counting topics | `ConversationConcurrencyTest` › *never leaves a topic pointing to a deleted book…* (4 rounds, no retries). Failed in 3/3 runs without the lock |
| Counters, paths, depths and copies in the tree match the real structure | single writer (`CreateCommentAction`) in the same graph transaction | **dynamic**: `graphTreeViolations()` after every Feature and Concurrency test; `CommentTest` › *tree invariants* proves it detects. **static**: `ArchitectureTest` (Cypher writes only in Actions inside `Graph::transaction`) |
| Realtime events and notification jobs never announce a rolled-back write | dispatched after the transaction returns, through the queue | **static**: `ArchitectureTest`; behavior: `CommentTest` › *broadcasts…*, *queues the notification fan-out…* |
| A failure to queue side effects never makes the client duplicate a comment | logged, and the answer is still 201 | `CommentTest` › *still answers 201 when the side effects cannot be queued…* (Redis down) |
| Side effects really go to the Redis queue the `queue` container consumes | `QUEUE_CONNECTION=redis` | `CommentTest` › *puts the notification fan-out and the realtime broadcast on the Redis queue…* |
| `/up` sees Redis down | `Redis::connection()->ping()` in the health check | `AuthTest` › *checks Redis (queue, cache and rate limit) in the health endpoint* |
| Notifications are not duplicated when the job runs again | unique `(user_id, comment_id)` + `ON CONFLICT DO NOTHING RETURNING`; only new rows are broadcast | `NotificationTest` › *is idempotent…* |
| Who gets notified (reply to topic, reply to comment, same level; never yourself; once per person) | `NotifyCommentParticipantsAction` | `NotificationTest` › *who is notified of a new comment* |
| Reviews have no comments | there is no route for it | `ReviewTest` › *has no comments…* |
| Removing a comment keeps its replies | logical removal (`deleted_at`), node and edges kept | `CommentTest` › *removes the text and the author but keeps the node…* |
| Graph retries are decided by error classification and configurable | our `Graph::transaction`, not the client's fixed retry | `GraphTransactionRetryTest` |
| Tests never touch the development graph | `TestCase` switches to `NEO4J_TESTING_URI` and refuses an equal URI | run with both URIs equal: the suite stops before any test |
| Only an admin adds, edits or deletes books | `admin` middleware on the three catalog routes | `BookTest` › *forbids a regular reader from adding books…*; on update and delete, *is forbidden to regular users…* |
| The installation always has an admin, and nobody becomes admin through the API | `AdminUserSeeder` fails without `SEED_ADMIN_*`; `is_admin` out of `$fillable`; only `CreateAdminUserAction` writes it; an existing regular account is never promoted | **dynamic**: `AdminAccountTest` (missing env, invalid data, idempotency, no promotion of a pre-registered e-mail, `is_admin` ignored in sign-up, password change, avatar and mass assignment). **static**: `ArchitectureTest` › *writes users.is_admin only in CreateAdminUserAction* |
| The whole product works end to end | — | `Scenarios/BookClubTest` (sign-up to popularity, through the endpoints) |
| One Octane worker serves many users and nothing of one request reaches the next | see [Octane](#octane-one-worker-many-users) | `Octane/WorkerIsolationTest` (requests from different users through the same worker) + `Unit/OctaneConfigTest` + `ArchitectureTest` (statics, session state) |

## Octane: one worker, many users

The API runs on **Laravel Octane with RoadRunner**: each worker boots Laravel once and serves request after request, each in a clone of the application (a sandbox) thrown away at the end. What survives between requests is static state, objects resolved at boot and connections (Postgres, the Bolt pool of Neo4j, Redis). That is where data of one user could reach the next one, so each path has a rule:

| What could leak | Rule | Proof (and its reach) |
|---|---|---|
| The authenticated user (guard) | Octane forgets the guards after every request; `auth` looks the token up again on every request; no public route reads `$request->user()` today | **dynamic**: `WorkerIsolationTest` › *answers each request as its own user…*, *does not keep the user of the previous request in the guard…* (a probe public route). Regression tests: the guarantee is Octane's own (they pass even without its per-request listeners) |
| Private data (notes, own channel) | read per request by the token's user | **dynamic**: `WorkerIsolationTest` › *never shows the note of the previous reader…*, *signs only the own private channel…* |
| `request_id` / `user_id` in the logs | `FlushRequestContext` clears the `Context` at the **start** of every request. Octane only clears it at `terminate`, which does not run when the worker fails after answering; a log line during the worker boot makes every sandbox share the same `Context` | **dynamic**: `WorkerIsolationTest` › *does not carry the context over when the worker fails…*. Without the listener, the next anonymous request logged the previous user's `user_id` |
| An open Postgres transaction (locks, uncommitted rows) on the reused connection | every transaction goes through `DB::transaction`; as a safety net, `RollBackLeakedTransactions` (start and end of every request) drops a connection still in a transaction (Laravel counter **or** server state, so a raw `BEGIN` too), logs `octane.leaked_transaction` and the next query reconnects clean | **dynamic**: `WorkerIsolationTest` › *rolls back a transaction left open…*, *also catches a transaction opened with a raw BEGIN…* (both failed without the listener: the next request saw the row and the held advisory lock), *keeps the same connection…* |
| Session state on the reused connection | no session-level advisory lock, `SET` without `LOCAL` or `set_config(…, false)` in `app/` | **static** (heuristic): `ArchitectureTest` › *leaves no session state on the shared Postgres connection* |
| Static properties | none in `app/` except `LoginAction::$dummy_hash` (a throwaway hash, the same for everyone) | **static** (heuristic): `ArchitectureTest` › *keeps no request state in static properties* |
| Shared services | `config/octane.php` › `warm` has only Octane's defaults (no application class); a new singleton holding request or user data must be `scoped` | `OctaneConfigTest` › *shares no application class between requests* |
| A request killed by the time limit | RoadRunner kills the **worker** after `OCTANE_MAX_EXECUTION_TIME` (60 s): its Postgres connection drops and the server rolls back | RoadRunner behavior (`exec_ttl`), not tested here |
| Source code of `public/` | nginx sends every `.php` to Octane; RoadRunner's static middleware (on by default in Octane) serves only `.ico`/`.txt` (`.rr.yaml`). Without the allow list, `GET /index.php` returned the source of `public/index.php` | `OctaneConfigTest` › *never serves a PHP file of public/…*; checked against the running server |
| RoadRunner RPC (resets workers) | bound to `127.0.0.1` (`--rpc-host`; by default it follows the HTTP host, `0.0.0.0`) | `OctaneConfigTest` › *keeps the RoadRunner RPC on the loopback*; checked from the `queue` container (port closed) |
| Uploaded temp files | `FlushUploadedFiles` at the end of every request | checked in the container after avatar uploads |

`WorkerIsolationTest` runs Octane's own `Worker` loop in the test process (Octane's fake client instead of the RoadRunner socket). Against the real server, with ~20 workers, 4,500 parallel requests alternating two users and anonymous calls on `GET /api/auth/me` got their own user every time (anonymous: 401), with unique `X-Request-Id`s, and 2,400 alternating avatar streams and JSON answers were byte-exact. Those black-box runs are not part of the suite.

Workers are replaced after 500 requests (`--max-requests`) and on every deploy. In development, code is kept in memory too: run `make reload` after editing.

## Authentication

- **Opaque tokens**, not JWT: 32 random bytes; only the sha256 is stored. Access token: 15 minutes, `Authorization: Bearer`. Refresh token: 30 days, only in the body of refresh/logout.
- **Rotation with reuse detection**: each refresh revokes the token used and issues a new one in the same family. Presenting an already rotated token revokes the whole family, including its access tokens (logged as `auth.refresh_token_reused`). Rotation and the new access token are in one transaction, so an infrastructure failure never looks like theft on the retry.
- **Trade-off, deliberate**: refreshes with the same token within 10 seconds get the same new pair instead of triggering reuse detection, because several screens of an app refresh at the same time. A stolen token replayed inside that window is not detected.
- **Constant-cost login**: exactly one bcrypt check on every path (a throwaway hash when the e-mail does not exist), and the same message for unknown e-mail and wrong password.
- **Registration reveals existing e-mails** (409), the cost of creating accounts without a confirmation e-mail. Contained by the rate limit; the path out is e-mail confirmation with a neutral answer.
- **Rate limits** (`AppServiceProvider`): login 5/min per e-mail+IP and 20/min per IP; registration 3/min and 10/h per IP; refresh 10/min per token and 300/min per IP; password change 5/min per session and 20/min per IP; content writes (books, reviews, topics, comments) 30/min per session and 120/min per IP. The client IP comes from `X-Forwarded-For` only when the request arrives from a private network (`TRUSTED_PROXIES`).
- Changing the password ends every session (`SetUserPasswordAction`). The server operator can reset any password with `php artisan user:reset-password {email}` (typed twice, never as an argument).

### Permissions (a decision, not an omission)

Two roles: user and admin (`users.is_admin`). Reading is public. Any user creates reviews, topics and comments; only the author edits or removes their own review and removes their own comment. The catalog is **curated by the admin**: only an admin adds, edits and deletes books. The admin also **moderates**: removes anyone's review or comment, and edits nobody's content. For a curated catalog this is enough: the destructive operations (deleting a book) are admin-only and refuse when the book has conversation or reviews, and content removal keeps the tree intact. When moderation needs more (reports, bans, moderators per book), the next step is a `role` column and per-action policies.

**The admin account is created at installation and nowhere else.** `make install`/`install-production` refuse to start without `SEED_ADMIN_NAME`, `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD` (8+ characters), and the seeder (`AdminUserSeeder` → `CreateAdminUserAction`) creates the account; running it again changes nothing. No endpoint writes `is_admin`: the column is out of the `User` model's `$fillable`, so a `create()`/`update()` with request data cannot set it, and registration never creates an admin. An e-mail already registered by a regular user is **refused, never promoted**: registration is public, so promoting it would hand the admin role to whoever signed up with that e-mail first, with their own password. More admins: another install-time seed with a different e-mail (there is no promotion endpoint by design).

## Local setup

Requirements: Docker with Compose v2, `make`. (`jq` for the examples below.)

```bash
cp .env.example .env      # set SEED_ADMIN_PASSWORD (required: the install creates the admin account)
make install              # build, composer install, up (with Redis), key, migrations (Postgres + Neo4j), seed
make db-seed-demo         # optional: 4 readers (password secret123), books, reviews and a conversation
make db-seed-catalog      # optional: ~100 test books (only the missing ones; also runs at the end of db-seed-demo)
```

API and WebSocket on `http://localhost:8010` (`ws://localhost:8010/app/readit-local-key`), Neo4j Browser on `http://localhost:7484`, Postgres on `localhost:5450`, Redis on `localhost:6390`.

| Command | |
|---|---|
| `make up` / `make down` / `make restart` | containers |
| `make migrate` | Postgres migrations + `graph:migrate` (Neo4j constraints and indexes, `database/graph/*.cypher`) |
| `make migrate-fresh` | recreate both databases (refuses in production) |
| `make test` / `make test TEST="--filter=topics"` | Pest (Unit, Feature, Concurrency, Octane) against `readit_testing` and the `neo4j-testing` server |
| `make reload` | reload the Octane workers and restart the queue (the code stays in memory: run after editing) |
| `make ci` | everything CI runs |
| `make logs` / `make logs-docker` | Laravel log / container logs (php, nginx, queue, Reverb, scheduler) |
| `make shell` / `make tinker` | shell / REPL in the PHP (Octane) container |

Tests use the Postgres database `${DB_DATABASE}_testing` (created by the Postgres init script) and a **separate Neo4j server** (`neo4j-testing`, in memory): the community edition has a single user database, and the tests wipe the graph before each test. `make recreate-testing-database` resets both.

## Deploy

Production uses `docker-compose.production.yml`: no published ports; nginx joins the reverse proxy's network (`PROXY_NETWORK`), and the proxy must pass WebSocket upgrades on `/app` (in Nginx Proxy Manager: "Websockets Support"). Set `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=info`, `LOG_STACK=stderr`, `LOG_STDERR_FORMATTER=Monolog\Formatter\JsonFormatter`, new `REVERB_APP_KEY`/`REVERB_APP_SECRET`, `REVERB_ALLOWED_ORIGINS` with the app's origins, and strong `DB_PASSWORD`/`NEO4J_PASSWORD`.

- **First install**: `make install-production` (no dev dependencies, generates `APP_KEY` only if missing, migrates both databases, creates the admin account from `SEED_ADMIN_*` (required; the install stops without it), caches config and routes).
- **Update**: `make deploy` — refuses with uncommitted changes → maintenance (503 with `Retry-After`) → `git pull --ff-only` → build → `composer install --no-dev` (in a one-off container: the API container runs Octane and needs `vendor/` to start) → `migrate` + `graph:migrate` (a failure stops here, still in maintenance) → caches → restart of the API (Octane), scheduler, queue and Reverb (all long-running processes: they keep the old code and config in memory until restarted) → up → tag `deploy-YYYYMMDD-HHMMSS`, pushed to `DEPLOY_REMOTE`.
- **Rollback**: `git tag -l 'deploy-*'`; `make deploy REF=<previous tag>`; back to following the branch: `make deploy`. If a migration since that tag removed or renamed something the older code reads, run `php artisan migrate:rollback --step=N` (its `down()`) first. Code only: there are no backups yet (see the decisions below).
- **Migration policy**: a migration may change anything (create, alter, rename, drop), carrying the data along in the same migration, with a working `down()`. The deploy runs them with the API in maintenance, so no old code runs on the new schema. Until the first production install, the migrations are rewritten so the current schema is the initial structure (that is the state now); after it, a migration that ran is never edited, a new one is added. Neo4j: idempotent `.cypher` files (`IF NOT EXISTS`/`IF EXISTS`).

## Operations

- **Logs**: `request_id` and `user_id` in every line; JSON on stderr in production (`make logs-docker`), container logs rotated (5 × 10 MB). With `LOG_SLACK_WEBHOOK_URL` set, every log from `LOG_SLACK_LEVEL` (default `error`: the 500s) becomes a chat message (Slack, Mattermost, Discord with `/slack`). Concurrency conflicts are `warning` (`database.concurrency_failure`, with the exception class and the SQLSTATE or Neo4j code); a side effect that could not be queued is `error` (`conversation.comment_side_effects_failed`).
- **Health**: `/up` checks Postgres, Neo4j and Redis; every container has a healthcheck. Point an external uptime monitor at `/up`.
- **Queue**: Redis (`QUEUE_CONNECTION=redis`, database 0), consumed by the `queue` container (`queue:work --tries=3`), which sends notifications and realtime events. Failed jobs go to Postgres, `failed_jobs` (`php artisan queue:retry all`). Cache, rate limit and the refresh lock: Redis database 1 (`CACHE_STORE=redis`). `REDIS_PASSWORD` is required (the container starts with `--requirepass`).
- **Scheduler**: the `scheduler` container; `auth:prune-tokens` daily at 03:30 deletes expired tokens.

## Try it

With the stack up (`make install`), using only the API:

```bash
API=http://localhost:8010/api

# 1. Create an account: the answer is already a session.
TOKEN=$(curl -s -X POST $API/auth/register -H 'Content-Type: application/json' \
  -d '{"name":"Rui","email":"rui@example.com","password":"secret123"}' | jq -r '.data.access_token')

# 2. The catalog is curated: a reader cannot add books (403); the admin from the install (SEED_ADMIN_*) does.
curl -s -o /dev/null -w '%{http_code}\n' -X POST $API/books -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"title":"O Cortiço","author":"Aluísio Azevedo"}'
ADMIN=$(curl -s -X POST $API/auth/login -H 'Content-Type: application/json' \
  -d "{\"email\":\"$SEED_ADMIN_EMAIL\",\"password\":\"$SEED_ADMIN_PASSWORD\"}" | jq -r '.data.access_token')
BOOK=$(curl -s -X POST $API/books -H "Authorization: Bearer $ADMIN" -H 'Content-Type: application/json' \
  -d '{"title":"O Cortiço","author":"Aluísio Azevedo","published_year":1890}' | jq '.data.id')

# 3. The reader marks it as read and reviews it.
curl -s -X PUT $API/books/$BOOK/shelf -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"status":"read"}' | jq -c '.data.status'
curl -s -X POST $API/books/$BOOK/reviews -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"rating":5,"body":"Naturalismo puro."}' | jq -c '{message: .message["en-us"], rating: .data.rating}'

# 4. Open a topic about it, comment, and answer the comment (a node one level deeper).
TOPIC=$(curl -s -X POST $API/topics -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d "{\"title\":\"João Romão é o vilão?\",\"body\":\"Discutam.\",\"book_id\":$BOOK}" | jq -r '.data.id')
C1=$(curl -s -X POST $API/topics/$TOPIC/comments -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"body":"Sem dúvida."}' | jq -r '.data.id')
curl -s -X POST $API/topics/$TOPIC/comments -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d "{\"parent_id\":\"$C1\",\"body\":\"Mas o cortiço é o protagonista.\"}" | jq -c '.data | {depth, path}'

# 5. Open the first comment as the current node: its replies and the realtime channel to subscribe.
curl -s "$API/topics/$TOPIC/comments/$C1?depth=2" | jq -c '.data | {channel, node: .node.body, replies: [.replies[].body]}'

# 6. Popular books and topics of the week, and the reviews on the profile.
curl -s "$API/books/popular?period=7&limit=3" | jq -c '[.data[] | {title: .book.title, score, activity}]'
curl -s "$API/topics/popular?period=7" | jq -c '[.data[] | {title: .topic.title, score}]'
ME=$(curl -s $API/auth/me -H "Authorization: Bearer $TOKEN" | jq '.data.user.id')
curl -s $API/users/$ME/reviews | jq -c '[.data.items[] | {book: .book.title, rating}]'
```

Step 4 prints `{"channel":"nodes.<id>","node":"Sem dúvida.","replies":["Mas o cortiço é o protagonista."]}`. To watch it live, connect a Pusher client to `ws://localhost:8010/app/readit-local-key`, subscribe to that channel and post another reply.

## Known limitations

Deliberate decisions, listed so they are not mistaken for oversights:

- **No e-mail confirmation and no "forgot password".** Accounts are created at once (a product decision for now); there is no transactional e-mail. Consequences: registration reveals existing e-mails (409, rate limited) and a lost password is reset by the server operator. Next step: confirmation e-mail with a neutral answer, then password reset by e-mail.
- **No user deletion and no name change.** Comments and notifications keep a copy of the author's name, which would go stale with a rename; account deletion under LGPD would need to anonymize those copies and decide what happens to the user's comments. Both are product decisions still to be made.
- **Topics are not edited or deleted, comments are not edited.** Removal of a comment is logical and keeps the tree. Editing needs a history decision (show "edited"? keep versions?).
- **Comments on the same topic are written one at a time** (advisory lock per topic, see [`docs/consistency.md`](docs/consistency.md)). A write takes milliseconds, so this only matters for a single topic with hundreds of comments per second; different topics run in parallel.
- **Popular books add up two databases in PHP.** The cost grows with the number of books with activity in the period, not with the catalog. When it weighs, the next step is a per-book, per-day activity counter.
- **"Same level" notifications fan out to every author at that level.** A root with thousands of commenters notifies thousands per new top-level comment (in the queue, idempotent, rate limited by `throttle:writes`). Muting a topic or digest notifications are the next product steps.
- **Realtime is best effort.** Events go through the queue; a client that was disconnected must reload the node (`GET`) when it reconnects. There is no replay of missed events.
- **Redis is not backed up either** (AOF on the volume only). Losing it loses the jobs still queued (notifications and realtime events not yet sent) and resets rate limits; no data of record lives there.
- **No backups yet.** Deferred on purpose: the deploy does not dump either database and there is no restore; rollback covers code only. Next step: a dump of both databases inside the deploy's maintenance window (the Neo4j community edition only dumps a stopped database), a copy off the host and a restore that is actually tested.
- **Neo4j community edition**: a single database (tests need a second server), offline dumps only, no clustering. Enterprise or a managed Neo4j removes all three.
- **Two roles only**, see [Permissions](#permissions-a-decision-not-an-omission). No reports, bans or per-book moderators.
- **Production runs from a bind mount, not a versioned image.** Rollback is by deploy tag. Building a tagged image in CI and deploying by tag is the next step.
- **Octane workers keep the code in memory, in development too.** There is no file watcher (`--watch` needs Node, which the image does not have): after editing, `make reload`. Production is unaffected (the deploy restarts the workers).
- **Alerts by webhook, not an error tracker.** 500s reach a chat channel with the request id; grouping and release tracking (Sentry) are not wired in.

## Contributing

`main` is protected: changes arrive through a branch and a pull request that passes CI. One concern per PR, small commits whose message says **why** (`fix(comments): reject a reply to a removed comment`), and the PR template asks what changed, why, how it was tested, and whether the JSON contract changed. A rule about locks, counters or writes that race comes with a test in `tests/Concurrency` that was seen failing without it. Conventions for people and agents: [`AGENTS.md`](AGENTS.md) and [`.claude/rules/`](.claude/rules/README.md).

## License

Released under the [MIT License](LICENSE.md).
