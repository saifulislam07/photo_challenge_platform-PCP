# API versioning

## The endpoints

Base: `/api/v1`. Bearer token in `Authorization: Bearer <token>` — never a
session cookie; see `config/sanctum.php`, where the stateful domain list is
deliberately empty.

| Method | Path | Auth | What it does |
| --- | --- | --- | --- |
| POST | `/auth/register` | — | Creates an account, returns a token. Sends the verification mail |
| POST | `/auth/login` | — | Returns a token for a named device |
| POST | `/auth/forgot-password` | — | Sends a reset link |
| POST | `/auth/logout` | token | Revokes **only** the calling token |
| GET | `/profile` | token | The member's own record |
| PATCH | `/profile` | token | Name, bio, daily-photo visibility |
| POST | `/profile/avatar` | token | Replaces the avatar |
| GET | `/challenge/today` | token + verified | Window, today's upload, standing |
| POST | `/challenge` | token + verified | The daily photograph |
| GET | `/points` | token + verified | The ledger, paginated |
| GET | `/leaderboard` | — | All-time or `?month=YYYY-MM`; own rank pinned when authenticated |
| GET | `/exhibitions` | — | The archive |
| GET | `/exhibitions/{slug}` | — | One brief |
| GET | `/exhibitions/{slug}/gallery` | — | Selected work, ranked, Judges' Choice marked |
| GET | `/exhibitions/{slug}/submissions` | token + verified | The member's own entries, and how many drafts remain |
| POST | `/exhibitions/{slug}/submissions` | token + verified | Start a draft |
| POST | `/exhibitions/{slug}/submissions/{id}` | token + verified | Edit a draft |
| POST | `/exhibitions/{slug}/submissions/{id}/submit` | token + verified | Hand it in |
| DELETE | `/exhibitions/{slug}/submissions/{id}` | token + verified | Discard a draft |
| GET | `/notifications` | token | Paginated, `?type=` filter, unread count in meta |
| POST | `/notifications/{id}/read` | token | Mark one read |
| POST | `/notifications/read-all` | token | Mark all read |

`POST` for the draft edit rather than `PATCH`: it carries a file, and multipart
bodies do not survive `PATCH` in every HTTP client — including Flutter's.

## Conventions

**snake_case**, matching the Inertia payloads the web front end already
consumes. One vocabulary across both clients beats matching each language's
local habit.

**Timestamps are ISO 8601 with an offset** (`2026-09-06T14:32:00+06:00`), never
Unix seconds and never a naked local time.

**Images come as an object**, not a URL:

```json
"photo": { "thumbnail": "...", "medium": "...", "original": "..." }
```

A list wants the thumbnail, a detail screen wants medium, and only a full-screen
view should pull the original. One URL makes that decision for the client, and
usually makes it wrong.

**`description_html` is named for what it is.** A field called `description`
that turns out to be markup is how a client ends up printing tags to a user.

**Notification `url` is a web URL, not a deep link.** The client maps it to its
own route. Inventing a scheme here would tie the API to one app's navigation.

## The error shape

One shape everywhere, so a client writes one handler:

```json
{
  "message": "The given data was invalid.",
  "code": "validation_failed",
  "errors": { "photo": ["Your photo needs to be at least 800×800 pixels."] }
}
```

`errors` appears **only** on a 422, so its presence is the signal — a client
need not check the status twice.

**Branch on `code`, never on `message`.** The message is written for a person
and may be translated; a client switching on it breaks the day somebody sets a
different locale. The codes are `unauthenticated`, `forbidden`, `not_found`,
`validation_failed`, `rate_limited`, `session_expired`, `server_error`, `error`
— deliberately coarse, because a code is for deciding what to *do*, and a code
per failure mode would be a second vocabulary to keep in step with the first.

## When v2 happens

Every route already lives under a version prefix, so v2 is an added directory
rather than a migration. A test asserts that: `test_every_api_route_is_versioned`
fails if anything is registered outside one.

### What needs a new version

Only a change that breaks a client that is already shipped:

- Removing a field, or renaming one
- Narrowing a type (`string` to `int`), or making a nullable field non-null
- Changing what a status code means for an endpoint
- Making an optional request field required

### What does not

- **Adding** a field to a response. Clients ignore what they do not read
- Adding an endpoint
- Adding an **optional** request field
- Fixing a bug where the response disagreed with the documentation

That list is the whole discipline. A field added to v1 today reaches every
installed app without an update, which is the reason to add rather than
restructure wherever there is a choice.

### The shape of a v2

```
app/Http/Controllers/Api/V2/…     new controllers
app/Http/Resources/V2/…           new resources
routes/api.php                    a second prefix group
```

**Copied, not extended.** A V2 resource inheriting from V1 means a change to V1
silently changes V2, which is the exact coupling versioning exists to break.
The duplication is the point.

Services are **not** duplicated. `DailyUploadService`, `JudgingService`,
`ExhibitionSubmissionService` and the rest are shared by both versions and by
the web application — the rules are the same for everybody, and the version
only decides how they are *described*.

### Retiring v1

1. Announce a date, and send it through the notification system rather than
   only writing it down.
2. Log v1 usage per token, so the answer to "is anybody still on it" is a
   number rather than a guess.
3. Return `Sunset` and `Deprecation` headers from v1 for the whole notice
   period.
4. Remove it only once the number is zero, or the date has passed and the
   remaining clients have been told individually.

An old mobile client cannot be forced to update. A version removed while
somebody is still on it does not degrade — it stops working entirely, on a
phone whose owner did nothing wrong.

## Not built yet

- **Push notifications.** `NotificationSettings` has no push channel; Phase 15
  adds FCM. The in-app list is the only mobile channel today.
- **Refresh tokens.** Sanctum tokens do not expire by default. Before launch,
  set `SANCTUM_TOKEN_EXPIRATION` and give the client a way to re-authenticate
  that is not "log in again".
- **Scribe.** Documentation is this file. Scribe would generate it from the
  code, which is better, and is worth doing when the endpoint list stops
  moving.
