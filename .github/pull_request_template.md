## What changes

<!-- One concern per PR: a fix, a feature or an infra change. -->

## Why

<!-- The problem or the decision behind it. Link the issue, if there is one. -->

## How it was tested

- [ ] `make ci` passes (lint, Larastan, audit, Pest)
- [ ] New rule or endpoint has a test that **fails without the change**
- [ ] Locks, counters or writes that race (Postgres or Neo4j): test in `tests/Concurrency`, inside `withoutTransactionRetries()`, seen failing without the protection

## Contract and operations

- [ ] JSON contract consumed by the app unchanged (or aligned with the app)
- [ ] New messages in the three `lang/*/messages.php`
- [ ] Migration carries the data along when it changes shape and has a working `down()` (Neo4j: idempotent `database/graph/*.cypher`); no migration already run in production edited
- [ ] Graph writes only in Actions, inside `Graph::transaction`; realtime events and jobs dispatched after the commit
- [ ] README / `AGENTS.md` / `docs/consistency.md` updated if behavior or a convention changed
