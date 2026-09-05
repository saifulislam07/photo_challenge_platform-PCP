<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Camera, Medal, Trophy } from '@lucide/vue';
import { computed } from 'vue';
import AdSlot from '@/components/AdSlot.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BadgeChip from '@/components/BadgeChip.vue';
import Countdown from '@/components/Countdown.vue';
import LevelBar from '@/components/LevelBar.vue';
import PhotoCard from '@/components/PhotoCard.vue';
import SectionHeading from '@/components/SectionHeading.vue';
import StatTile from '@/components/StatTile.vue';
import StreakFlame from '@/components/StreakFlame.vue';
import { Button } from '@/components/ui/button';
import { TooltipProvider } from '@/components/ui/tooltip';
// `awards` is aliased: the page also receives an `awards` prop, and an
// unaliased import would shadow it inside the template.
import {
    awards as awardsRoute,
    dashboard,
    feed,
    leaderboard,
    login,
    register,
} from '@/routes';
import { today as challengeToday } from '@/routes/challenge';
import {
    gallery,
    index as exhibitionsIndex,
    show as exhibitionShow,
} from '@/routes/exhibitions';
import { show as photographerShow } from '@/routes/photographers';

type Challenge = {
    /** The theme, falling back to the period's title. */
    title: string;
    theme_description: string | null;
    points_per_upload: number;
    ends_on: string;
    /** Midnight tonight: the deadline that actually creates urgency. */
    closes_at: string;
    /** The end of the whole calendar window, weeks out. */
    window_ends_at: string;
    uploaders_today: number;
    /** null for a visitor who is not signed in. */
    has_uploaded_today: boolean | null;
};

type CurrentExhibition = {
    slug: string;
    title: string;
    theme: string;
    cover_url: string | null;
    is_open: boolean;
    submission_end_at: string;
    has_gallery: boolean;
};

type ShowcaseEntry = {
    id: number;
    caption: string | null;
    photographer: string;
    photographer_id: number;
    photo_url: string | null;
    exhibition_slug: string | null;
    exhibition_title: string | null;
};

type Photographer = {
    rank: number;
    user_id: number;
    name: string;
    points: number;
};

type Awards = {
    year: number;
    items: { title: string; recipient: string }[];
};

type Level = { name: string; at: number };

type BadgeEntry = {
    slug: string;
    name: string;
    description: string;
    icon: string;
    /** null for a visitor: nothing is unearned when there is nobody to earn it. */
    earned: boolean | null;
};

type Stats = {
    photographers: number;
    photos: number;
    exhibitions: number;
    exhibited: number;
};

type Standing = {
    name: string;
    points: number;
    level: { name: string; next: string | null; points_to_next: number | null };
    current_streak: number;
    longest_streak: number;
    rank: number | null;
};

const props = defineProps<{
    challenge: Challenge | null;
    exhibition: CurrentExhibition | null;
    showcase: ShowcaseEntry[];
    topPhotographers: Photographer[];
    awards: Awards | null;
    levels: Level[];
    badges: BadgeEntry[];
    stats: Stats | null;
    /** null for a visitor. Present means the hero reports instead of selling. */
    standing: Standing | null;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const number = (n: number) => n.toLocaleString();

/** The best recent photograph, used as the hero image. */
const heroPhoto = computed(() => props.showcase[0] ?? null);

/** Where the primary call to action goes, depending on who is looking. */
const primaryAction = computed(() => {
    if (!user.value) {
        return { href: register().url, label: 'Join free' };
    }

    if (props.challenge?.has_uploaded_today) {
        return { href: dashboard().url, label: 'Go to your dashboard' };
    }

    return { href: challengeToday().url, label: "Upload today's photo" };
});

/**
 * Which tier the member is in, so the ladder can mark it. Matched by name
 * rather than by recomputing thresholds: the server already decided, and two
 * implementations of the same rule is one too many.
 */
const currentLevel = computed(() => props.standing?.level.name ?? null);

const howItWorks = [
    {
        icon: Camera,
        title: 'Shoot every day',
        body: 'One photograph, one day. Points for turning up, and a streak for keeping it going.',
    },
    {
        icon: Trophy,
        title: 'Climb the board',
        body: 'Those points put you on the monthly and all-time leaderboards, against everybody else shooting today.',
    },
    {
        icon: Medal,
        title: 'Get exhibited',
        body: 'Enter the monthly theme. A panel judges it, the community votes, and the best work goes on the wall.',
    },
];
</script>

<template>
    <Head title="A photo a day" />

    <TooltipProvider :delay-duration="200">
        <div class="flex min-h-screen flex-col bg-background text-foreground">
            <!-- Nav ------------------------------------------------------ -->
            <header
                class="border-b border-sidebar-border/70 dark:border-sidebar-border"
            >
                <div
                    class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-6 py-4"
                >
                    <span class="flex items-center gap-2 font-semibold">
                        <AppLogoIcon class="size-6" />
                        {{ page.props.name }}
                    </span>

                    <nav class="flex items-center gap-1">
                        <Link
                            :href="feed().url"
                            class="hidden rounded-md px-3 py-1.5 text-sm hover:bg-muted sm:block"
                        >
                            Today
                        </Link>
                        <Link
                            :href="exhibitionsIndex().url"
                            class="hidden rounded-md px-3 py-1.5 text-sm hover:bg-muted sm:block"
                        >
                            Exhibitions
                        </Link>
                        <Link
                            :href="leaderboard().url"
                            class="hidden rounded-md px-3 py-1.5 text-sm hover:bg-muted sm:block"
                        >
                            Leaderboard
                        </Link>
                        <Link
                            :href="awardsRoute().url"
                            class="hidden rounded-md px-3 py-1.5 text-sm hover:bg-muted sm:block"
                        >
                            Awards
                        </Link>

                        <Link v-if="user" :href="dashboard().url" class="ml-2">
                            <Button size="sm">Dashboard</Button>
                        </Link>
                        <template v-else>
                            <Link
                                :href="login().url"
                                class="rounded-md px-3 py-1.5 text-sm hover:bg-muted"
                            >
                                Log in
                            </Link>
                            <Link :href="register().url">
                                <Button size="sm">Join free</Button>
                            </Link>
                        </template>
                    </nav>
                </div>
            </header>

            <main class="mx-auto w-full max-w-6xl flex-1 px-6 py-12">
                <AdSlot position="home_top_banner" class="mb-8" />
                <!-- Hero, for a member: their standing, not a pitch ------- -->
                <section
                    v-if="standing"
                    class="flex flex-col gap-6"
                    aria-labelledby="hero-heading"
                >
                    <h1 id="hero-heading" class="text-3xl font-semibold">
                        Welcome back, {{ standing.name }}
                    </h1>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatTile
                            label="Points"
                            :value="number(standing.points)"
                            :hint="
                                standing.rank
                                    ? `#${standing.rank} all time`
                                    : undefined
                            "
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
                            <p class="mb-1 text-sm text-muted-foreground">
                                Streak
                            </p>
                            <StreakFlame
                                :current="standing.current_streak"
                                :longest="standing.longest_streak"
                                size="lg"
                            />
                        </div>

                        <StatTile
                            label="All-time rank"
                            :value="standing.rank ? `#${standing.rank}` : '—'"
                            :hint="
                                standing.rank
                                    ? undefined
                                    : 'Upload once to appear'
                            "
                            accent="gold"
                        />
                    </div>

                    <!-- Today, in one line and one button. -->
                    <div
                        v-if="challenge"
                        class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border border-sidebar-border/70 px-5 py-4 dark:border-sidebar-border"
                    >
                        <template v-if="challenge.has_uploaded_today">
                            <span class="font-medium"
                                >Today's photo is in.</span
                            >
                            <span class="text-sm text-muted-foreground">
                                +{{ challenge.points_per_upload }} points
                            </span>
                        </template>

                        <template v-else>
                            <span class="font-medium"
                                >You haven't uploaded today.</span
                            >
                            <Countdown :to="challenge.closes_at" />
                            <Link :href="challengeToday().url" class="ml-auto">
                                <Button size="sm">Upload now</Button>
                            </Link>
                        </template>
                    </div>
                </section>

                <!-- Hero, for a visitor ---------------------------------- -->
                <section
                    v-else
                    class="grid items-center gap-10 lg:grid-cols-2"
                    aria-labelledby="hero-heading"
                >
                    <div class="flex flex-col gap-6">
                        <h1
                            id="hero-heading"
                            class="text-4xl font-semibold text-balance sm:text-5xl"
                        >
                            One photo a day. A theme every month. A wall for the
                            work that wins.
                        </h1>

                        <p class="text-lg text-pretty text-muted-foreground">
                            Shoot something every day, earn points for turning
                            up, and submit your best to a curated exhibition
                            judged by a panel.
                        </p>

                        <div class="flex flex-wrap items-center gap-3">
                            <Link :href="primaryAction.href">
                                <Button size="lg">{{
                                    primaryAction.label
                                }}</Button>
                            </Link>
                            <Link :href="exhibitionsIndex().url">
                                <Button size="lg" variant="outline">
                                    See the exhibitions
                                </Button>
                            </Link>
                        </div>

                        <!-- Hidden at zero rather than shown: nobody was ever
                             persuaded to join by "0 photographers today". -->
                        <p
                            v-if="challenge && challenge.uploaders_today > 0"
                            class="text-sm text-muted-foreground"
                        >
                            {{ number(challenge.uploaders_today) }}
                            {{
                                challenge.uploaders_today === 1
                                    ? 'photographer has'
                                    : 'photographers have'
                            }}
                            uploaded today.
                        </p>
                    </div>

                    <!-- The LCP image, so it loads eagerly and at priority.
                         object-contain, not cover: cropping somebody's
                         composition to fit a box is the one thing a
                         photography site must not do to its own hero. -->
                    <figure
                        v-if="heroPhoto?.photo_url"
                        class="flex flex-col gap-2"
                    >
                        <img
                            :src="heroPhoto.photo_url"
                            :alt="
                                heroPhoto.caption ??
                                `Photograph by ${heroPhoto.photographer}`
                            "
                            loading="eager"
                            fetchpriority="high"
                            class="max-h-104 w-full rounded-xl object-contain"
                        />
                        <figcaption class="text-sm text-muted-foreground">
                            <Link
                                :href="
                                    photographerShow(heroPhoto.photographer_id)
                                        .url
                                "
                                class="underline-offset-4 hover:underline"
                            >
                                {{ heroPhoto.photographer }}
                            </Link>
                            <template v-if="heroPhoto.exhibition_title">
                                &middot; {{ heroPhoto.exhibition_title }}
                            </template>
                        </figcaption>
                    </figure>
                </section>

                <!-- Today's challenge ------------------------------------ -->
                <!-- Kept visible for a member too: the hero says whether they
                     have uploaded, this says what the window is worth. -->
                <section
                    v-if="challenge && !standing"
                    class="mt-16 flex flex-wrap items-center gap-x-8 gap-y-4 rounded-xl border border-sidebar-border/70 px-6 py-5 dark:border-sidebar-border"
                >
                    <div class="flex flex-col">
                        <p class="text-sm text-muted-foreground">
                            Today's theme
                        </p>
                        <p class="text-lg font-medium">{{ challenge.title }}</p>
                        <p
                            v-if="challenge.theme_description"
                            class="mt-1 max-w-md text-sm text-muted-foreground"
                        >
                            {{ challenge.theme_description }}
                        </p>
                    </div>

                    <div class="flex flex-col">
                        <p class="text-sm text-muted-foreground">Closes in</p>
                        <p class="text-lg font-medium">
                            <Countdown :to="challenge.closes_at" />
                        </p>
                    </div>

                    <p class="text-sm text-muted-foreground">
                        +{{ challenge.points_per_upload }} for uploading
                    </p>

                    <Link :href="primaryAction.href" class="ml-auto">
                        <Button>{{ primaryAction.label }}</Button>
                    </Link>
                </section>

                <!-- How it works ----------------------------------------- -->
                <section class="mt-16 flex flex-col gap-6">
                    <SectionHeading title="How it works" />

                    <div class="grid gap-6 sm:grid-cols-3">
                        <div
                            v-for="step in howItWorks"
                            :key="step.title"
                            class="flex flex-col gap-2"
                        >
                            <component
                                :is="step.icon"
                                class="size-6 text-primary"
                                aria-hidden="true"
                            />
                            <h3 class="font-medium">{{ step.title }}</h3>
                            <p class="text-sm text-muted-foreground">
                                {{ step.body }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Current exhibition ----------------------------------- -->
                <section
                    v-if="exhibition"
                    class="mt-16 overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
                >
                    <img
                        v-if="exhibition.cover_url"
                        :src="exhibition.cover_url"
                        alt=""
                        loading="lazy"
                        class="max-h-72 w-full object-cover"
                    />

                    <div class="flex flex-col gap-3 p-6">
                        <span
                            v-if="exhibition.is_open"
                            class="flex w-fit items-center gap-2 rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-800 dark:bg-green-900/40 dark:text-green-300"
                        >
                            Open &middot;
                            <Countdown :to="exhibition.submission_end_at" />
                        </span>
                        <span
                            v-else
                            class="w-fit rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground"
                        >
                            Closed
                        </span>

                        <h2 class="text-2xl font-semibold">
                            {{ exhibition.title }}
                        </h2>
                        <p class="text-muted-foreground">
                            {{ exhibition.theme }}
                        </p>

                        <div class="mt-2 flex flex-wrap gap-3">
                            <Link :href="exhibitionShow(exhibition.slug).url">
                                <Button size="sm">
                                    {{
                                        exhibition.is_open
                                            ? 'Enter it'
                                            : 'Read the brief'
                                    }}
                                </Button>
                            </Link>
                            <Link
                                v-if="exhibition.has_gallery"
                                :href="gallery(exhibition.slug).url"
                            >
                                <Button size="sm" variant="outline">
                                    See the gallery
                                </Button>
                            </Link>
                        </div>
                    </div>
                </section>

                <!-- Showcase --------------------------------------------- -->
                <section
                    v-if="showcase.length > 0"
                    class="mt-16 flex flex-col gap-6"
                >
                    <SectionHeading
                        title="Recently selected"
                        link-label="All exhibitions"
                        :link-href="exhibitionsIndex().url"
                    />

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <PhotoCard
                            v-for="entry in showcase"
                            :key="entry.id"
                            :photo-url="entry.photo_url"
                            :photographer="entry.photographer"
                            :photographer-id="entry.photographer_id"
                            :caption="entry.caption"
                            :meta="entry.exhibition_title"
                            :href="
                                entry.exhibition_slug
                                    ? gallery(entry.exhibition_slug).url
                                    : null
                            "
                        />
                    </div>
                </section>

                <!-- Level ladder ----------------------------------------- -->
                <section class="mt-16 flex flex-col gap-6">
                    <SectionHeading title="Levels" />

                    <p class="max-w-2xl text-muted-foreground">
                        Your level is your total points, and nothing else. It
                        cannot be bought.
                    </p>

                    <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <li
                            v-for="level in levels"
                            :key="level.name"
                            class="rounded-xl border p-4"
                            :class="
                                currentLevel === level.name
                                    ? 'border-primary bg-primary/5'
                                    : 'border-sidebar-border/70 dark:border-sidebar-border'
                            "
                        >
                            <p class="font-medium">{{ level.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    level.at === 0
                                        ? 'Where everybody starts'
                                        : `${number(level.at)} points`
                                }}
                            </p>
                            <p
                                v-if="currentLevel === level.name"
                                class="mt-1 text-xs font-medium text-primary"
                            >
                                You are here
                            </p>
                        </li>
                    </ol>
                </section>

                <!-- Standings and prizes --------------------------------- -->
                <div class="mt-16 grid gap-8 lg:grid-cols-2">
                    <section
                        v-if="topPhotographers.length > 0"
                        class="flex flex-col gap-4"
                    >
                        <SectionHeading
                            title="Top photographers"
                            link-label="Full leaderboard"
                            :link-href="leaderboard().url"
                        />

                        <ol class="flex flex-col">
                            <li
                                v-for="row in topPhotographers.slice(0, 5)"
                                :key="row.user_id"
                                class="flex items-center gap-4 border-b border-sidebar-border/40 py-2 text-sm"
                            >
                                <span
                                    class="w-6 text-muted-foreground tabular-nums"
                                    >{{ row.rank }}</span
                                >
                                <Link
                                    :href="photographerShow(row.user_id).url"
                                    class="flex-1 underline-offset-4 hover:underline"
                                >
                                    {{ row.name }}
                                </Link>
                                <span class="font-medium tabular-nums">{{
                                    number(row.points)
                                }}</span>
                            </li>
                        </ol>
                    </section>

                    <section v-if="awards" class="flex flex-col gap-4">
                        <SectionHeading
                            :title="`${awards.year} awards`"
                            link-label="All awards"
                            :link-href="awardsRoute(awards.year).url"
                        />

                        <ul class="flex flex-col gap-3">
                            <li
                                v-for="item in awards.items"
                                :key="`${item.title}-${item.recipient}`"
                                class="flex flex-col border-b border-sidebar-border/40 pb-3"
                            >
                                <span class="font-medium">{{
                                    item.title
                                }}</span>
                                <span class="text-sm text-muted-foreground">{{
                                    item.recipient
                                }}</span>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Badges ----------------------------------------------- -->
                <section
                    v-if="badges.length > 0"
                    class="mt-16 flex flex-col gap-6"
                >
                    <SectionHeading title="Badges" />

                    <div class="flex flex-wrap gap-3">
                        <!-- earned === null is a visitor: every chip lit,
                             because none of them are yet anybody's to miss. -->
                        <BadgeChip
                            v-for="badge in badges"
                            :key="badge.slug"
                            :name="badge.name"
                            :description="badge.description"
                            :icon="badge.icon"
                            :earned="badge.earned ?? true"
                        />
                    </div>
                </section>

                <!-- The platform in numbers ------------------------------ -->
                <section v-if="stats" class="mt-16 flex flex-col gap-6">
                    <SectionHeading title="The community so far" />

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatTile
                            label="Photographers"
                            :value="number(stats.photographers)"
                        />
                        <StatTile
                            label="Photographs"
                            :value="number(stats.photos)"
                        />
                        <StatTile
                            label="Exhibitions"
                            :value="number(stats.exhibitions)"
                        />
                        <StatTile
                            label="Work exhibited"
                            :value="number(stats.exhibited)"
                            accent="gold"
                        />
                    </div>
                </section>

                <!-- Closing call ----------------------------------------- -->
                <section
                    v-if="!user"
                    class="mt-16 flex flex-col items-start gap-4 rounded-xl border border-sidebar-border/70 p-8 dark:border-sidebar-border"
                >
                    <h2 class="text-2xl font-semibold">
                        Start with today's photograph.
                    </h2>
                    <p class="text-muted-foreground">
                        Free to join, and the first upload counts the same as
                        the thousandth.
                    </p>
                    <p v-if="challenge" class="text-sm text-muted-foreground">
                        Today's window closes in
                        <Countdown :to="challenge.closes_at" />
                    </p>
                    <Link :href="register().url">
                        <Button size="lg">Join free</Button>
                    </Link>
                </section>
            </main>

            <!-- Footer --------------------------------------------------- -->
            <footer
                class="border-t border-sidebar-border/70 dark:border-sidebar-border"
            >
                <div
                    class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-8 text-sm text-muted-foreground"
                >
                    <span>
                        &copy; {{ new Date().getFullYear() }}
                        {{ page.props.name }}
                    </span>

                    <nav class="flex flex-wrap gap-x-6 gap-y-2">
                        <Link
                            :href="challengeToday().url"
                            class="underline-offset-4 hover:underline"
                        >
                            Challenge
                        </Link>
                        <Link
                            :href="feed().url"
                            class="underline-offset-4 hover:underline"
                        >
                            Today
                        </Link>
                        <Link
                            :href="exhibitionsIndex().url"
                            class="underline-offset-4 hover:underline"
                        >
                            Exhibitions
                        </Link>
                        <Link
                            :href="leaderboard().url"
                            class="underline-offset-4 hover:underline"
                        >
                            Leaderboard
                        </Link>
                        <Link
                            :href="awardsRoute().url"
                            class="underline-offset-4 hover:underline"
                        >
                            Awards
                        </Link>
                    </nav>
                </div>
            </footer>
        </div>
    </TooltipProvider>
</template>
