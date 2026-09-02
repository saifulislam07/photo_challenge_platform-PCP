# Claude Code Prompt Series — ফটো চ্যালেঞ্জ প্ল্যাটফর্ম

**ব্যবহারবিধি:** VS Code-এ Claude Code ওপেন করে প্রতিটা ফেজের প্রম্পট আলাদাভাবে, ক্রমানুসারে পেস্ট করুন। প্রতিটা ফেজ শেষে টেস্ট করে, কমিট করে তারপর পরের ফেজে যান। প্রতিটা প্রম্পটের শুরুতে প্রজেক্ট কনটেক্সট রিমাইন্ডার আছে যাতে আলাদা সেশনেও কাজ করে।

**গুরুত্বপূর্ণ:** আমার এডমিনের কিছু কাজ করা আছে, সেগুলো রিভিউ করে নিবে। যদি কিছু আপডেট করার থাকে তাহলে করে নিবে।

---

## Phase 0 — Project Foundation & Standards Setup

```
আমরা একটা ফটোগ্রাফি কমিউনিটি প্ল্যাটফর্ম বানাচ্ছি — Laravel 12/13 ব্যবহার করে।
ইউজাররা ফ্রি রেজিস্ট্রেশন করে প্রতিদিন একটা ছবি আপলোড করবে, পয়েন্ট পাবে, লিডারবোর্ডে
প্রতিযোগিতা করবে, এবং মাসিক এক্সিভিশনে অংশ নেবে। পরে একটা Vue 3 + Inertia.js পাবলিক
সাইট এবং Flutter মোবাইল অ্যাপও যুক্ত হবে।

এই ফেজে শুধু ফাউন্ডেশন সেটআপ করবো:

1. Laravel 12/13 ফ্রেশ ইনস্টল করো।
2. `.env.example` এ local/staging/production এর জন্য প্রয়োজনীয় সব ভ্যারিয়েবল যোগ করো
   (DB, REDIS_*, MAIL_*, FILESYSTEM_DISK, QUEUE_CONNECTION=redis, SESSION_DRIVER=redis,
   CACHE_STORE=redis)।
3. Laravel Octane ইনস্টল করো, Swoole ড্রাইভার হিসেবে কনফিগার করো। `octane:start` কমান্ড
   কাজ করছে কিনা ভেরিফাই করো।
4. Redis কনফিগার করো — cache, session, queue তিনটার জন্যই আলাদা DB index ব্যবহার করে
   (যেমন DB 0 = cache, DB 1 = session, DB 2 = queue)।
5. Laravel Horizon ইনস্টল করো, বেসিক supervisor কনফিগারেশন সেট করো, `/horizon` ড্যাশবোর্ড
   অ্যাক্সেসযোগ্য কিনা চেক করো (গার্ডেড, শুধু admin অ্যাক্সেস পাবে — এখন শুধু route protect
   করে রাখো, auth Phase 1-এ আসবে)।
6. এই Spatie প্যাকেজ ইনস্টল ও কনফিগার করো: laravel-permission, laravel-medialibrary,
   laravel-activitylog, laravel-backup, laravel-sluggable। মাইগ্রেশন রান করো।
7. Laravel Pint ও Larastan (level 5) ইনস্টল করো, `composer.json`-এ script হিসেবে যোগ করো
   (`composer lint`, `composer analyse`)।
8. `.github/workflows/ci.yml` বানাও — push/PR এ lint + test রান করবে (এখনো deploy স্টেপ
   বাদ দাও)।
9. ফোল্ডার স্ট্রাকচার কনভেনশন সেট করো:
   - `app/Services/`, `app/Repositories/`, `app/DTOs/` (খালি রাখো, পরে ব্যবহার হবে)
   - Admin মডিউলের জন্য `app/Admin/` সাবফোল্ডার কনভেনশন ডকুমেন্ট করো (README এ)
10. আমার একটা কাস্টম এডমিন থিম আছে ([আপনার এডমিন থিমের নাম/প্যাকেজ পাথ])। এটাকে
    Composer লোকাল প্যাকেজ হিসেবে বা `resources/views/vendor/admin/` এ কপি করে
    `admin::` Blade namespace-এ রেজিস্টার করো (ServiceProvider এ
    `loadViewsFrom(resource_path('views/vendor/admin'), 'admin')`)। থিমের বেস
    লেআউট (`admin::layouts.app`) দিয়ে একটা প্লেসহোল্ডার ড্যাশবোর্ড পেজ
    (`/admin/dashboard`, এখনো auth ছাড়া) রেন্ডার করে দেখাও যে থিম ঠিকমতো লোড হচ্ছে।
11. README.md এ পুরো সেটআপ প্রসেস, ফোল্ডার কনভেনশন, এবং লোকাল ডেভেলপমেন্ট রান করার
    নির্দেশনা লিখে রাখো।

শেষে একটা ছোট চেকলিস্ট দাও যেটা কনফার্ম করে সব ঠিকমতো কাজ করছে (Octane রান হচ্ছে,
Horizon ড্যাশবোর্ড লোড হচ্ছে, admin থিম রেন্ডার হচ্ছে, CI পাস করছে)।
```

---

## Phase 1 — Auth & User System

```
প্রজেক্ট কনটেক্সট: ফটো চ্যালেঞ্জ প্ল্যাটফর্ম, Laravel 12/13 + Octane + Redis + Horizon +
Spatie প্যাকেজ ইতিমধ্যে সেটআপ করা আছে (Phase 0)। এখন Auth সিস্টেম বানাবো।

1. পাবলিক ইউজার রেজিস্ট্রেশন (নাম, ইমেইল, পাসওয়ার্ড) — ইমেইল ভেরিফিকেশন বাধ্যতামূলক
   (Laravel Breeze/Fortify-এর প্যাটার্ন অনুসরণ করে নিজে বিল্ড করো, প্যাকেজ ইনস্টল না
   করে হালকা রাখো)।
2. লগইন/লগআউট, "Forgot Password" ফ্লো (ইমেইলে রিসেট লিংক)।
3. `User` মডেলে প্রোফাইল ফিল্ড যোগ করো: bio, profile_photo (MediaLibrary কালেকশন
   `avatar` দিয়ে)।
4. দুইটা আলাদা Guard সেটআপ করো: `web` (পাবলিক ইউজার) এবং `admin` (এডমিন প্যানেল)।
   আলাদা লগইন রুট/কন্ট্রোলার।
5. Spatie Permission দিয়ে রোল তৈরি করো: `super-admin`, `admin`, `judge`, `user`।
   একটা সিডার বানাও যেটা এই রোলগুলো তৈরি করে এবং একটা ডিফল্ট super-admin ইউজার সিড করে।
6. Admin গার্ডের লগইনে 2FA যোগ করো (google2fa-laravel প্যাকেজ) — QR কোড সেটআপ +
   ভেরিফিকেশন ফ্লো।
7. রেজিস্ট্রেশন ও লগইন এন্ডপয়েন্টে রেট লিমিটিং যোগ করো (throttle middleware,
   ৫ অ্যাটেম্পট/মিনিট)।
8. Pest/PHPUnit ফিচার টেস্ট লেখো: registration flow, login flow, admin 2FA flow,
   role assignment।

শেষে টেস্ট রান করে দেখাও সব পাস করছে কিনা।
```

---

## Phase 2 — Admin Panel Core (কাস্টম থিম দিয়ে)

```
প্রজেক্ট কনটেক্সট: Auth সিস্টেম রেডি (Phase 1), Guard/রোল সেটআপ আছে। আমার কাস্টম
এডমিন থিম `admin::` namespace এ রেজিস্টার করা আছে (Phase 0)।

1. আমার থিমের লেআউট ব্যবহার করে পূর্ণাঙ্গ এডমিন শেল বানাও: সাইডবার, হেডার, ব্রেডক্রাম্ব,
   ফ্ল্যাশ মেসেজ কম্পোনেন্ট।
2. পারমিশন-ভিত্তিক ডায়নামিক মেনু বানাও — মেনু কনফিগারেশন একটা আলাদা array/config ফাইলে
   রাখো যাতে পরের ফেজে নতুন মেনু আইটেম যোগ করা সহজ হয়। রোল অনুযায়ী মেনু আইটেম
   শো/হাইড করো (Spatie can() চেক দিয়ে)।
3. Spatie ActivityLog এর জন্য একটা ভিউয়ার পেজ বানাও (`/admin/activity-logs`) —
   filterable by user, date, action টাইপ। আমার থিমের DataTable কম্পোনেন্ট ব্যবহার করো
   (যদি থিমে থাকে; না থাকলে জানাও কী আছে)।
4. Settings মডিউল বানাও: `settings` টেবিল (key-value), সাইট নাম/লোগো/ডিফল্ট পয়েন্ট
   ভ্যালুর জন্য একটা সেটিংস ফর্ম পেজ। `Setting::get('key', $default)` হেল্পার/ফ্যাসাড
   বানাও যাতে যেকোনো জায়গা থেকে সহজে অ্যাক্সেস করা যায়।
5. এডমিন ইউজার ম্যানেজমেন্ট: CRUD পেজ (লিস্ট আমার থিমের DataTable দিয়ে, ফর্ম আমার
   থিমের ফর্ম কম্পোনেন্ট দিয়ে) + রোল অ্যাসাইনমেন্ট।
6. `App\Admin\` সাবফোল্ডার কনভেনশন অনুসরণ করে সব admin controller/request/resource
   organize করো।
7. ফিচার টেস্ট: মেনু পারমিশন চেক, settings আপডেট, ইউজার CRUD।

শেষে স্ক্রিনশট বর্ণনা করো (কী কী পেজ বানানো হলো) এবং কনফার্ম করো থিমের সব কম্পোনেন্ট
ঠিকমতো কাজ করছে।
```

---

## Phase 3 — Daily Photo Upload & Points Engine

```
প্রজেক্ট কনটেক্সট: Auth + Admin Panel Core রেডি। এখন কোর ফিচার — ডেইলি ছবি আপলোড ও
পয়েন্ট সিস্টেম বানাবো।

1. `PhotoUpload` মডেল/মাইগ্রেশন: user_id, image (MediaLibrary কালেকশন `daily_photos`),
   caption (nullable), uploaded_at, status (pending/approved/rejected — ভবিষ্যতে
   moderation দরকার হলে)।
2. ইমেজ আপলোড ফর্ম (রুট কন্ট্রোলার, এখনো ব্লেড ভিউ দিয়ে সিম্পল রাখো — Phase পরে Vue
   দিয়ে রিপ্লেস হবে) — ভ্যালিডেশন: ম্যাক্স সাইজ, allowed mime types (jpg/png/webp),
   ন্যূনতম রেজোলিউশন।
3. ইমেজ প্রসেসিং একটা queued job এ করো (`ProcessPhotoUpload`) — MediaLibrary
   conversions ব্যবহার করে resize + compress (thumbnail + medium + original ৩ সাইজ)।
4. `PointCalculationService` বানাও:
   - আপলোড হলে পয়েন্ট যোগ (ডিফল্ট ১০, Settings থেকে কনফিগারযোগ্য)
   - `PointsLog` মডেল/টেবিল: user_id, points (+/-), reason, related_type/related_id
     (polymorphic, যাতে upload/exhibition selection ইত্যাদি সব ট্রেস করা যায়), created_at
5. ডেইলি মিসড-আপলোড চেকের জন্য একটা Artisan command বানাও
   (`points:deduct-missed-uploads`) — যাদের আজকের ক্যালেন্ডার উইন্ডোতে upload নেই তাদের
   পয়েন্ট কাটো (ডিফল্ট ৫, কনফিগারযোগ্য), PointsLog এ এন্ট্রি দাও। Laravel Scheduler-এ
   প্রতিদিন রাত ১১:৫৯ এ রান করার জন্য শিডিউল করো, queue তে dispatch করো (sync না)।
6. `UploadCalendar` মডেল বানাও — এডমিন এখানে সেট করবে কোন তারিখ থেকে কোন তারিখ
   পর্যন্ত upload window active, এবং সেই পিরিয়ডের পয়েন্ট ভ্যালু (upload +পয়েন্ট, miss
   -পয়েন্ট)। এডমিন প্যানেলে CRUD পেজ বানাও (আমার থিমের ফর্ম/ডেট-পিকার কম্পোনেন্ট দিয়ে)।
7. ইউজার প্রোফাইলে/ড্যাশবোর্ডে পয়েন্ট হিস্ট্রি (PointsLog) দেখানোর পেজ বানাও।
8. ফিচার টেস্ট: successful upload + point credit, missed day + point deduction command,
   calendar window enforcement (window বাইরে upload block হচ্ছে)।

শেষে PointsLog এর কয়েকটা স্যাম্পল এন্ট্রি দেখাও যাতে বোঝা যায় hisab ঠিক আছে।
```

---

## Phase 4 — Leaderboard System

```
প্রজেক্ট কনটেক্সট: Points Engine রেডি (Phase 3), PointsLog টেবিলে ডেটা জমা হচ্ছে।

1. `LeaderboardService` বানাও: monthly (নির্দিষ্ট মাসের পয়েন্ট সাম) ও all-time
   (মোট পয়েন্ট) — দুই ধরনের কুয়েরি মেথড।
2. Redis cache যোগ করো — key প্যাটার্ন `leaderboard:monthly:{YYYY-MM}` ও
   `leaderboard:all-time`। TTL সেট করো (যেমন ৫ মিনিট), অথবা PointsLog এ নতুন এন্ট্রি
   তৈরি হলে event listener দিয়ে সংশ্লিষ্ট cache invalidate করো (event-driven approach
   প্রেফার করো stale data এড়াতে)।
3. পাবলিক লিডারবোর্ড পেজ (এখনো ব্লেড দিয়ে, পরে Vue তে যাবে) — pagination
   (২৫/পেজ), লগইন করা থাকলে নিজের র‍্যাংক আলাদাভাবে হাইলাইট/pin করে দেখাও এমনকি
   pagination এর বাইরে থাকলেও।
4. মান্থলি/অল-টাইম টগল UI যোগ করো, এবং মাস সিলেক্টর (আগের মাসগুলোও দেখা যাবে)।
5. এডমিন সাইডে একটা "Recalculate Leaderboard" বাটন/টুল বানাও যেটা cache flush করে
   fresh রিক্যালকুলেট করে (edge case ফিক্সের জন্য ম্যানুয়াল override)।
6. ফিচার টেস্ট: cache hit/miss বিহেভিয়ার, র‍্যাংক ক্যালকুলেশন সঠিকতা (tie-breaking
   rule ও ডিফাইন করো — যেমন সমান পয়েন্টে যে আগে পৌঁছেছে সে উপরে)।

শেষে কনফার্ম করো লিডারবোর্ড পেজ লোড টাইম কেমন (cache থেকে সার্ভ হচ্ছে কিনা যাচাই করার
জন্য একটা সিম্পল বেঞ্চমার্ক/timing log দেখাও)।
```

---

## Phase 5 — Exhibition / Event System

```
প্রজেক্ট কনটেক্সট: Points + Leaderboard রেডি। এখন মাসিক এক্সিভিশন সিস্টেম বানাবো।

1. `Exhibition` মডেল: title, theme, description (rich text), cover_image
   (MediaLibrary), submission_start_at, submission_end_at, status
   (draft/upcoming/active/closed), max_drafts_per_user (nullable — না থাকলে Settings
   থেকে গ্লোবাল ডিফল্ট নেয়া হবে)।
2. এডমিন প্যানেলে Exhibition CRUD (আমার থিমের rich text editor + image upload
   কম্পোনেন্ট + date-range picker ব্যবহার করো)।
3. `ExhibitionSubmission` মডেল: exhibition_id, user_id, photo_upload_id (বা আলাদা
   ইমেজ, ডিজাইন ডিসিশন — আমার মনে হয় আলাদা ইমেজ আপলোড হওয়া উচিত যেহেতু এটা
   curated সাবমিশন, daily upload না; দুটো আলাদা রাখো), caption, status
   (draft/submitted).
4. ড্রাফট সিস্টেম: ইউজার সাবমিশন "draft" স্ট্যাটাসে সেভ করতে পারবে, চূড়ান্তভাবে
   "submit" করার আগ পর্যন্ত এডিট করতে পারবে। `max_drafts_per_user` লিমিট enforce
   করো (ভ্যালিডেশন রুল/সার্ভিস মেথডে)।
5. সাবমিশন উইন্ডো enforce করো — `submission_start_at`/`submission_end_at` এর বাইরে
   সাবমিট/এডিট ব্লক (মিডলওয়্যার বা ফর্ম রিকোয়েস্ট লেভেলে)।
6. পাবলিক এক্সিভিশন পেজ — active exhibition এর ডিটেইল, থিম, কভার, সাবমিশন ফর্ম
   (যদি window active থাকে)।
7. ফিচার টেস্ট: draft limit enforcement, submission window enforcement, submit
   flow।

শেষে এক্সিভিশন লাইফসাইকেল (draft → upcoming → active → closed) কীভাবে স্ট্যাটাস
ট্রানজিশন হয় তার একটা সংক্ষিপ্ত ব্যাখ্যা দাও।
```

---

## Phase 6 — Judging Panel

```
প্রজেক্ট কনটেক্সট: Exhibition সিস্টেম রেডি, সাবমিশন জমা হচ্ছে। এখন জাজিং বানাবো।

1. `judge` রোলধারীদের জন্য একটা সীমিত এডমিন ভিউ বানাও (একই থিম, কিন্তু মেনুতে শুধু
   জাজিং-সম্পর্কিত আইটেম দেখাবে — Phase 2 এর permission-based মেনু কনফিগ ব্যবহার
   করে)।
2. `JudgingCriteria` মডেল: exhibition_id, name (যেমন "Composition", "Story",
   "Technical Quality"), max_score (যেমন ১০)। এডমিন এক্সিভিশন তৈরির সময় ক্রাইটেরিয়া
   ডিফাইন করতে পারবে।
3. `JudgeScore` মডেল: exhibition_submission_id, judge_id, criteria_id, score,
   comment (nullable)।
4. জাজিং UI — প্রতিটা সাবমিশনের জন্য জাজ প্রতিটা ক্রাইটেরিয়ায় স্কোর দেবে + optional
   কমেন্ট।
5. `JudgingService` বানাও — একটা সাবমিশনের গড় স্কোর ক্যালকুলেট করে (সব জাজের সব
   ক্রাইটেরিয়ার গড়, weighted হলে weight ও বিবেচনা করো যদি লাগে)।
6. সিলেকশন ওয়ার্কফ্লো: এডমিন এক্সিভিশনের জন্য কতগুলো সাবমিশন সিলেক্ট হবে সেই
   নিয়ম সেট করে (fixed number অথবা top N%), সিস্টেম গড় স্কোর অনুযায়ী rank করে
   টপ N সিলেক্ট করে। সিলেক্ট হলে একটা queued job dispatch হবে যেটা
   PointCalculationService দিয়ে +৫০ পয়েন্ট বোনাস দেবে ও PointsLog এ এন্ট্রি করবে।
7. ফিচার টেস্ট: multi-judge average calculation সঠিকতা, top-N selection logic,
   +50 point bonus trigger।

শেষে একটা উদাহরণ দিয়ে দেখাও ৩ জন জাজের স্কোর থেকে কীভাবে ফাইনাল rank ক্যালকুলেট
হচ্ছে।
```

---

## Phase 7 — Exhibition Gallery & Archive

```
প্রজেক্ট কনটেক্সট: জাজিং সিস্টেম রেডি, সিলেক্টেড সাবমিশন চিহ্নিত হচ্ছে।

1. পাবলিক এক্সিভিশন গ্যালারি পেজ — সিলেক্টেড সাবমিশনগুলো গ্রিড লেআউটে, প্রতিটাতে
   ফটোগ্রাফারের নাম, ক্যাপশন। Open Graph মেটা ট্যাগ যোগ করো (কভার ইমেজ, টাইটেল,
   ডেসক্রিপশন) যাতে সোশ্যাল মিডিয়ায় শেয়ার করলে ভালো প্রিভিউ দেখায়।
2. আর্কাইভ লিস্টিং পেজ (`/exhibitions`) — আগের সব closed exhibition এর লিস্ট,
   থাম্বনেইল কভারসহ, ক্লিক করলে সেই এক্সিভিশনের গ্যালারিতে যাবে।
3. "Judges' Choice" ফ্ল্যাগ (যা জাজিং স্কোর অনুযায়ী automatic) ও "People's Choice"
   ফ্ল্যাগের জন্য প্লেসহোল্ডার যোগ করো (আসল ভোটিং লজিক Phase 8 এ আসবে, এখন শুধু ডাটা
   স্ট্রাকচার/UI ব্যাজ রেডি রাখো)।
4. বাৎসরিক টপ পয়েন্টধারীদের পুরস্কার পেজ (`/awards/{year}`) — all-time leaderboard
   থেকে সেই বছরের টপ N ইউজার + তাদের পুরস্কার (এডমিন ম্যানুয়ালি এন্ট্রি করবে পুরস্কারের
   নাম/বিবরণ, একটা `YearlyAward` মডেল বানাও)।
5. ফিচার টেস্ট: গ্যালারি পেজে শুধু সিলেক্টেড সাবমিশন দেখানো হচ্ছে কিনা, আর্কাইভ
   অর্ডারিং (নতুন থেকে পুরাতন) ঠিক আছে কিনা।

শেষে কনফার্ম করো Open Graph ট্যাগ ঠিকমতো বসছে কিনা (একটা স্যাম্পল HTML head আউটপুট
দেখাও)।
```

---

## Phase 8 — Community Features

```
প্রজেক্ট কনটেক্সট: কোর প্ল্যাটফর্ম (upload, points, leaderboard, exhibition, judging)
সম্পূর্ণ কার্যকর। এখন এনগেজমেন্ট ফিচার যোগ করবো।

1. `StreakService` বানাও — ইউজারের consecutive দিন আপলোডের ট্র্যাকিং (current_streak,
   longest_streak ইউজার প্রোফাইলে বা আলাদা টেবিলে)। ৭ ও ৩০ দিনের থ্রেশহোল্ডে বোনাস
   পয়েন্ট (Settings থেকে কনফিগারযোগ্য) — Phase 3 এর PointCalculationService এর
   সাথে ইন্টিগ্রেট করো।
2. ব্যাজ/অ্যাচিভমেন্ট সিস্টেম — `Badge` মডেল (name, icon, criteria_description) ও
   `UserBadge` (pivot)। ইভেন্ট-লিসেনার প্যাটার্নে ট্রিগার করো (যেমন
   `PhotoUploaded` ইভেন্ট → লিসেনার চেক করে এটা প্রথম ছবি কিনা/১০০তম ছবি কিনা →
   badge award করে)। কমপক্ষে এই badge গুলো বানাও: First Upload, 100 Photos,
   First Exhibition Selection, 7-Day Streak, 30-Day Streak।
3. লেভেল/র‍্যাংক সিস্টেম — টোটাল পয়েন্ট অনুযায়ী calculated tier (Beginner →
   Amateur → Pro → Master), থ্রেশহোল্ড Settings এ কনফিগারযোগ্য। প্রোফাইল পেজে
   দেখাও।
4. লাইক/কমেন্ট — daily photo upload বা exhibition submission এ। Rate limiting
   যোগ করো (যেমন প্রতি ইউজার প্রতি মিনিটে সর্বোচ্চ N কমেন্ট, spam প্রতিরোধে)।
5. ফলো সিস্টেম — `user_follows` pivot টেবিল (follower_id, following_id)।
6. People's Choice ভোটিং — active exhibition এর সাবমিশনে পাবলিক ভোট (এক ইউজার
   এক সাবমিশনে একবারই ভোট দিতে পারবে), ভোট কাউন্ট অনুযায়ী "People's Choice" ব্যাজ
   এক্সিভিশন ক্লোজ হওয়ার পর অ্যাসাইন করো (Phase 7 এর প্লেসহোল্ডার এখন পূরণ করো)।
7. ফিচার টেস্ট: badge trigger logic, streak calculation (miss দিলে streak reset
   হচ্ছে কিনা), voting one-vote-per-user enforcement।

শেষে সব badge এর লিস্ট ও তাদের trigger condition একটা টেবিলে সামারাইজ করো।
```

---

## Phase 9 — Notification System

```
প্রজেক্ট কনটেক্সট: কমিউনিটি ফিচার রেডি। এখন নোটিফিকেশন সিস্টেম যোগ করবো।

1. Laravel Notification ক্লাস বানাও এই ইভেন্টগুলোর জন্য: DailyUploadReminder,
   ExhibitionOpened, ExhibitionClosingSoon, PointsUpdated, RankChanged,
   ExhibitionSelectionResult। প্রতিটা Mail + Database চ্যানেলে পাঠাবে (Push চ্যানেল
   এখন স্টাব রাখো, Phase 15 এ Flutter অ্যাপের সাথে FCM যোগ হবে)।
2. DailyUploadReminder এর জন্য একটা Artisan command + scheduler এন্ট্রি বানাও —
   প্রতিদিন সন্ধ্যায় (যেমন ৮টা) যাদের সেদিনের upload window তে upload নেই তাদের
   রিমাইন্ডার পাঠাও। queue তে dispatch করো, batch করে পাঠাও (বড় ইউজার বেসে
   একসাথে হাজার হাজার মেইল না পাঠিয়ে chunked/queued)।
3. Exhibition model এ observer/event যোগ করো যাতে status active হলে
   ExhibitionOpened নোটিফিকেশন সব ইউজারকে (বা opt-in ইউজারদের) যায়।
4. ইউজার প্রোফাইলে নোটিফিকেশন প্রেফারেন্স সেটিংস পেজ (কোন ধরনের নোটিফিকেশন চায়,
   ইমেইল/ইন-অ্যাপ টগল)।
5. In-app নোটিফিকেশন বেল/ড্রপডাউন UI বানাও (unread count সহ)।
6. ফিচার টেস্ট: প্রতিটা নোটিফিকেশন ঠিকমতো queue তে যাচ্ছে কিনা (Notification::fake()
   দিয়ে), reminder শুধু যাদের upload নেই তাদের যাচ্ছে কিনা।

শেষে কনফার্ম করো সব নোটিফিকেশন sync না, queue তেই dispatch হচ্ছে।
```

---

## Phase 10 — Monetization & Ads Manager

```
প্রজেক্ট কনটেক্সট: প্ল্যাটফর্মের কোর + কমিউনিটি ফিচার সম্পূর্ণ। এখন মনিটাইজেশন যোগ করবো।

1. `MembershipPlan` মডেল (name, price, duration, benefits JSON) ও `UserSubscription`
   (user_id, plan_id, starts_at, ends_at, status)।
2. পেমেন্ট গেটওয়ে ইন্টিগ্রেশন — bKash এবং/অথবা SSLCommerz (যেটা আগে করবো বলো, নাকি
   দুটোই)। পেমেন্ট verify করার জন্য সার্ভার-সাইড callback/webhook হ্যান্ডলার বানাও,
   কখনো ক্লায়েন্ট-সাইড থেকে সরাসরি "success" trust করো না।
3. প্রিমিয়াম বেনিফিট ইমপ্লিমেন্ট করো: বেশি max_drafts (Exhibition এর সাথে
   ইন্টিগ্রেট), profile customization flag, ad-free flag।
4. `Sponsor` মডিউল — ব্র্যান্ড পার্টনারশিপ ট্র্যাকিং (sponsor name, logo, exhibition
   sponsorship লিংক, contract period)।
5. **Ads Position Manager**: `AdSlot` মডেল — position (enum:
   home_top_banner, feed_inline, sidebar, leaderboard_page, gallery_page),
   type (adsense/direct_banner), is_active, ad_code বা (image + link + start_date +
   end_date for direct sponsor banner)।
6. এডমিন প্যানেলে Ad Slot CRUD — পজিশন সিলেক্ট করে on/off টগল, direct banner হলে
   ইমেজ/লিংক/মেয়াদ সেট করো।
7. Blade/Vue কম্পোনেন্ট বানাও (`<ad-slot position="home_top_banner" />`) যেটা active
   ad থাকলে রেন্ডার করে (AdSense কোড ইনজেক্ট করে অথবা direct banner ইমেজ দেখায়),
   না থাকলে কিছুই রেন্ডার করে না। ইমপ্রেশন কাউন্ট ট্র্যাক করো (view হলে counter
   বাড়াও, async/queued যাতে পেজ লোড স্লো না হয়)। ক্লিক ট্র্যাকিং redirect route দিয়ে
   করো।
8. Premium ইউজারদের জন্য ad slot কম্পোনেন্ট রেন্ডার স্কিপ করো (ad-free check)।
9. ফিচার টেস্ট: subscription activation, payment webhook handling (mocked),
   ad slot visibility toggle, premium ad-free behavior।

শেষে কনফার্ম করো পেমেন্ট callback সিকিউরলি ভেরিফাই হচ্ছে (signature/hash চেক)।
```

---

## Phase 11 — Search & Query Performance

```
প্রজেক্ট কনটেক্সট: সব ফিচার মডিউল রেডি। এখন পারফরম্যান্স অপ্টিমাইজেশনে ফোকাস করবো,
কারণ হিউজ ইউজার বেস টার্গেট।

1. Laravel Scout + Meilisearch (অথবা Typesense, যেটা তুমি প্রেফার করো বলো কেন)
   ইন্টিগ্রেট করো। User (নাম দিয়ে সার্চ) ও Exhibition (থিম/টাইটেল দিয়ে সার্চ)
   মডেলে Searchable trait যোগ করো।
2. পাবলিক সার্চ UI (ইউজার খোঁজা, এক্সিভিশন আর্কাইভ খোঁজা)।
3. Laravel Telescope (শুধু local/staging এ enable) দিয়ে N+1 কুয়েরি অডিট করো —
   বিশেষ করে leaderboard, gallery, notification listing পেজে। যেখানে N+1 পাও
   eager loading (`with()`) দিয়ে ফিক্স করো।
4. এই টেবিলগুলোতে ইনডেক্স রিভিউ ও যোগ করো: `photo_uploads` (user_id, uploaded_at
   কম্পোজিট), `points_log` (user_id, created_at কম্পোজিট), `exhibition_submissions`
   (exhibition_id, status)।
5. `points_log` টেবিলের জন্য পার্টিশনিং স্ট্র্যাটেজি ডকুমেন্ট করো (মাস অনুযায়ী
   পার্টিশন) — এখনই ইমপ্লিমেন্ট না করলেও, কবে/কীভাবে করা হবে সেটা একটা markdown
   নোট হিসেবে লিখে রাখো `docs/scaling-notes.md` এ।
6. একটা স্লো কুয়েরি লগ চালু করো (MySQL slow query log বা Laravel এর
   `DB::listen()` দিয়ে থ্রেশহোল্ডের উপরের কুয়েরি লগ করা)।

শেষে N+1 অডিটে কী কী পেজে সমস্যা পেয়েছিলে এবং কীভাবে ফিক্স করেছো তার একটা
সামারি দাও।
```

---

## Phase 12 — Scalability & Infrastructure

```
প্রজেক্ট কনটেক্সট: পারফরম্যান্স অপ্টিমাইজড। এখন ইনফ্রাস্ট্রাকচার লেভেলে স্কেল-রেডি
করবো।

1. S3-compatible object storage (DigitalOcean Spaces বা Cloudflare R2) কনফিগার
   করো `filesystems.php` এ, MediaLibrary কে এই ডিস্ক ব্যবহার করতে বলো (লোকাল
   ডিস্কের বদলে)। সব ইমেজ URL CDN এর মাধ্যমে সার্ভ হচ্ছে কিনা কনফার্ম করো।
2. পুরো অ্যাপ স্টেটলেস কিনা অডিট করো — কোথাও লোকাল ফাইল সিস্টেমে session/cache/
   temp ডেটা সেভ হচ্ছে কিনা চেক করো, সব Redis/S3 তে সরাও।
3. Database read/write connection সেপারেশনের জন্য কনফিগারেশন স্ট্রাকচার বানাও
   (`config/database.php` এ read/write connection array, এখন সিঙ্গেল DB পয়েন্ট
   করা থাকবে, ভবিষ্যতে replica যোগ করলে শুধু config পাল্টালেই হবে)।
4. Docker Compose ফাইল বানাও (যদি না থাকে) — app (Octane), Redis, MySQL,
   Horizon worker আলাদা সার্ভিস হিসেবে, যাতে একাধিক app instance সহজে স্পিন-আপ
   করা যায় লোড ব্যালেন্সারের পেছনে।
5. Horizon supervisor কনফিগারেশনে worker count/scaling স্ট্র্যাটেজি রিভিউ করো
   (auto-scaling balance strategy)।
6. সব পাবলিক API/upload এন্ডপয়েন্টে rate limiting রিভিউ করো — নিশ্চিত করো
   throttle middleware সব জায়গায় consistent।
7. একটা `docs/deployment-guide.md` লিখো — কীভাবে multiple app server এর পেছনে
   লোড ব্যালেন্সার সেটআপ করতে হবে, health check এন্ডপয়েন্ট (`/up`) কনফার্ম করো
   কাজ করছে।

শেষে কনফার্ম করো অ্যাপ কোনো single-point লোকাল স্টেট ছাড়া চলছে (stateless
ভেরিফিকেশন চেকলিস্ট দাও)।
```

---

## Phase 13 — Security Hardening

```
প্রজেক্ট কনটেক্সট: ইনফ্রাস্ট্রাকচার স্কেল-রেডি। এখন সিকিউরিটি হার্ডেনিং করবো।

1. সব ফর্মে CSRF টোকেন ঠিকমতো কাজ করছে কিনা অডিট করো।
2. ফাইল আপলোড সিকিউরিটি: MIME টাইপ ভেরিফিকেশন (extension না, actual file content
   চেক করে), ফাইল সাইজ লিমিট enforce, এবং আপলোড হওয়া ইমেজ re-encode করে সেভ করো
   (Intervention Image দিয়ে) — যাতে embedded malicious payload বাদ যায়।
3. API রেট লিমিটিং পুরোপুরি রিভিউ করো, বিশেষ করে upload ও auth এন্ডপয়েন্ট।
4. `.env` সিক্রেট ম্যানেজমেন্ট রিভিউ করো — production এ কীভাবে সিক্রেট ম্যানেজ হবে
   তার সুপারিশ দাও (যেমন hosting provider এর secret manager বা encrypted env)।
5. Spatie Backup কনফিগার করো — ডেইলি অটো DB + file ব্যাকআপ, off-site
   (S3/R2) এ পাঠানো, backup notification (fail হলে alert)।
6. Security headers যোগ করো (CSP, X-Frame-Options, HSTS, X-Content-Type-Options)
   — middleware দিয়ে।
7. `composer audit` CI পাইপলাইনে যোগ করো (dependency vulnerability scan)।
8. Admin panel এ IP-based access log/alert (অপশনাল — সন্দেহজনক লগইন attempt এ
   admin কে নোটিফাই করা)।

শেষে একটা সিকিউরিটি চেকলিস্ট দাও (item + status: done/pending)।
```

---

## Phase 14 — API Layer for Flutter App

```
প্রজেক্ট কনটেক্সট: ওয়েব প্ল্যাটফর্ম সম্পূর্ণ ও সিকিউর। এখন Flutter অ্যাপের জন্য API
লেয়ার বানাবো।

1. `routes/api.php` এ `api/v1/` prefix গ্রুপ বানাও, Sanctum token authentication
   সেটআপ করো (mobile app login → token issue)।
2. এই এন্ডপয়েন্টগুলো বানাও (আগের ফেজের Service ক্লাসগুলো reuse করো, লজিক ডুপ্লিকেট
   না করে):
   - Auth: register, login, logout, forgot-password
   - Profile: get/update profile, upload avatar
   - Daily Upload: upload photo, get today's status, get points history
   - Leaderboard: monthly/all-time, paginated
   - Exhibition: list active/archive, get detail, submit/draft, list my submissions
   - Notifications: list, mark-read
3. প্রতিটা রেসপন্সের জন্য Laravel API Resource ক্লাস বানাও (consistent JSON shape,
   snake_case বা camelCase — একটা কনভেনশন ঠিক করে সব জায়গায় consistent রাখো)।
4. এরর রেসপন্স ফরম্যাট স্ট্যান্ডার্ডাইজ করো (consistent error shape: message, errors,
   code)।
5. Scribe প্যাকেজ ইনস্টল করো, API ডকুমেন্টেশন অটো-জেনারেট করো (`/docs` রুটে অথবা
   static export)।
6. API ভার্সনিং স্ট্র্যাটেজি ডকুমেন্ট করো (`docs/api-versioning.md`) — ভবিষ্যতে v2
   আনলে কীভাবে backward compatibility রাখা হবে।
7. ফিচার টেস্ট: প্রতিটা এন্ডপয়েন্টের happy path + auth failure case।

শেষে পুরো API এন্ডপয়েন্ট লিস্ট একটা টেবিলে দাও (method, path, auth required কিনা,
সংক্ষিপ্ত বিবরণ)।
```

---

## Phase 15 — Flutter Mobile App (Android + iOS)

```
প্রজেক্ট কনটেক্সট: API লেয়ার (v1) রেডি ও ডকুমেন্টেড (Phase 14)। এখন Flutter অ্যাপ
বানাবো।

1. Flutter প্রজেক্ট সেটআপ করো (state management হিসেবে Riverpod বা Bloc — তোমার
   পছন্দ বলো, না হলে Riverpod দিয়ে এগোই)।
2. API ক্লায়েন্ট লেয়ার বানাও (dio প্যাকেজ দিয়ে) — base URL কনফিগারেবল
   (dev/staging/prod), token সংরক্ষণ (flutter_secure_storage)।
3. স্ক্রিন বানাও: Login/Register, Home (আজকের upload status + quick upload বাটন),
   Camera/Gallery Upload flow, Leaderboard, Profile (ব্যাজ/র‍্যাংক/streak দেখানো),
   Exhibition Gallery, Notifications।
4. ক্যামেরা থেকে সরাসরি ছবি তুলে আপলোড ফিচার (image_picker প্যাকেজ)।
5. Firebase Cloud Messaging ইন্টিগ্রেট করো push notification এর জন্য (ডেইলি
   রিমাইন্ডার — Phase 9 এর ব্যাকএন্ড পাইপলাইনের সাথে কানেক্ট করো)।
6. অফলাইন ড্রাফট সেভ — ইন্টারনেট না থাকলে ছবি লোকালি (SQLite/Hive) সেভ রেখে
   কানেকশন ফিরলে auto-sync/submit করার প্রম্পট দেখাও।
7. AdMob ইন্টিগ্রেশন (ব্যানার/ইন্টারস্টিশিয়াল) — ব্যাকএন্ড Ad Slot Manager থেকে
   ad enabled কিনা চেক করে conditionally দেখাও।
8. অ্যাপ আইকন, স্প্ল্যাশ স্ক্রিন, বেসিক থিমিং (ব্র্যান্ড কালার সেট করে দাও — সবুজ+গোল্ড
   বা তোমার প্রেফারেন্স জানাও)।
9. widget test (কমপক্ষে upload flow ও login flow)।

শেষে একটা build/run instruction দাও (Android emulator/iOS simulator এ কীভাবে রান
করবে)।
```

---

## Phase 16 — Testing & QA

```
প্রজেক্ট কনটেক্সট: ওয়েব + মোবাইল দুটোই ফিচার-সম্পূর্ণ। এখন পুরো সিস্টেমের QA করবো।

1. Pest/PHPUnit ফিচার টেস্ট কভারেজ রিভিউ করো — কোর ফ্লো (registration, daily
   upload, points calculation, leaderboard, exhibition submission, judging,
   selection bonus, payment) সব কভার্ড কিনা কনফার্ম করো, gap থাকলে টেস্ট যোগ করো।
2. Load testing স্ক্রিপ্ট বানাও (k6 বা Artillery) — বিশেষ করে এই সিনারিওগুলো
   সিমুলেট করো:
   - একসাথে হাজার হাজার ইউজার daily upload window এ upload করছে
   - লিডারবোর্ড পেজে একসাথে অনেক concurrent read
   - এক্সিভিশন সাবমিশন ডেডলাইনের শেষ মুহূর্তে spike traffic
3. Load test রিপোর্ট থেকে bottleneck চিহ্নিত করো (কোন এন্ডপয়েন্ট স্লো, DB connection
   pool সীমা, queue backlog ইত্যাদি) এবং ফিক্স করো।
4. Staging environment এ ফুল রিগ্রেশন টেস্ট রান করো (একটা চেকলিস্ট বানাও: প্রতিটা
   মডিউলের critical path ম্যানুয়ালি ভেরিফাই)।
5. Accessibility ও responsive check (মোবাইল ব্রাউজারে পাবলিক সাইট ঠিকমতো দেখাচ্ছে
   কিনা)।

শেষে load test এর ফলাফল সামারাইজ করো (কত concurrent user পর্যন্ত সিস্টেম স্টেবল
ছিল, কোথায় ফেইলিওর পয়েন্ট ছিল, কী ফিক্স করা হয়েছে)।
```

---

## Phase 17 — Deployment & Launch

```
প্রজেক্ট কনটেক্সট: টেস্টিং ও লোড টেস্ট সম্পন্ন, সিস্টেম স্টেবল। এখন প্রোডাকশনে লঞ্চ
করবো।

1. `.github/workflows/ci.yml` সম্পূর্ণ করো: lint → test → build → staging deploy
   (auto) → manual approval gate → production deploy।
2. Sentry ইন্টিগ্রেট করো (এরর ট্র্যাকিং, production এ real-time এরর অ্যালার্ট)।
3. Uptime monitoring সেটআপ করো (health check এন্ডপয়েন্ট `/up` পিং করে, downtime এ
   অ্যালার্ট)।
4. প্রোডাকশন সার্ভার প্রোভিশনিং চেকলিস্ট বানাও (Octane worker count, Horizon
   supervisor, Redis persistence config, MySQL backup schedule, SSL সার্টিফিকেট)।
5. Soft launch checklist বানাও — বিজনেস প্রপোজালের "পরবর্তী পদক্ষেপ" অনুযায়ী ৫–১০
   জন পাইলট ফটোগ্রাফার নিয়ে প্রথম সপ্তাহ মনিটর করার প্ল্যান (কী কী মেট্রিক দেখতে হবে:
   upload success rate, error rate, page load time)।
6. প্রোডাকশন smoke test স্ক্রিপ্ট বানাও (deploy এর পরপরই অটোমেটিক্যালি রান হয়ে
   কনফার্ম করবে critical path গুলো কাজ করছে)।
7. রোলব্যাক প্ল্যান ডকুমেন্ট করো (deploy এ সমস্যা হলে কীভাবে দ্রুত আগের ভার্সনে ফিরে
   যাওয়া যাবে)।

শেষে একটা "Go-Live Checklist" দাও যেটা লঞ্চের দিন সিরিয়ালি ফলো করা যাবে।
```

---

## ব্যবহারের টিপস

- প্রতিটা ফেজ প্রম্পট শেষ হওয়ার পর Claude Code কে বলুন: _"এই ফেজের সব ফাইল রিভিউ করো,
  test suite রান করো, এবং একটা কমিট মেসেজ প্রস্তাব করো"_ — এতে প্রতিটা ফেজ ক্লিন
  কমিটে থাকবে।
- কোনো ফেজে আটকে গেলে বা স্কোপ পাল্টাতে চাইলে, প্রম্পটে "প্রজেক্ট কনটেক্সট" অংশটা
  রেখে শুধু নির্দিষ্ট নির্দেশনা পাল্টে দিন — পুরো কনটেক্সট রিপিট করার দরকার নেই যদি
  একই VS Code সেশনে থাকেন।
- Phase 0-এ `[আপনার এডমিন থিমের নাম/প্যাকেজ পাথ]` অবশ্যই ভরে দিন — এটা ছাড়া
  Claude Code থিম ইন্টিগ্রেশন গেস করবে, যেটা ভুল হতে পারে।
- Payment gateway (Phase 10) এ bKash/SSLCommerz কোনটা আগে করবেন সেটা প্রম্পট
  পাঠানোর আগে ঠিক করে নিন, অথবা প্রম্পটেই উল্লেখ করে দিন।
