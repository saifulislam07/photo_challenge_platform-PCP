<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import { points as pointsRoute, today as todayRoute } from '@/routes/challenge';

type Entry = {
    id: number;
    points: number;
    reason: string;
    reason_label: string;
    created_at: string | null;
};

type Paginated = {
    data: Entry[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

defineProps<{
    entries: Paginated;
    total_points: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Points', href: pointsRoute() }],
    },
});

// Laravel's paginator ships its labels with HTML entities in them
// ("&laquo; Previous"). Decoded here rather than rendered with v-html, which
// would hand the paginator's output straight to the DOM parser.
const pageLabel = (raw: string) =>
    raw
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .trim();

const formatDate = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '—';
</script>

<template>
    <Head title="Points" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Points"
            description="Every point you have earned or lost, and why."
        />

        <div
            class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
        >
            <p class="text-sm text-muted-foreground">Current total</p>
            <p class="text-3xl font-semibold">{{ total_points }}</p>
        </div>

        <EmptyState
            v-if="entries.total === 0"
            message="Nothing here yet. Your first upload writes the first entry, and every entry after it stays on the record."
            action-label="Upload today's photo"
            :action-href="todayRoute().url"
        />

        <!-- Wide content scrolls inside its own container so the page body
             never scrolls sideways on a phone. -->
        <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground">
                    <tr class="border-b border-sidebar-border/70">
                        <th class="py-2 pr-4 font-medium">When</th>
                        <th class="py-2 pr-4 font-medium">Reason</th>
                        <th class="py-2 text-right font-medium">Points</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="entry in entries.data"
                        :key="entry.id"
                        class="border-b border-sidebar-border/40"
                    >
                        <td class="py-2 pr-4 whitespace-nowrap">
                            {{ formatDate(entry.created_at) }}
                        </td>
                        <td class="py-2 pr-4">{{ entry.reason_label }}</td>
                        <td
                            class="py-2 text-right font-medium whitespace-nowrap"
                            :class="
                                entry.points >= 0
                                    ? 'text-green-600 dark:text-green-500'
                                    : 'text-red-600 dark:text-red-500'
                            "
                        >
                            {{ entry.points >= 0 ? '+' : '' }}{{ entry.points }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="entries.links.length > 3" class="flex flex-wrap gap-1">
            <template v-for="link in entries.links" :key="link.label">
                <span
                    v-if="!link.url"
                    class="rounded-md px-3 py-1 text-sm text-muted-foreground"
                >
                    {{ pageLabel(link.label) }}
                </span>
                <Link
                    v-else
                    :href="link.url"
                    class="rounded-md px-3 py-1 text-sm"
                    :class="
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-muted'
                    "
                >
                    {{ pageLabel(link.label) }}
                </Link>
            </template>
        </nav>
    </div>
</template>
