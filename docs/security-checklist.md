# Security checklist

Status as of Phase 13. **Done** means there is a test asserting it, not that
somebody looked once — the test file is named for each item so a claim here can
be checked against code rather than trusted.

---

## Done

| Item | Where | Asserted by |
| --- | --- | --- |
| CSRF on every state-changing route | web group | `SecurityHeadersTest` |
| Nothing excused from CSRF | `PreventRequestForgery::$except` is empty | `SecurityHeadersTest` |
| `X-Content-Type-Options: nosniff` | `SecurityHeaders` | `SecurityHeadersTest` |
| `X-Frame-Options: SAMEORIGIN` | `SecurityHeaders` | `SecurityHeadersTest` |
| `Referrer-Policy` | `SecurityHeaders` | `SecurityHeadersTest` |
| `Permissions-Policy` | `SecurityHeaders` | — |
| HSTS over HTTPS only | `SecurityHeaders` | `SecurityHeadersTest` |
| Content-Security-Policy | `SecurityHeaders` | `SecurityHeadersTest` |
| MIME checked by content, not extension | `mimetypes:` rules | `DailyUploadTest` |
| Uploads re-encoded, payloads discarded | `SanitisedUpload` | `UploadSanitisingTest` |
| EXIF (including GPS) stripped | `SanitisedUpload` | `UploadSanitisingTest` |
| Hostile filenames neutralised | `SanitisedUpload` | `UploadSanitisingTest` |
| Upload size and dimension limits | form requests | `DailyUploadTest` |
| Rate limits on every public write | `AppServiceProvider`, `FortifyServiceProvider` | `RateLimitCoverageTest` |
| Password endpoints rate limited | `FortifyServiceProvider` | `RateLimitCoverageTest` |
| `trustProxies` configured | `bootstrap/app.php` | — |
| Payment callbacks verified server-side | `BkashGateway::verify()` | `SubscriptionTest` |
| Replayed payment callbacks are idempotent | unique `(gateway, reference)` | `SubscriptionTest` |
| Admin guard isolation | `SetAdminGuard` | `AdminGuardIsolationTest` |
| 2FA + passkeys | Fortify | `TwoFactor*`, `Passkey*` |
| No secret defaults in config | `SUPER_ADMIN_PASSWORD`, `services.bkash` | `SuperAdminSeederTest` |
| Dependency advisories fail the build | `composer audit`, `npm audit` in CI | CI |
| Off-site backups | `applyRuntimeBackupConfig()` | `Backup*Test` |
| Backup failure alerts every admin | `BackupEventSubscriber` | `Backup*Test` |
| Private disk not publicly readable | `filesystems.local` | `StatelessTest` |
| Search never matches on email | `User::toSearchableArray()` | `SearchTest` |
| Suspended/unverified accounts unsearchable | `shouldBeSearchable()` | `SearchTest` |
| Open-redirect check on ad click-through | `AdController::click()` | `AdSlotTest` |
| Ad destinations restricted to http(s) | `AdSlotRequest` | `AdvertisingAdminTest` |

---

## Known compromises

Stated rather than hidden, because a checklist that only lists wins is not a
checklist.

**`script-src 'unsafe-inline' 'unsafe-eval'`.** Inertia serialises page props
into an inline attribute, and AdSense evaluates its own code. Removing these
means moving to nonces *and* dropping ad networks — a product decision, not a
configuration one. The rest of the policy is tight: `frame-ancestors`,
`form-action` and `base-uri` are all `'self'`.

**`img-src https:` is open.** Media may be served from whatever CDN an admin
configures, and pinning a host here would break the day `AWS_URL` is set.

**`trustProxies(at: '*')`.** Correct only because the app is never reachable
except through the load balancer. Expose it directly and a spoofed
`X-Forwarded-For` defeats every IP-keyed rate limit.

**CSRF cannot be tested end to end.** The middleware disables itself when the
app is in the testing environment, so a request without a token is *accepted*
in the suite and refused in production. The tests therefore assert that every
state-changing route is in the group and that the group still contains the
middleware — which is the failure that actually happens, a route registered
outside the group.

---

## Not done

| Item | Why not |
| --- | --- |
| Admin login IP allow-list | Phase 13 listed it as optional. A locked-out admin on a changed IP is a worse day than the attack it prevents; alerting is the better shape and needs the notification work from Phase 9 pointed at admins |
| Secrets in a managed store | Recommendation below; nothing to implement until a host is chosen |
| CSP nonces | Requires dropping ad networks first |
| Subresource integrity | No third-party scripts are loaded from a CDN today |
| Penetration test | Phase 16 |

---

## Secrets in production

`.env` is not in version control and never should be. Beyond that, in
descending order of preference:

1. **The host's own secret manager** — Fly, Render, Forge and Vapor all inject
   environment variables from an encrypted store. Nothing is on disk, and
   rotation does not need a deploy.
2. **`php artisan env:encrypt`** — commits `.env.encrypted` and keeps
   `LARAVEL_ENV_ENCRYPTION_KEY` in the host's environment. One secret to
   protect instead of twenty.
3. **A file with `0600` permissions owned by the deploy user** — the floor,
   not a target.

Whichever is used, the **rotation list** matters more than the storage:
`APP_KEY`, `DB_PASSWORD`, the bKash credentials, `AWS_SECRET_ACCESS_KEY`,
`MEILISEARCH_KEY`, and `SUPER_ADMIN_PASSWORD` if it was ever set. Rotating
`APP_KEY` invalidates every session and every encrypted column — schedule it
rather than discovering that during an incident.

A leaked secret in git history is not fixed by a later commit removing it. The
history keeps it, and so does every clone: rotate the credential, then worry
about the history.
