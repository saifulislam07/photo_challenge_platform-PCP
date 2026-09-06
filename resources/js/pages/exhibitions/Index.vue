<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import { today as challengeToday } from '@/routes/challenge';
import { gallery, index as exhibitionsIndex, show } from '@/routes/exhibitions';

type Exhibition = {
    slug: string;
    title: string;
    theme: string;
    status: string;
    status_label: string;
    is_open: boolean;
    cover_url: string | null;
    submission_start_at: string;
    submission_end_at: string;
    submitted_count: number;
    selected_count: number;
};

defineProps<{
    exhibitions: {
        data: Exhibition[];
        current_page: number;
        last_page: number;
        total: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exhibitions', href: exhibitionsIndex() }],
    },
});

// A show with selected work leads to its gallery -- that is what a visitor
// browsing the archive came to see. One still in progress leads to the brief.
const destinationFor = (exhibition: Exhibition) =>
    exhibition.selected_count > 0
        ? gallery(exhibition.slug).url
        : show(exhibition.slug).url;

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
</script>

<template>
    <Head title="Exhibitions" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Exhibitions"
            description="Curated shows. Submit your best work against the theme."
        />

        <EmptyState
            v-if="exhibitions.total === 0"
            message="No exhibitions have been published yet. The daily challenge is running in the meantime, and the points you earn there carry over."
            action-label="Today's challenge"
            :action-href="challengeToday().url"
        />

        <div
            v-else
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <Link
                v-for="exhibition in exhibitions.data"
                :key="exhibition.slug"
                :href="destinationFor(exhibition)"
                class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 transition-colors hover:border-primary/50 dark:border-sidebar-border"
            >
                <img
                    v-if="exhibition.cover_url"
                    :src="exhibition.cover_url"
                    alt=""
                    class="aspect-[3/2] w-full object-cover"
                />
                <div
                    v-else
                    class="aspect-[3/2] w-full bg-muted"
                    aria-hidden="true"
                />

                <div class="flex flex-1 flex-col gap-1 p-4">
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="
                                exhibition.is_open
                                    ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            {{
                                exhibition.is_open
                                    ? 'Open'
                                    : exhibition.status_label
                            }}
                        </span>
                        <span class="text-xs text-muted-foreground">
                            {{
                                exhibition.selected_count > 0
                                    ? `${exhibition.selected_count} selected`
                                    : `${exhibition.submitted_count} entries`
                            }}
                        </span>
                    </div>

                    <p class="font-medium">{{ exhibition.title }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ exhibition.theme }}
                    </p>
                    <p class="mt-auto pt-2 text-xs text-muted-foreground">
                        {{ exhibition.is_open ? 'Closes' : 'Closed' }}
                        {{ formatDate(exhibition.submission_end_at) }}
                    </p>
                </div>
            </Link>
        </div>

        <nav
            v-if="exhibitions.last_page > 1"
            class="text-sm text-muted-foreground"
        >
            Page {{ exhibitions.current_page }} of {{ exhibitions.last_page }}
        </nav>
    </div>
</template>
