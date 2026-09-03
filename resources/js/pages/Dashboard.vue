<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Check, Minus, X } from '@lucide/vue';
import Countdown from '@/components/Countdown.vue';
import DailyUploadForm from '@/components/DailyUploadForm.vue';
import EmptyState from '@/components/EmptyState.vue';
import LevelBar from '@/components/LevelBar.vue';
import SectionHeading from '@/components/SectionHeading.vue';
import StatTile from '@/components/StatTile.vue';
import StreakFlame from '@/components/StreakFlame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    points as pointsRoute,
    today as challengeToday,
} from '@/routes/challenge';
import {
    index as exhibitionsIndex,
    show as exhibitionShow,
} from '@/routes/exhibitions';

type Window = {
    /** The theme, falling back to the period's title. */
    title: string;
    theme_description: string | null;
    points_per_upload: number;
    missed_penalty: number;
    closes_at: string;
};

type Upload = { caption: string | null; photo_url: string | null };

type Standing = {
    points: number;
    level: { name: string; next: string | null; points_to_next: number | null };
    current_streak: number;
    longest_streak: number;
    rank: number | null;
};

type Day = {
    date: string;
    label: string;
    uploaded: boolean;
    is_today: boolean;
};

type OpenExhibition = {
    slug: string;
    title: string;
    theme: string;
    cover_url: string | null;
    closes_at: string;
    drafts: number;
    submitted: number;
    remaining: number;
};

type Entry = {
    id: number;
    points: number;
    reason_label: string;
    created_at: string;
};

defineProps<{
    window: Window | null;
    upload: Upload | null;
    standing: Standing;
    strip: Day[];
    exhibition: OpenExhibition | null;
    activity: Entry[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
    });
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-8 p-4">
        <!-- Today, first and largest. A member opens this page for one
             reason, and it should not be behind a menu item. -->
        <section class="flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <!-- The theme leads, not the word "challenge": a member
                         who already knows where they are needs the brief,
                         not the label. -->
                    <h1 class="text-2xl font-semibold">
                        {{ window ? window.title : "Today's challenge" }}
                    </h1>
                    <p
                        v-if="window?.theme_description"
                        class="mt-1 max-w-xl text-muted-foreground"
                    >
                        {{ window.theme_description }}
                    </p>
                    <p v-if="window" class="mt-1 text-sm text-muted-foreground">
                        +{{ window.points_per_upload }} for uploading, −{{
                            window.missed_penalty
                        }}
                        for missing the day
                    </p>
                </div>

                <p v-if="window && !upload" class="text-lg font-medium">
                    <Countdown :to="window.closes_at" ended-label="Closed" />
                </p>
            </div>

            <!-- No window covers today, so there is nothing to upload into.
                 Said plainly rather than showing a form that would only
                 reject them. -->
            <EmptyState
                v-if="!window"
                message="The challenge is not open today. Nothing is deducted on days it is closed — check back when the next period starts."
                action-label="See the exhibitions"
                :action-href="exhibitionsIndex().url"
            />

            <div
                v-else-if="upload"
                class="flex flex-wrap items-start gap-6 rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
            >
                <img
                    v-if="upload.photo_url"
                    :src="upload.photo_url"
                    :alt="upload.caption ?? 'Your photograph for today'"
                    class="max-h-64 rounded-lg object-contain"
                />

                <div class="flex flex-col gap-2">
                    <p class="font-medium">Today's photo is in.</p>
                    <p class="text-sm text-muted-foreground">
                        +{{ window.points_per_upload }} points credited. Come
                        back tomorrow for the next one.
                    </p>
                    <p
                        v-if="upload.caption"
                        class="text-sm text-muted-foreground"
                    >
                        {{ upload.caption }}
                    </p>
                </div>
            </div>

            <DailyUploadForm v-else compact />
        </section>

        <!-- Standing ----------------------------------------------------- -->
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatTile
                label="Points"
                :value="standing.points.toLocaleString()"
            />

            <div
                class="flex flex-col justify-center rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <LevelBar
                    :name="standing.level.name"
                    :next="standing.level.next"
                    :points-to-next="standing.level.points_to_next"
                    :points="standing.points"
                />
            </div>

            <div
                class="flex flex-col justify-center rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <p class="mb-1 text-sm text-muted-foreground">Streak</p>
                <StreakFlame
                    :current="standing.current_streak"
                    :longest="standing.longest_streak"
                    size="lg"
                />
            </div>

            <StatTile
                label="All-time rank"
                :value="standing.rank ? `#${standing.rank}` : '—'"
                :hint="standing.rank ? undefined : 'Upload once to appear'"
                accent="gold"
            />
        </section>

        <!-- The last seven days -------------------------------------------
             A gap vanishes inside a streak counter; here it is a mark you
             can point at, which is the only reason to draw it. -->
        <section class="flex flex-col gap-3">
            <SectionHeading
                title="Your last seven days"
                link-label="Points history"
                :link-href="pointsRoute().url"
            />

            <ol class="flex flex-wrap gap-2">
                <li
                    v-for="day in strip"
                    :key="day.date"
                    class="flex min-w-16 flex-1 flex-col items-center gap-1 rounded-xl border p-3"
                    :class="
                        day.is_today
                            ? 'border-primary'
                            : 'border-sidebar-border/70 dark:border-sidebar-border'
                    "
                >
                    <span class="text-xs text-muted-foreground">{{
                        day.label
                    }}</span>

                    <Check
                        v-if="day.uploaded"
                        class="size-5 text-green-600 dark:text-green-400"
                        aria-hidden="true"
                    />
                    <!-- Today is neither a hit nor a miss until it is over,
                         so it gets a dash rather than a cross. -->
                    <Minus
                        v-else-if="day.is_today"
                        class="size-5 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <X
                        v-else
                        class="size-5 text-muted-foreground"
                        aria-hidden="true"
                    />

                    <span class="sr-only">
                        {{ day.date }}:
                        {{
                            day.uploaded
                                ? 'uploaded'
                                : day.is_today
                                  ? 'not uploaded yet'
                                  : 'missed'
                        }}
                    </span>
                </li>
            </ol>
        </section>

        <div class="grid gap-8 lg:grid-cols-2">
            <!-- The open exhibition ---------------------------------------- -->
            <section class="flex flex-col gap-3">
                <SectionHeading
                    title="Exhibition"
                    link-label="All exhibitions"
                    :link-href="exhibitionsIndex().url"
                />

                <EmptyState
                    v-if="!exhibition"
                    message="No exhibition is open for entries right now."
                    action-label="See past exhibitions"
                    :action-href="exhibitionsIndex().url"
                />

                <div
                    v-else
                    class="flex flex-col gap-3 overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
                >
                    <img
                        v-if="exhibition.cover_url"
                        :src="exhibition.cover_url"
                        alt=""
                        loading="lazy"
                        class="max-h-40 w-full object-cover"
                    />

                    <div class="flex flex-col gap-2 p-4">
                        <p class="font-medium">{{ exhibition.title }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ exhibition.theme }}
                        </p>

                        <p class="text-sm">
                            Closes in
                            <Countdown :to="exhibition.closes_at" />
                        </p>

                        <p class="text-sm text-muted-foreground">
                            {{ exhibition.submitted }} submitted &middot;
                            {{ exhibition.drafts }} in draft &middot;
                            {{ exhibition.remaining }} draft slots left
                        </p>

                        <Link
                            :href="exhibitionShow(exhibition.slug).url"
                            class="mt-1"
                        >
                            <Button size="sm">
                                {{
                                    exhibition.remaining > 0
                                        ? 'Enter it'
                                        : 'Review your entries'
                                }}
                            </Button>
                        </Link>
                    </div>
                </div>
            </section>

            <!-- Recent ledger entries ------------------------------------- -->
            <section class="flex flex-col gap-3">
                <SectionHeading
                    title="Recent points"
                    link-label="Full history"
                    :link-href="pointsRoute().url"
                />

                <EmptyState
                    v-if="activity.length === 0"
                    message="Your first upload writes the first entry."
                    action-label="Upload today's photo"
                    :action-href="challengeToday().url"
                />

                <ul v-else class="flex flex-col">
                    <li
                        v-for="entry in activity"
                        :key="entry.id"
                        class="flex items-center gap-4 border-b border-sidebar-border/40 py-2 text-sm"
                    >
                        <span class="flex-1">{{ entry.reason_label }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            formatDate(entry.created_at)
                        }}</span>
                        <span
                            class="w-14 text-right font-medium tabular-nums"
                            :class="
                                entry.points >= 0
                                    ? 'text-green-600 dark:text-green-400'
                                    : 'text-destructive'
                            "
                        >
                            {{ entry.points > 0 ? '+' : '' }}{{ entry.points }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
