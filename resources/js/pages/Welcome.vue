<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
// `awards` is aliased: the page also receives an `awards` prop, and an
// unaliased import would shadow it inside the template.
import {
    awards as awardsRoute,
    dashboard,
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
    title: string;
    points_per_upload: number;
    ends_on: string;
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

const props = defineProps<{
    challenge: Challenge | null;
    exhibition: CurrentExhibition | null;
    showcase: ShowcaseEntry[];
    topPhotographers: Photographer[];
    awards: Awards | null;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'long',
    });

/** Where the primary call to action goes, depending on who is looking. */
const primaryAction = computed(() => {
    if (!user.value) {
        return { href: register().url, label: 'Join the challenge' };
    }

    if (props.challenge?.has_uploaded_today) {
        return { href: dashboard().url, label: 'Go to your dashboard' };
    }

    return { href: challengeToday().url, label: "Upload today's photo" };
});
</script>

<template>
    <Head title="A photo a day" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <!-- Header ------------------------------------------------------- -->
        <header class="border-b border-sidebar-border/70">
            <div
                class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-6 py-4"
            >
                <span class="flex items-center gap-2 font-semibold">
                    <AppLogoIcon class="size-6" />
                    {{ page.props.name }}
                </span>

                <nav class="flex items-center gap-2">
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

                    <Link v-if="user" :href="dashboard().url">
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
                            <Button size="sm">Sign up</Button>
                        </Link>
                    </template>
                </nav>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-6 py-12">
            <!-- Hero ----------------------------------------------------- -->
            <section class="flex flex-col gap-6">
                <h1
                    class="max-w-3xl text-4xl font-semibold text-balance sm:text-5xl"
                >
                    One photo a day. A theme every month. A wall for the work
                    that wins.
                </h1>

                <p class="max-w-2xl text-lg text-pretty text-muted-foreground">
                    Shoot something every day, earn points for turning up, and
                    submit your best to a curated exhibition judged by a panel.
                </p>

                <div class="flex flex-wrap items-center gap-3">
                    <Link :href="primaryAction.href">
                        <Button size="lg">{{ primaryAction.label }}</Button>
                    </Link>
                    <Link :href="exhibitionsIndex().url">
                        <Button size="lg" variant="outline">
                            See the exhibitions
                        </Button>
                    </Link>
                </div>

                <!-- The live challenge, if one is running. Silent otherwise
                     rather than an empty frame promising something that is not
                     happening. -->
                <div
                    v-if="challenge"
                    class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-sidebar-border/70 px-5 py-4 text-sm"
                >
                    <span class="font-medium">{{ challenge.title }}</span>
                    <span class="text-muted-foreground">
                        {{ challenge.points_per_upload }} points a day &middot;
                        runs to {{ formatDate(challenge.ends_on) }}
                    </span>
                    <span
                        v-if="challenge.has_uploaded_today"
                        class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900/40 dark:text-green-300"
                    >
                        Today's photo is in
                    </span>
                </div>
            </section>

            <!-- Showcase ------------------------------------------------- -->
            <section
                v-if="showcase.length > 0"
                class="mt-16 flex flex-col gap-6"
            >
                <div class="flex items-end justify-between gap-4">
                    <h2 class="text-2xl font-semibold">Recently selected</h2>
                    <Link
                        :href="exhibitionsIndex().url"
                        class="text-sm text-muted-foreground underline underline-offset-4"
                    >
                        All exhibitions
                    </Link>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <!-- The photograph leads to the show, the name to the
                         person. One Link around the whole card cannot hold a
                         second one, so each half links for itself. -->
                    <div
                        v-for="entry in showcase"
                        :key="entry.id"
                        class="group flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 transition-colors hover:border-primary/50"
                    >
                        <component
                            :is="entry.exhibition_slug ? Link : 'div'"
                            :href="
                                entry.exhibition_slug
                                    ? gallery(entry.exhibition_slug).url
                                    : undefined
                            "
                        >
                            <img
                                v-if="entry.photo_url"
                                :src="entry.photo_url"
                                :alt="
                                    entry.caption ??
                                    `Photograph by ${entry.photographer}`
                                "
                                loading="lazy"
                                class="aspect-square w-full object-cover"
                            />
                        </component>

                        <div class="flex flex-col gap-1 p-4">
                            <Link
                                :href="
                                    photographerShow(entry.photographer_id).url
                                "
                                class="font-medium underline-offset-4 hover:underline"
                            >
                                {{ entry.photographer }}
                            </Link>
                            <p
                                v-if="entry.exhibition_title"
                                class="text-sm text-muted-foreground"
                            >
                                {{ entry.exhibition_title }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Current exhibition --------------------------------------- -->
            <section
                v-if="exhibition"
                class="mt-16 overflow-hidden rounded-xl border border-sidebar-border/70"
            >
                <img
                    v-if="exhibition.cover_url"
                    :src="exhibition.cover_url"
                    alt=""
                    class="max-h-72 w-full object-cover"
                />

                <div class="flex flex-col gap-3 p-6">
                    <span
                        class="w-fit rounded-full px-2 py-0.5 text-xs font-medium"
                        :class="
                            exhibition.is_open
                                ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        {{
                            exhibition.is_open
                                ? `Open until ${formatDate(exhibition.submission_end_at)}`
                                : 'Closed'
                        }}
                    </span>

                    <h2 class="text-2xl font-semibold">
                        {{ exhibition.title }}
                    </h2>
                    <p class="text-muted-foreground">{{ exhibition.theme }}</p>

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

            <!-- Standings and prizes ------------------------------------- -->
            <div class="mt-16 grid gap-8 lg:grid-cols-2">
                <section
                    v-if="topPhotographers.length > 0"
                    class="flex flex-col gap-4"
                >
                    <div class="flex items-end justify-between gap-4">
                        <h2 class="text-2xl font-semibold">
                            Top photographers
                        </h2>
                        <Link
                            :href="leaderboard().url"
                            class="text-sm text-muted-foreground underline underline-offset-4"
                        >
                            Full leaderboard
                        </Link>
                    </div>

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
                                row.points
                            }}</span>
                        </li>
                    </ol>
                </section>

                <section v-if="awards" class="flex flex-col gap-4">
                    <div class="flex items-end justify-between gap-4">
                        <h2 class="text-2xl font-semibold">
                            {{ awards.year }} awards
                        </h2>
                        <Link
                            :href="awards ? awardsRoute(awards.year).url : '#'"
                            class="text-sm text-muted-foreground underline underline-offset-4"
                        >
                            All awards
                        </Link>
                    </div>

                    <ul class="flex flex-col gap-3">
                        <li
                            v-for="award in awards.items"
                            :key="award.title"
                            class="rounded-xl border border-sidebar-border/70 p-4"
                        >
                            <p class="text-sm text-muted-foreground">
                                {{ award.title }}
                            </p>
                            <p class="font-medium">{{ award.recipient }}</p>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- Closing call ---------------------------------------------- -->
            <section
                v-if="!user"
                class="mt-16 flex flex-col items-start gap-4 rounded-xl border border-sidebar-border/70 p-8"
            >
                <h2 class="text-2xl font-semibold">
                    Start tomorrow's habit today
                </h2>
                <p class="max-w-xl text-muted-foreground">
                    Free to join. One photo a day is all it takes to start
                    climbing.
                </p>
                <Link :href="register().url">
                    <Button size="lg">Create your account</Button>
                </Link>
            </section>
        </main>

        <footer
            class="border-t border-sidebar-border/70 px-6 py-8 text-sm text-muted-foreground"
        >
            <div
                class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-4"
            >
                <span
                    >&copy; {{ new Date().getFullYear() }}
                    {{ page.props.name }}</span
                >
                <nav class="flex flex-wrap gap-4">
                    <Link :href="exhibitionsIndex().url">Exhibitions</Link>
                    <Link :href="leaderboard().url">Leaderboard</Link>
                    <Link :href="awardsRoute().url">Awards</Link>
                </nav>
            </div>
        </footer>
    </div>
</template>
