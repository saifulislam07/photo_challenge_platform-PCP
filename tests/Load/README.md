# Load tests

[k6](https://k6.io) scripts for the three moments this platform actually gets
busy. k6 over Artillery because the scenarios below are shaped by *time* —
everybody arriving in the same ten minutes — and k6's ramping arrival-rate
executor models that directly rather than through a stage list that approximates
it.

## Status: written, not run

**These have never been executed.** There is no staging environment yet and
running them against the development machine would measure a Windows PHP dev
server, which tells you nothing about production. The thresholds below are
targets to test against, not results.

Say so plainly rather than quoting numbers nobody measured.

## Running them

```bash
# Against staging, never production.
k6 run -e BASE_URL=https://staging.example.com tests/Load/daily-upload.js
k6 run -e BASE_URL=https://staging.example.com tests/Load/leaderboard.js
k6 run -e BASE_URL=https://staging.example.com tests/Load/submission-deadline.js
```

Seed staging first — an empty database makes every query fast and every result
meaningless:

```bash
php artisan db:seed --class=LoadTestSeeder   # not written yet
```

## The three scenarios, and why each

### 1. `daily-upload.js` — the evening rush

The upload window closes at midnight and the reminder goes at 20:00, so a large
share of the day's uploads arrive in one band. Each one is a multi-megabyte POST
that queues image conversion behind it.

**What it is really testing:** whether the `media` queue drains faster than it
fills. If it does not, the backlog grows all evening and members see "Processing"
where their photograph should be.

**Watch:** Horizon's `media` queue depth, not just the response time. A fast
response with an unbounded queue behind it is the failure this scenario exists
to find.

### 2. `leaderboard.js` — concurrent reads

The most-read authenticated page, and the one with the most expensive query
behind it. It is cached, so this is really a test of the *cache*, and of what
happens at the moment it is invalidated — which is every time anybody uploads.

**Watch:** the ratio of slow responses to fast ones. A uniform 40 ms means the
cache is working; a bimodal split means every invalidation is stampeding.

### 3. `submission-deadline.js` — the last hour

The worst-shaped traffic on the platform: everybody who has been sitting on a
draft submits it in the final hour, and each submission is a file upload plus a
draft-limit check.

**Watch:** database connection pool exhaustion. This scenario writes far more
than the other two.

## Thresholds

Set as **targets**, so a run fails rather than producing a chart nobody reads:

| Scenario | p95 | Error rate |
| --- | --- | --- |
| Daily upload | < 3 s | < 1% |
| Leaderboard | < 500 ms | < 0.5% |
| Submission deadline | < 3 s | < 1% |

Uploads get three seconds because they carry a file over a mobile connection;
the leaderboard gets half a second because it is a cached read and anything
slower means the cache is not doing its job.

## What to do with a failure

In the order that usually pays:

1. **Queue depth growing** → more `supervisor-media` processes, or move
   conversion off the request entirely (it already is — check the worker is
   actually running).
2. **Slow leaderboard under load** → the cache is being invalidated too often.
   Consider a short floor on the TTL so a burst of uploads cannot invalidate it
   more than once a second.
3. **Connection pool exhaustion** → this is the read replica trigger. See
   [scaling-notes.md](../../docs/scaling-notes.md).
4. **Everything slow at once** → look at the app tier before the database. It
   is the cheapest thing to scale and the most likely thing to be undersized.
