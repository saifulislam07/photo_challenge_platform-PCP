# Scaling notes

What we know will need doing before it needs doing, and roughly when. Nothing
here is implemented — that is the point. Each section says what the trigger is,
so the decision is made against a number rather than a feeling.

---

## 1. Partitioning `points_log`

### Why it grows fastest

`points_log` gains a row for **every scoring event**: an upload, a missed day, a
streak bonus, a selection bonus, an admin adjustment. At one upload plus one
possible miss per member per day, the floor is roughly:

| Members | Rows/day | Rows/year |
| --- | --- | --- |
| 1,000 | ~1,000 | ~365,000 |
| 10,000 | ~10,000 | ~3.65M |
| 100,000 | ~100,000 | ~36.5M |

It is append-only by convention (see `PointCalculationService::record()`), which
is exactly the shape that partitions well: nothing updates old rows, so no
partition ever needs rewriting.

### The trigger

**Partition when the table passes ~20 million rows, or when the leaderboard's
aggregate query exceeds ~200 ms against production data.** Below that, the
existing composite indexes do the work and partitioning is complexity nobody is
being paid back for.

Watch it with the slow query log (`DB_SLOW_QUERY_MS`, see `config/database.php`)
rather than by guessing.

### The strategy: monthly `RANGE` on `created_at`

Monthly, because the access pattern is already monthly:

- `LeaderboardService::monthly()` reads exactly one month — one partition.
- `LeaderboardService::allTime()` and `yearly()` read many, but they are cached
  and invalidated by version bump, so they are not on the hot path.
- `ChallengeController::points()` reads one member's recent history, which is
  the newest one or two partitions.

```sql
ALTER TABLE points_log
    PARTITION BY RANGE (TO_DAYS(created_at)) (
        PARTITION p2026_09 VALUES LESS THAN (TO_DAYS('2026-10-01')),
        PARTITION p2026_10 VALUES LESS THAN (TO_DAYS('2026-11-01')),
        -- ...
        PARTITION pmax VALUES LESS THAN MAXVALUE
    );
```

### Two things that have to change first

MySQL requires **every unique key to contain the partition column**. `points_log`
has a plain auto-increment primary key today, so before partitioning:

1. The primary key becomes `(id, created_at)`. `id` stays auto-increment and
   stays first, so nothing that looks up by id changes.
2. `created_at` becomes `NOT NULL`. It is always set in practice, but the
   partition function cannot accept a null.

Both are `ALTER TABLE`s on a large table and want an online-DDL tool
(`pt-online-schema-change` or `gh-ost`) rather than a maintenance window.

### Maintenance

A monthly command adds next month's partition ahead of time. **Never drop old
partitions** — the ledger is the platform's record of how everybody earned what
they have, and a member questioning their total two years on deserves an answer.
If storage genuinely becomes the constraint, move partitions older than two
years to cheaper storage rather than deleting them.

---

## 2. Read/write splitting

`config/database.php` already carries the `read`/`write` array shape with both
halves pointing at the same host, so adding a replica is a config change rather
than a code change.

**The trigger:** when read traffic is what saturates the primary — the
leaderboard, the feed, the gallery and the archive are all read-only and all
cached, so this comes later than it might.

**The rule when it happens:** anything a member must see immediately after doing
it reads from the *write* connection. An upload followed by a redirect to "your
photo is in" cannot go to a replica that is 200 ms behind, or the member is told
their upload did not happen. Laravel's `sticky` option covers this for the rest
of a request; the cases that outlive a request need to be found by hand.

---

## 3. Media storage

Already abstracted through MediaLibrary onto a configurable disk. Moving to
S3-compatible object storage (DigitalOcean Spaces, Cloudflare R2) is a
`filesystems.php` change plus a one-time migration of existing files.

**The trigger:** the first time the app runs on more than one server. Local disk
stops being shared at that moment, and an upload handled by server A becomes a
404 from server B.

---

## 4. The search index

Scout runs on the `collection` driver locally and in the test suite — it filters
in PHP, needs no server, and is exact rather than fuzzy.

**The trigger for Meilisearch:** more than a few thousand searchable rows, or
the first complaint that search does not tolerate a typo. The `collection`
driver loads every searchable row into memory to filter it, which is fine at
hundreds and untenable at hundreds of thousands.

Meilisearch over Typesense for this platform: typo tolerance is on by default
and it needs no schema definition, which matters because the indexed fields here
are free text written by members (`name`, `bio`) and by admins (`title`,
`theme`). Typesense's typed schema is the better tool when the data is
structured and faceted, which this is not.

---

## 5. What is deliberately not on this list

- **Caching the daily feed page.** It changes every time anybody uploads, and a
  cache with a 60-second life on a page whose whole point is freshness buys
  little and costs the thing readers came for.
- **Denormalising points totals onto `users`.** The ledger is the source of
  truth and a stored total is a second copy that can disagree with it. The
  leaderboard cache already solves the read cost, and it can be thrown away
  safely because it is derived. A column cannot.
- **Sharding.** Nothing here is close, and a platform that needs it will have
  learned things by then that would make a plan written now wrong.
