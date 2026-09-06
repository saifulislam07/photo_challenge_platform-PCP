# Staging regression checklist

Run before every production deploy that touches more than one file.

Most of this is already automated — `MemberJourneyTest` walks the whole member
path in the suite. **What is on this list is what the suite cannot see**: real
image processing, real mail, real queues, real browsers. A green suite and a
broken staging environment is an ordinary combination, and it is usually one of
these.

---

## Before you start

- [ ] Staging is running the commit you are about to deploy
- [ ] `php artisan migrate --force` ran without error
- [ ] Horizon is running (`/horizon` shows active supervisors, not just the UI)
- [ ] The scheduler is running (`php artisan schedule:list` shows next-due times in the future)
- [ ] `MEDIA_DISK=s3` and a photograph uploaded on staging is reachable at its CDN URL

---

## The member path

The suite covers each of these. Do them by hand anyway, because the suite fakes
the storage disk, the mailer and the queue — which is exactly where these break.

- [ ] Register. **The verification mail actually arrives**, and its link works
- [ ] Uploading before verifying is refused
- [ ] Upload today's photograph. **The conversions appear** — thumbnail and
      medium, not just the original. This is the one the suite cannot check,
      because it fakes the disk
- [ ] The dashboard shows the upload, the points, and a streak of 1
- [ ] The photograph appears on `/feed` with the right photographer
- [ ] The leaderboard shows the member. **Reload twice** — the second should be
      the cached read
- [ ] Try to upload a second time today: refused, with a message rather than an error
- [ ] Enter an exhibition, edit the draft, submit it
- [ ] Exceed the draft limit: refused, with the count in the message
- [ ] Like, comment, follow, vote. Each survives a reload
- [ ] Turn off "show my daily photographs" — **the existing ones disappear from
      the feed too**, not only new ones

## The admin path

- [ ] `/admin` sign-in does **not** sign you into the public site, and vice versa
- [ ] 2FA challenge on the admin login
- [ ] Create a challenge period with a theme; it appears on the public challenge page
- [ ] Create an exhibition, add criteria, publish it
- [ ] Score a submission as a judge; the judging screen shows the running average
- [ ] Run the selection. The bonus lands, the badge fires, **the mail arrives**
- [ ] Upload a logo and a favicon on Settings → General; both appear on the
      **public** site after a hard refresh
- [ ] Create an ad slot; it renders. Subscribe; **it stops rendering**

## Money

Nothing here is faked in the suite. All of it is faked *by* the suite.

- [ ] A real bKash sandbox purchase completes and activates the subscription
- [ ] A **declined** payment leaves the member unsubscribed and says why
- [ ] Reloading the callback URL does not extend the membership twice
- [ ] Cancelling keeps the benefits until the end date
- [ ] The extra draft allowance actually applies in an exhibition

## Notifications

- [ ] `notifications:daily-reminder` sends to somebody who has not uploaded, and
      **not** to somebody who has
- [ ] The bell shows the unread count and the dropdown lists them
- [ ] Turning a type off in settings stops it arriving
- [ ] The unsubscribe line in a reminder mail leads somewhere real

## The API

- [ ] Register and log in from a real client (curl is fine); the token works
- [ ] Upload over the API; the photograph appears on the web feed
- [ ] Logging out revokes only that token — a second device stays signed in
- [ ] An expired or wrong token returns 401 with `code: unauthenticated`, **not
      a redirect to an HTML login page**

## Responsive and accessibility

Checked by hand because no automated test in this repository covers rendering.

- [ ] 360px wide (a small Android phone): no horizontal scrolling on the front
      page, the feed, the gallery or the leaderboard
- [ ] The gallery grid is one column on a phone, three on a desktop
- [ ] Tab through the front page: every interactive element takes focus and
      **shows a visible ring**
- [ ] Open the lightbox with the keyboard, page with the arrows, close with
      Escape — focus returns to the photograph you opened
- [ ] `Ctrl`/`⌘` + `K` opens the search palette and focus lands in the field
- [ ] Every image has meaningful `alt` text (23 of 23 at the last audit)
- [ ] Every icon-only button has an `aria-label` (fixed in Phase 16 — the
      header's menu, search, account and external-link buttons had none; a
      tooltip is not an accessible name, and never appears for a keyboard or
      touch user at all)
- [ ] Dark mode: no unreadable text, particularly over photographs
- [ ] `prefers-reduced-motion` — the countdown and the level bar stop animating

## Error paths

- [ ] A 404 renders the branded page with three ways out
- [ ] A 419 (leave a form open, clear cookies, submit) redirects back rather
      than showing a token-mismatch page
- [ ] A 500 in production shows the branded page, **not** a stack trace
- [ ] `/up` returns 200 without a session

---

## What is still not covered anywhere

Said plainly rather than implied:

- **No browser automation.** There is no Dusk or Playwright suite; everything
  above the Inertia props is checked by a person
- **The load tests have never been run.** See [tests/Load/README.md](../tests/Load/README.md)
- **No accessibility audit tool** in CI — axe or Lighthouse would catch
  contrast and landmark problems that reading the markup does not
- **No coverage number.** This machine has neither xdebug nor pcov, so no
  figure has been measured and none is quoted
