# PCP — Photo Challenge Platform

A photography community platform: members register for free, upload one photo a
day, earn points, compete on a leaderboard, and enter monthly curated
exhibitions judged by a panel.

Built on **Laravel 13** with a Blade admin panel (the "NG Admin Kit" living in
`app/Http/Controllers/Admin` + `resources/views/admin`) and a Vue 3 / Inertia
front end for the public site.

---

## Requirements

| Tool     | Version | Notes                                 |
| -------- | ------- | ------------------------------------- |
| PHP      | 8.4+    | `bcmath`, `exif`, `gd`, `intl`, `zip` |
| MySQL    | 8.0+    | The app's database                    |
| Redis    | 7+      | Cache, session and queue — required   |
| Node     | 22+     | Vite build                            |
| Composer | 2.x     |                                       |

Two extras are needed only where Octane and the Horizon **worker** actually
run (Linux / Docker), never for local development on Windows: `pcntl` and
`posix`. See [Octane and Horizon on Windows](#octane-and-horizon-on-windows).

---

## Local setup

```bash
git clone <repo> && cd PCP
```

On Linux/macOS:

```bash
composer install
```

On Windows, Horizon declares `ext-pcntl`/`ext-posix`, which do not exist there.
The dashboard and the rest of the app work fine without them; only the
`horizon` worker process needs them:

```bash
composer install --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix
```

Then, on either platform:

```bash
cp .env.example .env
php artisan key:generate

# Point DB_* at your MySQL database, and set SUPER_ADMIN_PASSWORD to whatever
# you want the seeded super admin to have -- it is deliberately empty in
# .env.example and the seeder refuses to run without it. Then:
php artisan migrate
php artisan db:seed

# Uploaded photos and avatars live on the `public` disk, which serves them
# from /storage/... -- without this link every image 404s while sitting
# perfectly happily on disk.
php artisan storage:link

npm install
npm run build      # or `npm run dev` while working on the front end

php artisan serve
```

The admin panel is at `/admin`, Horizon's dashboard at `/horizon`.

### Running the queue locally

Horizon's worker does not run on Windows. Use the plain worker instead — it
reads the same Redis queue, it just does not give you the dashboard's live
metrics:

```bash
php artisan queue:work redis --queue=high,default,low
php artisan queue:work redis --queue=media     # image conversions
```

On Linux/macOS, one command replaces both:

```bash
php artisan horizon
```

---

## Infrastructure

### Redis — one logical database per subsystem

Cache, session and queue each get their own Redis database index, so that
flushing one never takes the others with it. `cache:clear` must not log every
user out, and must not drop queued jobs on the floor.

| DB  | Subsystem | Configured by                                                     |
| --- | --------- | ----------------------------------------------------------------- |
| 0   | cache     | `CACHE_STORE=redis`, `REDIS_CACHE_CONNECTION=cache`                |
| 1   | session   | `SESSION_DRIVER=redis`, `SESSION_CONNECTION=session`               |
| 2   | queue     | `QUEUE_CONNECTION=redis`, `REDIS_QUEUE_CONNECTION=queue`, Horizon  |
| 3   | default   | Ad-hoc `Redis::get()` / `Redis::set()` from application code       |

The connections themselves are defined in `config/database.php`.

**Client:** `REDIS_CLIENT=predis` by default. predis is pure PHP and needs no
extension, which is what makes this work on a Windows/Laragon box. On the
servers, install `ext-redis` and flip that one value to `phpredis` — it is
meaningfully faster, and nothing else in the app changes.

### Queues

| Queue     | Carries                                               | Horizon supervisor   |
| --------- | ----------------------------------------------------- | -------------------- |
| `high`    | Anything a user is waiting on                         | `supervisor-default` |
| `default` | Points, notifications, badge awards                   | `supervisor-default` |
| `low`     | Housekeeping, backfills                               | `supervisor-default` |
| `media`   | Media Library image conversions (`MEDIA_QUEUE=media`) | `supervisor-media`   |

`media` runs on its own supervisor with a longer timeout and more memory,
because a backlog of slow resizes must never stall the queues above it.

### Octane and Horizon on Windows

Neither runs on a Windows host, and no amount of configuration changes that:

- **Octane** needs `swoole` (Linux-only), or FrankenPHP — whose Octane
  installer explicitly refuses to download a Windows binary — or RoadRunner,
  which needs `ext-sockets` and whose CLI package does not support
  `symfony/console` v8.
- **Horizon's worker** needs `ext-pcntl` and `ext-posix`, which do not exist on
  Windows. The `/horizon` **dashboard** renders fine anywhere.

So local development on Windows uses `php artisan serve` and
`php artisan queue:work`. Octane (`OCTANE_SERVER=frankenphp`) and the Horizon
worker are configured here and run in Docker / on the Linux servers — the
Docker Compose setup arrives in Phase 12.

To run the real stack locally on Windows, use WSL 2 or Docker Desktop.

### Authentication guards

Two session guards over one `users` table (`config/auth.php`):

| Guard   | Front door     | Used by                                  |
| ------- | -------------- | ---------------------------------------- |
| `web`   | `/login`       | The public site (Fortify)                |
| `admin` | `/admin/login` | The admin panel (`AdminAuthController`)  |

Same table on purpose: a judge or an admin is also an ordinary member who
uploads photos and appears on the leaderboard, which a separate `admins` table
would make impossible. What the second guard buys is **session isolation** —
signing in on the public site does not sign you into `/admin`, and vice versa.

`SetAdminGuard` makes `admin` the default guard for the duration of an admin
request, so `auth`, `guest` and `auth.session` all resolve against it without
naming it. Two things make that work and are easy to break:

- It is registered in the middleware **priority list** in `bootstrap/app.php`,
  ahead of `AuthenticatesRequests`. Group order alone is not enough — Laravel
  sorts the pipeline, and `auth` would otherwise run first and resolve the
  public session.
- It **restores** the previous default guard on the way out. `Auth::shouldUse()`
  works by rewriting `config('auth.defaults.guard')`, which outlives the
  request wherever the application instance is reused: Octane workers, and the
  test suite.

Admin feature tests extend `Tests\AdminTestCase`, which points `actingAs()` and
the authentication assertions at the admin guard.

**Permissions are a separate axis.** Every Role and Permission row is stored
under `config('admin-kit.permission_guard')` (`web`), pinned by `User::guardName()`,
because spatie/laravel-permission derives a model's guard from the *config
default* — which `SetAdminGuard` rewrites. Which door someone signed in
through has no bearing on what they may do.

### Roles

| Role          | For                                                       |
| ------------- | --------------------------------------------------------- |
| `super-admin` | Protected. Passes every permission check via `Gate::before` |
| `admin`       | Runs the platform                                          |
| `editor`      | CMS pages and media, read-only on users                    |
| `judge`       | Scores exhibition submissions (Phase 6)                    |
| `user`        | Every registered member. Grants nothing                    |

Names are lower-case slugs so one identifier survives a URL, a JSON payload and
the Flutter client unchanged; `role_label()` renders them for humans.

Every registration assigns `user`. `User::admins()` — who receives internal
alerts — therefore means "has a role other than `user`", not "has any role".

`php artisan db:seed` provisions the roles and one super admin from
`SUPER_ADMIN_*` in `.env`. Re-running it neither duplicates the account nor
resets a password someone has changed.

`SUPER_ADMIN_PASSWORD` has **no default and no placeholder**, and the seeder
fails loudly while it is empty. A fallback there — even a "temporary" one — is
what the first deployment that forgets to set the variable ships to production,
on the one account that can do everything.

### Registration and e-mail verification

Verification is mandatory: `User` implements `MustVerifyEmail`, which is what
makes the `verified` middleware bite. Without that interface the middleware is a
silent no-op — the verification mail goes out and nobody ever has to click it.

Fortify throttles login, two-factor and passkeys but ships **no limiter for the
registration endpoint**, which is what a script would reach for first. A
`register` limiter (5/minute, keyed on IP — an attacker picks a fresh e-mail
every request) is attached to Fortify's own route from `FortifyServiceProvider`
after boot, rather than by re-declaring the route and owning its controller
wiring.

### Two-factor authentication

On by default for the admin panel (`ADMIN_TWO_FACTOR`), backed by Fortify's TOTP
secret and recovery codes — the same ones a member enrols on the public site,
not a second parallel scheme.

Enrolment is per admin, from `/admin/profile`, and is two steps: generating a
secret shows the QR code, and only a working code from the authenticator app
switches the factor on. Without that split an admin could scan a broken QR code,
save, and lock themselves out on their next sign-in.

At sign-in, the password step logs the user straight back out and parks their id
in the session; nothing is authenticated until a valid code arrives. The
challenge is throttled on **account + IP**, not on the session id, which an
attacker resets for free by dropping a cookie.

### Horizon access control

`/horizon` is gated on the `horizon.view` permission, not on a hard-coded
e-mail allow-list — see `App\Providers\HorizonServiceProvider`. The dashboard
exposes every queued job's payload, so treat that permission as sensitive.
The protected role (`config('admin-kit.roles.protected_role')`, "Super Admin"
by default) passes it for free through the `Gate::before()` hook in
`AppServiceProvider`.

---

## Folder conventions

```
app/
├── Http/Controllers/Admin/   The admin panel's controllers. Everything the
│                     panel owns lives in an `Admin` sub-namespace of the
│                     directory it belongs to by Laravel convention —
│                     Http/Requests/Admin, Models/Admin, Support/Admin,
│                     Notifications/Admin, Console/Commands/Admin — rather
│                     than under a single top-level App\Admin\. Same module
│                     boundary, no fight with framework convention, and
│                     extracting it as a package later is a composer autoload
│                     map away either way.
├── DTOs/             Immutable data carriers passed between layers. A DTO has
│                     no behaviour beyond construction and simple accessors —
│                     if it queries or writes, it belongs in a Service.
├── Repositories/     Query objects. Everything that knows how a model is
│                     *fetched* — complex filters, aggregate reads, the
│                     leaderboard's ranking queries — lives here, so Services
│                     stay readable and query changes have one home.
├── Services/         Business rules. One public entry point per use case
│                     (PointCalculationService::creditUpload(), …). Services
│                     are the only layer controllers, commands, jobs and the
│                     API may call into, which is what keeps the Blade admin,
│                     the Inertia site and the Flutter API from each growing
│                     their own copy of the rules.
├── Support/Admin/    The admin kit's runtime: theme, menus, settings.
└── …
```

The admin panel is self-contained by design — `routes/admin.php`,
`config/admin-kit.php`, `resources/views/admin` and the `Admin` sub-namespaces
— so it can be lifted into its own Composer package later without touching the
rest of the application.

### The daily challenge

Members upload one photo a day and earn points for it. Three models carry the
whole feature:

| Model             | Table            | Holds                                     |
| ----------------- | ---------------- | ----------------------------------------- |
| `UploadCalendar`  | `upload_calendars` | A challenge period: the dates uploads are open, and what a day is worth inside it |
| `PhotoUpload`     | `photo_uploads`  | One submitted photo (image in the `daily_photos` media collection) |
| `PointsLogEntry`  | `points_log`     | One movement in a member's points ledger  |

**Nothing can be uploaded on a date no active calendar covers.** An admin
decides when the challenge runs at `/admin/upload-calendars`; outside a window
the upload form says so, and the nightly settlement deducts nothing — nobody
can miss a day they were never allowed to upload on.

**Point values resolve in one order**: the window's own value, then the
site-wide default from Settings. A window leaves its values null to inherit,
rather than copying the current default in at creation time — which would
freeze it, and leave old periods silently disagreeing with the settings page.

**One upload per member per day**, enforced by a unique index on
`(user_id, uploaded_on)` as well as by the form. A validator can lose a race
between two requests; a database constraint cannot.

**`uploaded_on` is a separate date column** from `uploaded_at`. "Did they
upload today" must not re-derive a date from a UTC timestamp in every query
that asks, and a change of site timezone must not retroactively move
yesterday's uploads to a different day.

#### The points ledger

`points_log` is append-only by convention: a mistake is corrected with a
compensating entry, never by editing or deleting one. A member's score is the
`SUM` of their rows, so any figure on a leaderboard traces back to the events
behind it — which a `users.points` counter updated in place never could.

Everything that moves a score goes through `Services\PointCalculationService`.
Its `record()` deduplicates on `(user, reason, related record)`, which is what
makes retries safe: a requeued job finds its own entry rather than paying
twice, and the nightly settlement can be re-run without fining anyone again.
Manual adjustments carry no related record and are deliberately exempt — two
deliberate corrections of the same size are two different events.

#### Nightly settlement

`points:deduct-missed-uploads` runs at 23:59 in the site timezone and only
queues: `DeductMissedUploadsForDate` walks the whole membership in chunks on
the `low` queue, so the scheduler is never holding the minute. Unverified and
suspended accounts are skipped — they cannot upload, so they cannot have
missed anything.

Run a day by hand with `--date=YYYY-MM-DD`, or `--sync` to settle inline.

#### Image processing

`Jobs\ProcessPhotoUpload` **extends** Media Library's `PerformConversionsJob`
and is registered as `config('media-library.jobs.perform_conversions')` — the
package's supported hook. Subclassing rather than writing a parallel job means
one mechanism drives every conversion in the app; a second job calling
`FileManipulator` itself would happily do the work twice.

Conversions run on the `media` queue behind its own Horizon supervisor. Until
they finish, `PhotoUpload::photoUrl()` falls back to the original, so a member
sees their own photo immediately rather than a broken image that fixes itself
a minute later.

**Local development note:** with no queue worker running, conversions never
happen and every photo serves at full size. Start one — see
[Running the queue locally](#running-the-queue-locally).

### The leaderboard

Two boards over the same ledger: **all-time**, and **monthly** restricted to one
calendar month in the site timezone. `/leaderboard` is public — the standings
are the shop window — and signing in adds one thing: your own row, pinned,
wherever it falls.

Nothing is stored. Every figure is `SUM(points_log.points)` computed live, which
is what lets a position be traced back to the entries behind it.

**Tie-break:** equal points go to whoever got there first, meaning the earlier
*last* contributing entry. Member id is the final tiebreak, purely so the order
is total and stable rather than left to the database. The pinned "you are #N"
is computed by counting members who rank above you, using the same rule spelled
out as a filter — the two must agree exactly, or your pinned rank would
disagree with the row you appear on.

**Caching** is per page, keyed
`leaderboard:{board}:v{version}:page:{n}`. Invalidation bumps the version
integer rather than deleting keys: the pages are spread over an unknown number
of them, and finding them all would mean scanning Redis. Orphaned pages fall
out on their own TTL.

The bump is event-driven — `PointsLogEntryObserver` fires on every ledger
write, and drops only the two boards that entry can affect (its own month, and
all-time). A member who has just been told they earned points expects to see
them; five minutes of "your upload did nothing" gets reported as a bug. The
five-minute TTL is a backstop for a bump that never happened, not the primary
mechanism.

Measured on 505 members / 1,476 ledger rows: **14.0 ms and 3 queries cold,
1.3 ms and 0 queries warm.**

`/admin/leaderboard` has a **Recalculate** button. It recalculates nothing —
there is no stored score to rewrite — it drops the cached pages so the next
read rebuilds from the ledger. That is exactly why it is safe to press, and it
exists for the case where cache and ledger have drifted anyway.

### Exhibitions

Curated shows, distinct from the daily challenge in every way that matters:
members choose their best work against a theme rather than uploading whatever
they shot that day, and it is judged (Phase 6) rather than simply counted.

An `ExhibitionSubmission` carries **its own image**, not a pointer at a
`PhotoUpload`. Tying the two together would mean deleting a daily upload could
gut an exhibition entry, and that an exhibition piece must have been shot on a
particular day — neither of which is true.

#### Lifecycle: draft → upcoming → active → closed

Two of those are decisions and two are consequences:

| Status     | Set by   | Means                                          |
| ---------- | -------- | ---------------------------------------------- |
| `draft`    | an admin | still being written; invisible to members      |
| `upcoming` | the clock| published, window has not opened yet           |
| `active`   | the clock| published, window is open                      |
| `closed`   | the clock, or an admin ending it early | window has passed |

`exhibitions:sync-statuses` runs hourly and moves published exhibitions between
`upcoming`, `active` and `closed`. It never touches a `draft` (publishing is the
admin's to do) or an exhibition an admin closed early (they meant it).

**The submission gate never reads the status column.**
`Exhibition::isOpenForSubmissions()` takes published-ness from the status but
the window from the dates. That split is the whole design: a status that has
drifted out of sync makes a badge read wrong and nothing else — it can never
let somebody submit outside their window, or lock them out inside it. The admin
listing flags drifted rows with an "out of sync" badge, since that is the only
place it shows.

#### Drafts

A member saves drafts, edits them freely, and **submits once** — that step is
one-way, because a judge scoring an entry its author can still change is not
judging anything.

The limit counts *drafts*, not entries, so submitting frees a slot: it exists to
stop members hoarding half-finished work, not to cap how much they may hand in.
An exhibition's own `max_drafts_per_user` wins over the site default in
Settings → Exhibitions; null means inherit, rather than copying the current
default in at creation time and freezing it.

All of this lives in `Services\ExhibitionSubmissionService`, which the Flutter
API (Phase 14) will call into — the controller only turns its exceptions into
form errors. The draft count is taken inside a transaction with a row lock, so
two requests arriving together cannot both claim the last free slot.

### Judging and selection

Judges score entries on per-exhibition criteria; the admin runs a selection that
takes the top entries and pays their photographers a bonus.

**Nothing is stored.** A submission's score is always derived from its
`judge_scores` rows, so a judge changing one mark cannot leave a stale figure
behind, and any number on screen can be opened up and explained.

Two things the arithmetic has to get right:

1. **Criteria are normalised before they are combined.** Scales differ by design
   — Composition out of 10, Story out of 5 — and 5/5 is a perfect mark where
   5/10 is a middling one. Each mark becomes a fraction of its own maximum
   first. `weight` then shifts the balance between criteria; with equal weights
   the weighted mean degenerates to a plain average.
2. **Judges are averaged last.** A judge's score is the weighted mean of the
   criteria *they* marked; the submission's score is the plain mean of the
   judges. Flattening every (judge, criterion) pair into one average instead
   would quietly give a judge who marked three criteria more say than one who
   marked two.

#### A worked example

Composition (out of 10, weight 2) and Story (out of 5, weight 1), three judges:

| Entry            | Farah  | Kabir  | Rumi   |
| ---------------- | ------ | ------ | ------ |
| Rain on glass    | 9 / 4  | 8 / 5  | 9 / 4  |
| Empty platform   | 7 / 5  | 7 / 4  | 6 / 5  |
| Neon puddle      | 10 / 2 | 9 / 3  | 9 / 2  |

Farah on *Rain on glass*: Composition 9/10 = 90%, Story 4/5 = 80%, weighted
`(90×2 + 80×1) / 3` = **86.7%**. Doing that for every judge and averaging:

| # | Entry          | Score  |
| - | -------------- | ------ |
| 1 | Rain on glass  | 86.7%  |
| 2 | Neon puddle    | 77.8%  |
| 3 | Empty platform | 75.6%  |

Note that *Neon puddle* has the highest raw Composition marks and still loses to
*Rain on glass* — its Story scores are weak, and normalising is what lets those
two scales be compared at all.

#### Selection

An exhibition takes either a fixed number or a percentage of the judged field
(rounded up). Ties go to whoever submitted first, the same rule the leaderboard
uses — without a total order, re-running could return a different set from
identical data.

**Unjudged entries are not ranked last; they are not ranked at all.** Placing
them at the bottom would make them selectable the moment there were fewer judged
entries than slots.

Selection is re-runnable. A later run can *shrink* the set — an exhibition whose
intake was reduced must stop showing the entries it dropped — but points already
awarded are deliberately not clawed back: a member was told they had been
selected, and taking that away silently is worse than an occasional overpayment
an admin can correct. `AwardExhibitionSelectionBonus` goes through
`PointCalculationService`, whose deduplication means a re-run pays nobody twice.

#### Who sees what

| Permission           | Held by         | Grants                                  |
| -------------------- | --------------- | --------------------------------------- |
| `judging.score`      | judge, admin    | The judging panel: score entries        |
| `exhibitions.select` | admin           | The ranking, the intake, the run button |

A judge's sidebar has exactly one item on it, filtered by the same
permission-driven menu as everything else. They cannot reach the selection
screen: marking work and deciding what wins are different jobs, and a judge who
could see the running ranking would be judging against it.

### The front page

`/` is assembled from live platform data rather than marketing copy about it —
the open challenge, recently selected work, the current exhibition, the leading
photographers, the latest prizes. A visitor deciding whether to join is looking
at real photographs by real members, and a page built this way cannot drift out
of date the way a hand-written one does.

**Every section degrades to nothing rather than to an empty frame.** A fresh
install with no calendar, no exhibitions and no points renders a short page with
a sign-up call — not a skeleton of headings with nothing under them. Half of
`HomePageTest` exists to hold that, because the empty state is the one nobody
remembers to look at.

The share card uses the most recent selected photograph rather than a logo, so
it changes as the platform does.

### Gallery, archive and awards

`/exhibitions` is the archive — every published show, newest window first, so
the list reads as a history. A card links to the **gallery** if work was
selected, and to the brief if the show is still running.

`/exhibitions/{slug}/gallery` shows the selected work and nothing else. Public
and unauthenticated: this is the page people share, and a selected photographer
sending it to friends should not be sending them to a login screen.

**Judges' Choice is derived, not stored** — whichever selected entry scored
highest, which `JudgingService` already knows. A column would be a second copy
of an answer a re-judge could leave stale. **People's Choice is stored**
(`peoples_choice_at`), because it comes from votes that do not exist until
Phase 8; until then the flag is never set and the badge never renders.

`/awards/{year}` shows two lists side by side and **deliberately does not merge
them**: the standings come from the ledger and cannot be argued with, the prizes
are an admin's decision. Deriving the awards from the leaderboard would remove
the judgement they exist to record, and would make a prize like "Most Improved"
impossible to express at all.

### Share previews (Open Graph)

Controllers build an `App\Support\OpenGraph` and pass it as an `og` prop;
`app.blade.php` prints it into `<head>` before the app boots.

**This has to be server-rendered.** Facebook, WhatsApp, Slack and search
crawlers fetch the HTML and read it without running any JavaScript — an Inertia
page that sets its tags after mounting shares as a blank card, and there is no
way to tell from a browser that it has happened. The same reasoning applies to
`<title>`: the Vue page sets it again on mount, but without the server-rendered
version every page a search engine indexes is titled with the app name.

Rich text is stripped to a sentence and trimmed to 200 characters, since a
description cut mid-word by somebody else's renderer looks worse than one that
ends deliberately.

A page that sets no `og` prop renders no tags at all.

### Community

#### Streaks

`current_streak` and `longest_streak` live on the user row — a deliberate
exception to how the rest of this platform works. `current_streak` alone could
be walked back from `photo_uploads` cheaply, but `longest_streak` would mean
scanning a member's whole history on every profile view, and that only gets
slower for the members who have been here longest.

**Nothing resets the counter at midnight.** That would mean a nightly pass over
every member to write a zero most of them already have. `StreakService::currentFor()`
does the reset on read instead: anything not touched today or yesterday is over.
So a member who stopped a week ago still has `current_streak = 10` in the
database and reads as `0` everywhere it matters. `recalculateFor()` rebuilds
both counters from the uploads when they drift.

Milestone bonuses are paid **once**, deduplicated on (user, reason, user) —
they reward getting there, not staying there, so a member who broke a run and
reached seven days again is not paid twice.

#### Badges

| Badge | Earned by |
| --- | --- |
| First Upload | Your first daily photo |
| 7-Day Streak | Seven days running |
| 30-Day Streak | Thirty days running |
| 100 Photos | A hundred daily uploads |
| First Exhibition Selection | Having a submission selected |
| People's Choice | Winning an exhibition's public vote |

Badges are **rows, not an enum**, so an admin can add a seasonal or partner
badge without a deploy. The rule that earns each one is code, keyed by `slug`;
the row carries only what a member reads — which is why renaming a badge cannot
detach it from the rule that grants it.

Awarding is idempotent. Events fire more than once, and a member seeing "First
Upload" twice on their profile makes the whole feature look broken. Counts come
from the uploads rather than a counter, so a backfill cannot leave somebody
holding a badge the history does not support.

Everything that follows from an upload but is not the upload itself hangs off
the `PhotoUploaded` event — registered explicitly in `AppServiceProvider`,
since `bootstrap/app.php` turns event discovery off.

#### Levels

Derived from the points total, never stored: `Beginner → Amateur → Pro →
Master`, thresholds in Settings → Community. Retuning them moves everybody at
once, which is intended rather than a bug.

#### Likes, comments and follows

Likes and comments are polymorphic over daily uploads and exhibition entries —
different kinds of work, identical reaction. Two rate limits, keyed on the
member rather than the IP: **60/min for likes** (generous, since people burst
through a gallery) and **5/min for comments** (tight, since that is where spam
arrives). A member deletes their own comments; `comments.moderate` deletes
anybody's.

The reactable type comes off the URL and is matched against an **allow-list**,
not resolved as a class name — otherwise the endpoint becomes a way to touch
models nobody meant to expose.

#### Challenge themes

A challenge period carries a `theme` and a `theme_description` alongside its
`title`. **The title is the admin's own label** ("September Daily Challenge");
**the theme is what members are shown** ("Shadow and light"). One is
bookkeeping, the other is a reason to pick up a camera, and conflating them
gave every member-facing page a heading that told them nothing.

Both are nullable, and every page falls back to the title. A period created
before themes existed has none, and inventing one would put words in an admin's
mouth.

#### Who can see a daily photograph

`users.shares_daily_photos`, **default true, opt out in profile settings**. A
photography community whose daily work nobody can see is a private tracker with
a leaderboard bolted on — so sharing is the default, but the switch belongs to
the member.

**The flag is on the member, not the photograph.** Somebody deciding they would
rather not be seen means it about themselves rather than about one frame, and a
per-row flag would leave them ticking a box every day for the rest of their
membership. It follows that **turning it off hides everything, past and
future** — which is what asking not to be seen means.

Read it through `PhotoUpload::scopePubliclyVisible()`, never by checking the
column at a call site. That scope folds in `counting()` deliberately: a rejected
photograph is not public, and leaving the two to be remembered separately is how
a moderated upload ends up on a feed.

Points, streaks and leaderboard position are untouched by the switch — they are
earned by uploading, not by being seen doing it. Exhibition submissions are
untouched too: entering one is already an explicit act of publishing.

The profile distinguishes **a choice from an absence** — "keeps their daily
photographs private" rather than "no photographs yet". Conflating them
misrepresents somebody else's work.

#### Error pages

The admin panel and the public site render errors separately.
`AdminExceptionRenderer` handles admin requests and returns `null` for
everything else; a `respond()` callback in `bootstrap/app.php` then renders the
public site's through Inertia, so a 404 keeps the navigation, the theme and
three ways back rather than dropping somebody onto a bare Symfony page.

The copy lives in `App\Support\ErrorPages` rather than in the handler, so it can
be read and translated as copy. **A status not in that map is left to Laravel**
— inventing friendly wording for a status nobody has thought about produces a
page that says nothing.

Two deliberate exceptions. **A 500 in debug mode keeps the stack trace**: a tidy
screen over the top of it while debugging is actively unhelpful. And **419 is a
redirect, not a page** — an expired session is a background tab going stale, not
something the reader did, so they go back to the form with a toast rather than
to a screen about token mismatches.

#### Where the community shows up

The exhibition gallery carries the interaction. **Counts render for everybody;
only the buttons need somebody signed in** — a visitor sees a living community
rather than a login prompt on every photograph. The like state for the whole
page is fetched in **one query** (`whereIn` over the page's ids), not one
boolean per entry.

Comment threads are **collapsed behind the count** and carry only the last five
comments; `comments_count` remains the honest total. A photograph with four
hundred comments must not turn the gallery into a four-hundred-row page.

`/photographers/{user}` is the public profile: points, level, current and
longest streak, all-time rank, followers, badges and exhibited work. The
**current streak is read through `StreakService`, never off the column** — a run
that ended days ago still sits in `current_streak` until something touches it,
so reading the column would show a streak that is over.

The follow button is **absent, not disabled**, for a visitor and for a member on
their own page (`is_following` is `null` in both cases); a greyed-out button
explains itself less well than no button. Photographer names link to the profile
from the leaderboard, the landing page and the gallery.

#### People's Choice

**One vote per member per exhibition**, enforced by a unique key on
`(exhibition_id, user_id)` — `exhibition_id` is denormalised onto the vote row
precisely so the database can enforce that rather than leaving it to a race in
application code. Voting for a second entry *moves* the vote: a member choosing
their favourite has to choose, or the vote is just another like and decides
nothing.

Only selected work is up for the vote, and voting opens when the work goes on
the wall — not when submissions close, because there is nothing to vote on until
judging is done.

`exhibitions:settle-peoples-choice` runs daily and decides closed exhibitions.
Unlike Judges' Choice, which is derived on the fly, this one is **written down**:
votes can arrive late, and a prize that silently changed hands a week after it
was announced would be worse than one fixed when it was decided. A re-run moves
the flag if the count changed; the badge is not taken back. **A tie is left
undecided** rather than broken on id order, which would be inventing an answer.

### Notifications

Six types, registered once in `App\Support\NotificationSettings`: daily upload
reminder, exhibition opened, exhibition closing soon, points updated, rank
changed, and exhibition selection result. **The registry is the single source** —
the settings page, the inbox filters and the delivery rules all render from it,
so adding a type is one entry rather than six edits.

**Two rules live on `MemberNotification` so no subclass can forget them.**

`ShouldQueue` is on the base class. A member-facing notification is sent from
inside a web request — an upload, a selection, a settled exhibition — and one
that delivers synchronously puts an SMTP round trip in front of a page load.

`via()` asks the member which channels they want rather than declaring a fixed
list. That is what makes the settings page genuinely control delivery: a
subclass never gets to answer the question, so it cannot bypass a preference by
accident. A preferences screen that does not control delivery is worse than none
— it tells somebody they turned something off while it keeps arriving.

#### Defaults, and the trap they avoid

`notification_preferences` is JSON on `users`, and **null means everything on**.
`NotificationSettings::resolve()` treats **anything the stored array does not
mention as on**, which is the point: a type added after somebody last saved
their settings reaches them, rather than being silently off for every existing
member. That failure mode is how a notification system becomes one nobody
trusts.

The registry's `channels` is a **ceiling, not a setting** — a member can switch a
channel off, never on for a type that does not send on it. Points and rank are
in-app only for that reason: an inbox that fills up daily is one nobody reads.

#### What is deliberately not sent

- **A routine daily upload raises no points notification.** It happens every day
  by design, and the upload page already said "+10 points" a second earlier.
  Notifying for the expected outcome of the thing you just did would put a
  permanent unread badge on a platform where the badge should mean something
  happened.
- **Rank changes fire only on a milestone crossing** (top 1/3/10/25/100). Going
  from #41 to #40 is not news, and without the filter this would fire for most
  of the membership most days.
- **Unsuccessful exhibition entries are not notified.** The gallery says who was
  chosen; a platform that mails people to say no is one they stop entering.
- **Closing reminders go only to members holding a draft.** Warning everybody
  would make it an advertisement — a deadline warning is for somebody with
  something to lose.

#### Scheduling

Rank is compared daily rather than hooked to the ledger, because a rank is
relative: it moves when *other people* upload, and notifying on every such shift
would mean telling somebody they dropped a place several times a night.
`users.last_seen_rank` records where they stood at the **last check**, not at the
last notification — "up from #14" means since we last looked — and it is written
every run so the next comparison stays meaningful.

All three commands (`notifications:daily-reminder`, `:exhibition-closing`,
`:rank-changes`) only queue. They walk the whole membership or the whole
leaderboard, and the scheduler must not hold the minute while they do.

#### The inbox

**Reading the list marks nothing read.** Marking happens when a member says so,
or when they follow a notification's link — an inbox that empties itself the
moment you glance at it loses things. Marking one is scoped to the member's own
relation, so a guessed id belonging to somebody else is a 404 rather than a way
into their inbox.

The bell's count and preview are **Inertia closures**, lazily evaluated: they
cost nothing on a partial reload that did not ask for them, and nothing at all
for a visitor — for whom the shared prop is null and the component renders
nothing. A bell with nothing behind it is a button that lies.

### Membership and payments

**A plan buys room to work, never a better place on the board.** Extra
exhibition drafts, no advertising, profile customisation — and nothing else.
Points come from uploading and selection comes from a judging panel, and no
amount of money moves either. A leaderboard that can be bought is worthless to
everybody who did not buy it, so the benefit list in `App\Support\Benefits` is
closed and a test asserts nothing in it touches standing.

#### Three tables, three questions

`membership_plans` is what is on sale, `user_subscriptions` is who currently has
what, and `payments` is what money actually moved. They change at different
rates, which is why they are not one table. Prices are **minor units (poisha),
never a float** — money in a float is a rounding error waiting for a support
ticket.

**A subscription's benefits are copied at purchase, not read through the plan.**
Editing a plan today must not change what somebody bought last month, in either
direction.

#### The gateway is an interface

Everything above `App\Services\Payments\PaymentGateway` — the service, the
controller, the pages — is written against three methods, so SSLCommerz is a
driver and a config value rather than a second copy of the purchase flow.
bKash Tokenized Checkout is the first driver; `FakeGateway` serves local
development and the suite, and **refuses to run in production** since its whole
job is handing out subscriptions without payment.

**The callback is never trusted.** bKash returns the member to a URL of our
choosing carrying a `paymentID` and a status, both of which are just query
parameters anyone could type. `verify()` ignores the status entirely and calls
`/execute` against bKash, treating bKash's own answer as the only one that
counts. Credentials have **no defaults** — an unconfigured install throws rather
than sending empty strings to a live endpoint.

#### Ordering, and the races it survives

The subscription row is written **before** the member reaches the gateway.
Gateways call back before the browser returns, and without a row already there,
a callback has nothing to find.

Settling is **idempotent**. Gateways retry webhooks, members refresh callback
pages, and a browser return can race a webhook for the same payment — settling
twice must not extend a membership twice. A unique key on
`(gateway, reference)` makes the database refuse a duplicate rather than the
application remembering to check.

The callback route sits **outside the auth group**: a session can lapse while
the member is on the gateway's own page, and losing a completed payment to a
login redirect would be the worst bug in this feature.

#### Time already paid for

Renewing early **stacks** onto the remaining term. Somebody who renews three
days early keeps those three days; starting from today would quietly charge them
for time they had already bought. Cancelling **leaves the end date alone** — they
paid to the end of the term, and taking the remainder back would be theft.

`isCurrent()` checks the clock, so a lapsed membership stops granting benefits
the moment it lapses. `subscriptions:expire` is housekeeping so the admin panel
and the member's page show the truth, not the thing that enforces it.

Two overlapping subscriptions grant **the better of each** — integers add,
booleans OR. Buying a second plan must never take a benefit away.

### Advertising and sponsors

Five positions, defined as an enum (`App\Enums\AdPosition`) because the Vue
component takes a position as a string and an open list would let a typo render
nothing forever. **Note what is absent: there is no position inside the
exhibition gallery grid.** Ads run before or after the wall, never between the
photographs on it — an advertisement in the middle of exhibited work is
disrespectful to the photographer whose work it interrupts, and a test asserts
no such position exists.

A **sponsor** is separate from the ad slots it runs. A sponsorship is a
relationship with contract dates that outlives any one campaign, and folding
them together would mean re-entering the contract every time the artwork
changed. Deleting a sponsor **nulls** its slots rather than cascading, so
banners keep running unattributed instead of vanishing from every page.

#### Two permissions, not one

`sponsors.manage` travels with the admin role; **`ads.manage` does not**.
`ad_code` is raw markup injected into every public page in its position, which
is a higher bar than recording who is paying for it, so it stays with
super-admin. `link_url` is restricted to `http(s)` in both the form request and
the redirect controller — an admin account is exactly what an attacker wants,
and a `javascript:` destination stored here would be a stored XSS.

#### Counting

Impressions are **buffered in the cache and flushed every five minutes**
(`ads:flush-stats`). An `UPDATE` per page view per slot would put a write — and
a row lock on the same handful of rows — in front of the busiest pages on the
platform, to maintain a number nobody reads in real time. The flush uses
`increment()` on the query builder, so two workers flushing at once add rather
than overwriting each other.

**Each page names the positions it renders**, rather than the service resolving
all five. That is what keeps impressions honest: a slot counts as shown when it
reaches a page with somewhere to put it, not because it happened to be live
while an unrelated page loaded. A sponsor pays against this number.

Clicks go through a counting redirect rather than a direct link — a click nobody
counted is a click a sponsor will not pay for.

#### Rendering

A slot missing its code or its banner is **skipped, not rendered as an empty
box**: an admin can save a half-finished slot because they are working on it,
but it must never reach a page as a hole where an advertisement was meant to be.
The same is true of an ad-free member — the component renders nothing at all, no
reserved space and no layout shift, because the page never learns there was an
advertisement to skip.

Every ad is **labelled** "Sponsored" or "Sponsored by …". A banner that does not
say it is one is the thing readers resent most, and the label costs nothing.

The choice of slot is cached for a minute per position — the same question for
everybody who sees advertising at all — and re-checked against the model on
read, since the cache can outlive a slot an admin just switched off. Saving in
the admin panel clears it, so a change shows immediately rather than looking
like a broken save.

### Settings

Key/value rows in `settings`, cached, read through the global `setting()`
helper (`setting('site_name', 'PCP')`) or `SettingsManager::group()`. The admin
UI is one page of tabs at `/admin/settings`, each posting to its own action.

Values a subsystem depends on get a named accessor rather than a bare
`setting()` call with an inline fallback — see `Support\Admin\PointsSettings`,
which is the one door the points engine reads through. A default repeated at
every call site is a default that eventually disagrees with itself, and uploads
then pay different amounts depending on which code path credited them.

### Admin theme

The theme is registered as the `admin::` Blade namespace in
`AppServiceProvider::bootAdminKit()`:

```php
View::addNamespace('admin', resource_path('views/admin'));
```

Every admin view extends `admin::layouts.app`. Colours, sidebar width, radii
and fonts are **tokens** in `config/admin-kit.php` (`theme.tokens`), emitted as
`--nk-*` CSS custom properties — re-brand the panel by editing that array, with
no stylesheet edits and no rebuild.

---

## Search and query performance

### Search

Scout over `User` (name, bio) and `Exhibition` (title, theme, stripped
description). **The email address is never indexed** — a search box that matches
on email is a way to confirm whether a given address has an account here, which
is somebody else's business and nobody needs it to find a photographer.

`shouldBeSearchable()` keeps unverified accounts, suspended accounts and draft
exhibitions **out of the index entirely** rather than filtering them at query
time. An exhibition is written and scheduled long before anybody should hear
about it, and a search box that surfaced next month's theme early would leak it.

The description is stripped of its markup before indexing, or a search for
"strong" would match every show that ever used bold.

**Driver:** `collection` locally and in the test suite — it filters in PHP and
needs no server. **Meilisearch in production**, chosen over Typesense because
typo tolerance is on by default and it needs no schema definition, and the
indexed fields here are free text written by members and admins rather than
structured facets. See [docs/scaling-notes.md](docs/scaling-notes.md) for when to
switch.

The command palette (`Ctrl`/`⌘` + `K`) hits a JSON endpoint rather than making
an Inertia visit: it fires on nearly every keystroke and must not push history
or re-render the page behind it. Requests are debounced at 200 ms and the
in-flight one is aborted when the next is typed — overlapping requests do not
come back in order, and without that the box shows results for a prefix of what
was typed.

### The N+1 audit

`tests/Feature/Performance/QueryCountTest.php` renders each list page **twice, at
two data sizes**, and asserts the query count did not grow. That is the only way
to see an N+1: the absolute count is meaningless, and a fixture with two records
hides the defect completely.

It found four, all of them real:

| Page | Before | Cause |
| --- | --- | --- |
| Daily feed | 11 → 19 | `photoUrl()` calls `getFirstMedia()`, which lazy-loads the media morphMany per row |
| Exhibition archive | 9 → 17 | `coverUrl()`, same cause |
| Photographer profile | 19 → 35 | Both, on two lists |
| Exhibition gallery | 20 → 44 | The above, **plus** `JudgingService::rank()` calling `scoreFor()` and `judgeCountFor()` once per submission — two queries each |

The media cases are fixed by eager loading `media`. The ranking one is fixed by
loading every mark in the exhibition in one query and grouping in memory;
`scoreFor()` and `judgeCountFor()` stay as they are, because one query per entry
is the right shape for the judging screen and exactly the wrong one for ranking
a whole wall.

### Indexes

**The four indexes this phase called for already existed** from Phases 3–5 —
`photo_uploads (user_id, uploaded_at)`, `points_log (user_id, created_at)` plus
its leaderboard composite, and `exhibition_submissions (exhibition_id, status)`.
The newer tables are covered too: `morphs()` indexes the like and comment
lookups, and the unique keys on `user_badges` and `exhibition_votes` lead with
the column they are queried by.

One genuine gap, from the feed added in this same session:
`photo_uploads (uploaded_on, id)`. The feed orders by exactly that pair, and
neither existing index can serve it — one leads with `user_id`, the other with
`status`, and the feed's `status != rejected` is an inequality that stops the
index being usable for the ordering after it.

### Telescope and the slow query log

Telescope is a **dev dependency, registered conditionally** from
`AppServiceProvider` and never in production — an unconditional entry in
`bootstrap/providers.php` would fatal a production `composer install --no-dev`,
and it records every query, job and request, which is what you want while
auditing and not what you want writing to a live database on every page view.

`DB_SLOW_QUERY_MS` logs anything slower than the threshold **with its bindings**
— a slow query is usually slow for one set of values, and the SQL alone does not
say which. Off by default; worth turning on in production, which is the only
place it can tell you anything, because a query that is fast against a test
fixture says nothing about a table with a million rows.

### composer platform

`composer.json` declares `ext-pcntl` and `ext-posix` under `config.platform`.
Horizon requires them, this development machine is Windows and has neither, and
without the declaration every `composer require` fails on a dependency that
production satisfies fine. It states what the deploy target has, which is what
that setting is for.

## Running on more than one server

Full detail in [docs/deployment-guide.md](docs/deployment-guide.md). The claim
this section makes is asserted by
`tests/Feature/Infrastructure/StatelessTest.php` rather than left as prose —
every check there is about the same failure, state written to one machine's
local disk, which works perfectly on one server and breaks on two in ways that
look random.

### Four things before the second server

| Concern | Setting | What breaks without it |
| --- | --- | --- |
| Sessions | `SESSION_DRIVER=redis` | Logged out on every other request |
| Cache | `CACHE_STORE=redis` | Each server has its own leaderboard and they disagree |
| Queue | `QUEUE_CONNECTION=redis` | Image conversion happens in the web request |
| Media | `MEDIA_DISK=s3` | **Data loss.** An upload handled by A is a 404 from B |

`MEDIA_DISK` is the one to check twice: the other three fail loudly, and this
one works fine in testing and starts losing photographs the day a second server
appears. `AWS_URL` is the **CDN** hostname, not the bucket's — leaving it unset
serves every photograph from the origin and pays egress on all of it.

### Read/write split

`config/database.php` carries the `read`/`write` shape with both halves pointed
at the same host, so a replica is one environment variable (`DB_READ_HOST`)
rather than a restructure under load. **`sticky` is on**: a member who uploads
and is redirected to "your photo is in" must not have that page answered by a
replica two hundred milliseconds behind and be told their upload did not
happen.

### One image, three commands

`compose.yaml` runs `app`, `worker` and `scheduler` from the **same build**, so
a deploy cannot leave the worker running last week's job classes against this
week's database. `--scale app=N` is the whole of horizontal scaling.

**The scheduler is never scaled.** Two of them means
`points:deduct-missed-uploads` runs twice and members lose points they did not
lose. `withoutOverlapping()` guards a slow run overlapping the next tick on one
machine; it does not guard two machines starting at the same second.

Octane runs FrankenPHP here — which is also why it has never run on the Windows
development box, and why the Dockerfile is written from documentation rather
than from a build that happened on this machine.

### What the review found

Two real defects, neither of which was visible from reading the config:

**Image conversions were on the wrong queue.** `media-library.queue_name`
defaulted to `''`, so conversions landed on `default` — while
`supervisor-media`, which exists specifically to keep multi-minute conversions
away from notifications and point credits, sat idle on a queue nothing
published to. The Horizon comment had been describing an arrangement the
configuration did not produce. Now `MEDIA_QUEUE=media`, pinned by a test that
checks some supervisor actually consumes whatever queue conversions use.

**Four write endpoints had no rate limit.** The three password endpoints
Fortify ships without limiters of its own — reset request (an email-bombing and
account-enumeration tool unthrottled), reset (where token guesses are spent),
and confirmation (the gate in front of 2FA changes, so where a stolen session
tries passwords) — plus the avatar upload, which is a file-upload endpoint
whichever menu it lives under.

**And `trustProxies` was not configured at all**, which behind a load balancer
means every generated URL comes out `http://` under TLS termination and, worse,
every IP-keyed rate limiter counts the entire internet into one bucket. `at:
'*'` is correct only because the app is never reachable except through the
balancer; expose it directly and a spoofed `X-Forwarded-For` defeats all of
them.

## Security

Full status in [docs/security-checklist.md](docs/security-checklist.md), where
**done means there is a test asserting it** rather than that somebody looked
once — each row names the test file.

### Uploads are re-encoded, not just validated

Validation already proved a file *is* an image by reading its content
(`mimetypes:`, not `mimes:`). That is necessary and not sufficient: **a genuine
JPEG can carry anything after its end marker**, and a browser that sniffs the
file — or a handler misconfigured to execute it — runs whatever is there.

`App\Support\SanitisedUpload` decodes the pixels and writes a new file from
them, which discards everything that was not pixels. Every member-facing upload
path goes through it: the daily photo, exhibition entries, and avatars.

The conversions media-library generates were always re-encoded. **The original
was not**, and `photoUrl()` falls back to the original whenever a conversion has
not been generated yet — so the original is served, and it has to be clean.

It also strips EXIF, which matters for a second reason: a photograph off a
phone carries the coordinates it was taken at. Publishing that with somebody's
daily upload tells the internet where they live, and **no photographer
submitting to a challenge consented to that**.

Fit::Max never enlarges, so a 900px photograph stays 900px rather than being
upscaled into something blurrier than it started, and the aspect ratio survives
— a resize that cropped would be silently recomposing somebody's work.

### Headers

`App\Http\Middleware\SecurityHeaders`, appended **globally** rather than to the
web group: the headers are about what a browser may do with a response, which
does not depend on which group produced it, so error pages, the health check
and the admin panel all carry them.

HSTS is sent **only over HTTPS**. From a local dev server it would pin
`localhost` to HTTPS in the developer's browser for a year, which is genuinely
painful to undo.

Two CSP compromises, both real and both stated in the checklist rather than
hidden: `script-src` allows `'unsafe-inline'` because Inertia serialises page
props into an inline attribute, and `'unsafe-eval'` because AdSense evaluates
its own code. `frame-ancestors`, `form-action` and `base-uri` are all `'self'`.

### CSRF

Every state-changing route is in the web group, and
`PreventRequestForgery::$except` is empty — nothing is excused.

**CSRF cannot be tested end to end.** The middleware disables itself when the
app runs in the testing environment, so a request without a token is *accepted*
in the suite and refused in production; asserting on a POST would be asserting
nothing. The tests instead check that each route is in the group and that the
group still contains the middleware, which is the failure that actually
happens: a route registered outside the group.

The payment callback is a **GET on purpose** — a POST webhook would have needed
a CSRF exemption, and every exemption is a hole somebody else can post through.

### Dependencies

`composer audit` and `npm audit --audit-level=high` fail the build. `high` on
the npm side is deliberate: the low and moderate findings in a front-end tree
are overwhelmingly dev-only transitive packages that never reach a browser, and
a gate that cries wolf is one people learn to skip.

## The API

`/api/v1`, bearer tokens, for the Flutter client. Full endpoint table and the
versioning rules in [docs/api-versioning.md](docs/api-versioning.md).

**The controllers are thin on purpose.** Every rule lives in the same service
the web application uses -- `PhotoUploadRequest` is literally the same form
request the web upload runs -- so a client talking to the API cannot get a
different answer from one posting the form. That is what the service layer has
been for since Phase 3.

**Sanctum's stateful domain list is deliberately empty.** Stateful domains
exist for a cross-origin SPA sharing this application's session cookie; there
is no such SPA here. Leaving the default in place would mean any request with a
matching Host header is authenticated from the session -- an authentication
path with no consumer, which is a surface rather than a feature.

### One error shape

```json
{ "message": "...", "code": "validation_failed", "errors": { "photo": ["..."] } }
```

`errors` appears **only** on a 422, so its presence is the signal. **Branch on
`code`, never on `message`** -- the message is for a person and may be
translated. The codes are deliberately coarse: a code is for deciding what to
*do*, and one per failure mode would be a second vocabulary to keep in step
with the first.

Two things worth knowing about the exception handler: `respond()` **overwrites
rather than stacks**, so the API shape and the Inertia error page share one
callback. Registering them separately silently dropped the first, which is how
the `code` key was missing from every response until the tests caught it.

### Conventions

snake_case, matching the Inertia payloads already in use. ISO 8601 timestamps
with an offset. Images arrive as `{thumbnail, medium, original}` rather than one
URL -- a list wants the thumbnail and only a full-screen view should pull the
original, and handing a client one URL makes that decision for it. A field
carrying markup is named `description_html`, because a field called
`description` that turns out to be HTML is how a client ends up printing tags
to a user.

### Not built yet

Push notifications (Phase 15 adds FCM; the in-app list is the only mobile
channel today), token expiry with a refresh path, and Scribe. All three are
listed in the versioning doc rather than implied to exist.

## Testing and QA

**1138 tests.** No coverage percentage is quoted anywhere in this repository:
this development machine has neither xdebug nor pcov, so no figure has been
measured, and a number nobody measured is worse than none.

### The gap the review found

Every core flow had tests. **None of them walked the whole path.**
`MemberJourneyTest` now does: register, be refused for not verifying, verify,
upload, earn points and a streak and a badge, appear on the leaderboard and the
feed, enter an exhibition, be judged, be selected, get the bonus and the
notification, and end up on the public wall — plus the same journey over the
API, and the other half of the loop, where a missed day costs points and breaks
the streak.

That is the failure isolated tests cannot see: each part working and the pieces
not meeting. Writing it immediately found three test-level traps worth knowing —
the `verified` middleware redirects rather than 403s for a browser, the auth
guard caches the user it resolved on the *previous* request within a test, and
`badges()` returns Badges rather than pivot rows.

### Load tests

Three k6 scripts in [tests/Load](tests/Load), shaped around the three moments
this platform actually gets busy: the evening upload rush, concurrent
leaderboard reads, and the last hour before an exhibition closes.

**They have never been run.** There is no staging environment, and running them
against a Windows dev server would measure the dev server. The thresholds in
them are targets, not results — the README says so rather than implying
otherwise.

The daily-upload one is the important one, and the thing to watch is **Horizon's
queue depth rather than the response times**: a fast response with an unbounded
conversion queue behind it looks like a pass from k6 and is the exact failure
the scenario exists to find.

### Accessibility

Fixed in this phase: four icon-only buttons in the header — menu, search,
account, external links — had no accessible name. Three of them sat inside a
tooltip, which is **not** an accessible name: it is never announced, and never
appears at all for a keyboard or touch user.

All 23 images carry meaningful `alt` text. The lightbox traps focus and returns
it to the photograph that opened it. `prefers-reduced-motion` stops the
countdown and the level bar animating.

**Not covered:** there is no axe or Lighthouse step in CI, so contrast and
landmark problems that reading markup does not reveal would still get through.

[docs/regression-checklist.md](docs/regression-checklist.md) is the manual pass
— deliberately restricted to what the suite *cannot* see, since it fakes the
storage disk, the mailer and the queue, which is precisely where staging breaks.

## Quality gates

```bash
composer lint          # Pint, writes fixes
composer lint:check    # Pint, fails on violations (what CI runs)
composer analyse       # Larastan, level 7
composer test          # lint:check + analyse + the full test suite

npm run lint:check     # ESLint
npm run format:check   # Prettier
npm run types:check    # vue-tsc
```

`.github/workflows/ci.yml` runs all of the above on every push to `main` /
`develop` and on every pull request, in two parallel jobs (`lint`, `test`).

Tests use Pest/PHPUnit against sqlite `:memory:` with array cache/session and a
sync queue — pinned in `phpunit.xml`, so no MySQL or Redis server is needed to
run them.

---

## Build order

The platform is built in phases; see
`Claude-Code-Prompt-Series-PhotoChallenge.md`.

| Phase | Scope                                 | Status |
| ----- | ------------------------------------- | ------ |
| 0     | Foundation & standards                | ✅     |
| 1     | Auth & user system                    | ✅     |
| 2     | Admin panel core                      | ✅     |
| 3     | Daily photo upload & points engine    | ✅     |
| 4     | Leaderboard                           | ✅     |
| 5     | Exhibition / event system             | ✅     |
| 6     | Judging panel                         | ✅     |
| 7     | Exhibition gallery & archive          | ✅     |
| 8     | Community features                    | ✅     |
| 9     | Notifications                         |        |
| 10    | Monetization & ads manager            |        |
| 11    | Search & query performance            |        |
| 12    | Scalability & infrastructure (Docker) |        |
| 13    | Security hardening                    |        |
| 14    | API layer for the Flutter app         |        |
| 15    | Flutter mobile app                    |        |
| 16    | Testing & QA                          |        |
| 17    | Deployment & launch                   |        |
