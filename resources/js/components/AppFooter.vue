<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { awards, feed, home, leaderboard, search } from '@/routes';
import { today as challengeToday } from '@/routes/challenge';
import { index as exhibitionsIndex } from '@/routes/exhibitions';
import { index as membershipIndex } from '@/routes/membership';

const page = usePage();

const name = computed(() => String(page.props.name ?? ''));
const year = new Date().getFullYear();

/**
 * Only routes that exist.
 *
 * A footer is where dead links accumulate, because nobody looks at it. About,
 * Terms and Privacy are deliberately absent until the CMS pages behind them
 * have a public route — a link to a 404 is worse than no link.
 */
const columns = computed(() => [
    {
        heading: 'Take part',
        links: [
            { label: "Today's challenge", href: challengeToday().url },
            { label: 'Exhibitions', href: exhibitionsIndex().url },
            { label: 'Membership', href: membershipIndex().url },
        ],
    },
    {
        heading: 'Look around',
        links: [
            { label: 'Today', href: feed().url },
            { label: 'Leaderboard', href: leaderboard().url },
            { label: 'Awards', href: awards().url },
            { label: 'Search', href: search().url },
        ],
    },
]);
</script>

<template>
    <footer
        class="border-t border-sidebar-border/70 bg-background dark:border-sidebar-border"
    >
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-10 px-6 py-12 md:flex-row md:justify-between"
        >
            <!-- The brand block. With no uploaded logo the name carries it on
                 its own, the same way it does in the header. -->
            <div class="flex max-w-sm flex-col gap-3">
                <Link
                    :href="home().url"
                    class="flex w-fit items-center gap-2 text-lg"
                >
                    <AppLogoIcon
                        wordmark
                        image-class="h-10 w-auto object-contain"
                    />
                </Link>

                <p class="text-sm text-pretty text-muted-foreground">
                    One photograph a day, a theme every month, and a wall for
                    the work that wins.
                </p>
            </div>

            <nav
                class="grid flex-1 gap-8 sm:grid-cols-2 md:max-w-md"
                aria-label="Footer"
            >
                <div
                    v-for="column in columns"
                    :key="column.heading"
                    class="flex flex-col gap-3"
                >
                    <h2
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        {{ column.heading }}
                    </h2>

                    <ul class="flex flex-col gap-2 text-sm">
                        <li v-for="link in column.links" :key="link.href">
                            <Link
                                :href="link.href"
                                class="text-muted-foreground underline-offset-4 transition-colors hover:text-foreground hover:underline"
                            >
                                {{ link.label }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>
        </div>

        <div class="border-t border-sidebar-border/40">
            <div
                class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-3 px-6 py-5 text-sm text-muted-foreground"
            >
                <span>&copy; {{ year }} {{ name }}</span>

                <!-- Said plainly, and in the place people look for the small
                     print: the leaderboard is only worth something if it
                     cannot be bought. -->
                <span>Points are earned, never bought.</span>
            </div>
        </div>
    </footer>
</template>
