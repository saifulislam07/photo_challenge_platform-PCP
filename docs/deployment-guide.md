# Deployment guide

How this application runs on more than one server, and what has to be true
before it does.

The short version: it is stateless, so scaling is `--scale app=N` behind a load
balancer. Everything below is the detail that makes that sentence true.

---

## 1. The shape

```
                    ┌──────────────┐
   internet ───────►│ load balancer│  TLS terminates here
                    └──────┬───────┘
                           │  /up  ← health check
              ┌────────────┼────────────┐
              ▼            ▼            ▼
          ┌───────┐   ┌───────┐   ┌───────┐
          │ app 1 │   │ app 2 │   │ app 3 │   FrankenPHP + Octane
          └───┬───┘   └───┬───┘   └───┬───┘
              └───────────┼───────────┘
                          │
        ┌─────────────────┼─────────────────┐
        ▼                 ▼                 ▼
   ┌─────────┐      ┌──────────┐     ┌─────────────┐
   │  MySQL  │      │  Redis   │     │ S3 / Spaces │
   │ primary │      │ sessions │     │  behind CDN │
   │ +replica│      │ cache Q  │     └─────────────┘
   └─────────┘      └──────────┘

   ┌────────────┐   ┌───────────┐
   │  worker(s) │   │ scheduler │   same image, different command
   │  (Horizon) │   │ exactly 1 │
   └────────────┘   └───────────┘
```

**The app tier scales freely. The scheduler does not.**

---

## 2. Before the second server

Four things, and none of them are optional. `StatelessTest` asserts the
configuration for all four, so the suite fails rather than a production
incident teaching you.

| Concern | Setting | Why |
| --- | --- | --- |
| Sessions | `SESSION_DRIVER=redis` | On `file`, a member is logged out on every request the balancer sends elsewhere |
| Cache | `CACHE_STORE=redis` | On `file`, each server has its own leaderboard cache and they disagree |
| Queue | `QUEUE_CONNECTION=redis` | On `sync`, image conversion happens in the web request |
| Media | `MEDIA_DISK=s3` | **The one that loses data.** An upload handled by server A is a 404 from server B |

`MEDIA_DISK` is the one to check twice. The other three fail loudly and
immediately; this one works perfectly in testing with one server and starts
losing photographs the day a second appears.

### Moving existing media

The disk is a config value, so new uploads move the moment it changes — but
existing files do not. Copy them first, then switch:

```bash
aws s3 sync storage/app/public/ s3://your-bucket/ --acl public-read \
    --endpoint-url "$AWS_ENDPOINT"
```

Then set `MEDIA_DISK=s3` and deploy. The paths are identical on both disks, so
nothing in the database changes.

### The CDN

`AWS_URL` is the **CDN hostname**, not the bucket's. Every media URL the
application prints comes from it. Leaving it unset works — and serves every
photograph from the origin bucket, paying egress on all of it. On a photography
platform that is the largest bill there is.

---

## 3. The load balancer

**Health check:** `GET /up`, expecting 200. Laravel ships it; it needs no
session and no auth, and `StatelessTest` pins that.

**Sticky sessions: not required, and not wanted.** Sessions are in Redis, so any
server can answer any request. Turning stickiness on would concentrate load on
whichever server a busy member happened to land on.

**TLS terminates at the balancer**, so the app sees plain HTTP and must be told
what the client actually used, or every generated URL comes out `http://` and
mixed-content warnings follow:

```php
// bootstrap/app.php
$middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
    | Request::HEADER_X_FORWARDED_HOST
    | Request::HEADER_X_FORWARDED_PORT
    | Request::HEADER_X_FORWARDED_PROTO);
```

`at: '*'` is right behind a balancer you control on a private network, and wrong
anywhere the app is reachable directly — a spoofed `X-Forwarded-For` would then
defeat every IP-keyed rate limit.

---

## 4. Workers

Run **Horizon**, not `queue:work`. The supervisors, the auto-balancing and the
failed-job UI all come from `config/horizon.php`, and a bare worker beside it
would process the same queues with none of that.

Current supervisors:

| Supervisor | Queue | Production | Why |
| --- | --- | --- | --- |
| `supervisor-default` | `default` | 2–10 | Notifications, points, settlement — short jobs, bursty at the nightly ticks |
| `supervisor-media` | `media` | 1–6 | Image conversion — slow, CPU-bound, and must not starve the queue above |

They are split for one reason: a member uploading a 12 MB photograph triggers
minutes of conversion work, and on a shared queue that would sit in front of
every notification behind it.

**Scaling workers** is the same as scaling the app — more containers. `auto`
balancing shifts processes between the two supervisors as depth changes;
`balanceMaxShift: 1` keeps it from thrashing.

**Deploys must terminate Horizon gracefully.** `php artisan horizon:terminate`
lets the job in hand finish; killing it mid-conversion leaves a half-written
file. `compose.yaml` gives it a 60-second grace period for the same reason.

---

## 5. The scheduler

**Exactly one, everywhere, always.**

Two schedulers means `points:deduct-missed-uploads` runs twice, and members lose
points they did not lose. `withoutOverlapping()` on the commands guards a slow
run overlapping the next tick on *one* machine; it does not guard two machines
starting at the same second.

If the scheduler must live on the app tier rather than in its own container, put
`onOneServer()` on every scheduled command — it takes a Redis lock, which is
shared, and only then is a second instance safe.

---

## 6. Zero-downtime deploys

Order matters. Migrations run before the new code is live; caches are rebuilt
before traffic reaches it.

```bash
php artisan down --render="errors::503" --retry=60

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

php artisan horizon:terminate     # workers restart on the new code
php artisan up
```

**`config:cache` bakes `env()` into a file**, and two features here read
settings at runtime that would otherwise be frozen: `applyRuntimeMailConfig()`
and `applyRuntimeBrandConfig()`. Both read from the database rather than the
environment, so they still work — but anything genuinely env-driven cannot be
changed without re-running the command.

**Migrations must be backwards-compatible** while both versions are serving.
Adding a column is safe; renaming or dropping one is two deploys — add, migrate
the reads, then drop.

---

## 7. What is not here yet

Stated rather than implied, so nobody assumes otherwise:

- **No read replica is configured.** The connection shape is in place
  (`DB_READ_HOST`) but both halves point at the same host. See
  [scaling-notes.md](scaling-notes.md) for the trigger.
- **No CI deploy step.** `.github/workflows/ci.yml` lints and tests; deployment
  is Phase 17.
- **No error tracking or uptime monitoring.** Also Phase 17.
- **Octane has never run on the development machine.** Windows has no `pcntl`
  or `posix`, so the Dockerfile is the first place Octane actually runs. It is
  written from the FrankenPHP documentation and has not been executed here —
  build it once on Linux before trusting it in a deploy.
