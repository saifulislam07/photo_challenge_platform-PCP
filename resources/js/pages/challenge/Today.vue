<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Countdown from '@/components/Countdown.vue';
import DailyUploadForm from '@/components/DailyUploadForm.vue';
import Heading from '@/components/Heading.vue';
import LevelBar from '@/components/LevelBar.vue';
import StatTile from '@/components/StatTile.vue';
import StreakFlame from '@/components/StreakFlame.vue';
import { today as todayRoute } from '@/routes/challenge';

type Window = {
    title: string;
    /** Null on a period created before themes existed. */
    theme: string | null;
    theme_description: string | null;
    ends_on: string;
    points_per_upload: number;
    missed_penalty: number;
    /** Midnight tonight: the deadline that makes anybody act today. */
    closes_at: string;
};

type Upload = {
    id: number;
    caption: string | null;
    photo_url: string | null;
    uploaded_at: string;
};

defineProps<{
    today: string;
    window: Window | null;
    upload: Upload | null;
    total_points: number;
    level: { name: string; next: string | null; points_to_next: number | null };
    current_streak: number;
    longest_streak: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Today's challenge", href: todayRoute() }],
    },
});
</script>

<template>
    <Head title="Today's challenge" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Today's challenge"
            description="One photo a day."
        />

        <!-- What the day is worth, before the form asks for it. -->
        <section class="grid gap-4 sm:grid-cols-3">
            <StatTile label="Points" :value="total_points.toLocaleString()" />

            <div
                class="flex flex-col justify-center rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <LevelBar
                    :name="level.name"
                    :next="level.next"
                    :points-to-next="level.points_to_next"
                    :points="total_points"
                />
            </div>

            <div
                class="flex flex-col justify-center rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <p class="mb-1 text-sm text-muted-foreground">Streak</p>
                <StreakFlame
                    :current="current_streak"
                    :longest="longest_streak"
                    size="lg"
                />
            </div>
        </section>

        <!-- No window covers today, so there is nothing to upload into. Said
             plainly rather than showing a form that would only reject them. -->
        <div
            v-if="!window"
            class="rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
        >
            <p class="font-medium">The challenge is not open today.</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Check back when the next challenge period starts — nothing is
                deducted on days the challenge is closed.
            </p>
        </div>

        <template v-else>
            <div
                class="rounded-xl border border-sidebar-border/70 p-4 text-sm dark:border-sidebar-border"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="font-medium">
                        {{ window.theme ?? window.title }}
                    </p>
                    <p v-if="!upload" class="font-medium">
                        Closes in
                        <Countdown :to="window.closes_at" />
                    </p>
                </div>
                <p
                    v-if="window.theme_description"
                    class="mt-2 max-w-xl text-muted-foreground"
                >
                    {{ window.theme_description }}
                </p>
                <p class="mt-2 text-muted-foreground">
                    Open until {{ window.ends_on }}. An upload is worth
                    {{ window.points_per_upload }} points; missing a day costs
                    {{ window.missed_penalty }}.
                </p>
            </div>

            <!-- Already uploaded: show the photo rather than a form that would
                 be rejected on submit. -->
            <div
                v-if="upload"
                class="rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
            >
                <p class="font-medium">Today's photo is in.</p>
                <img
                    v-if="upload.photo_url"
                    :src="upload.photo_url"
                    :alt="upload.caption ?? 'Your photo for today'"
                    class="mt-4 max-h-96 rounded-lg object-contain"
                />
                <p
                    v-if="upload.caption"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ upload.caption }}
                </p>
                <p class="mt-3 text-sm text-muted-foreground">
                    Come back tomorrow for the next one.
                </p>
            </div>

            <DailyUploadForm v-else />
        </template>
    </div>
</template>
