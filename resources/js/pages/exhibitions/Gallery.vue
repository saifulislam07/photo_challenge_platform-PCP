<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { index as exhibitionsIndex, show } from '@/routes/exhibitions';

type Entry = {
    id: number;
    caption: string | null;
    photographer: string;
    photo_url: string | null;
    thumbnail_url: string | null;
    judges_choice: boolean;
    peoples_choice: boolean;
};

type Exhibition = {
    slug: string;
    title: string;
    theme: string;
    description: string | null;
    cover_url: string | null;
    status_label: string;
    submission_end_at: string;
};

defineProps<{
    exhibition: Exhibition;
    entries: Entry[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exhibitions', href: exhibitionsIndex() }],
    },
});
</script>

<template>
    <Head :title="`${exhibition.title} — Gallery`" />

    <div class="flex flex-col gap-6 p-4">
        <img
            v-if="exhibition.cover_url"
            :src="exhibition.cover_url"
            alt=""
            class="max-h-80 w-full rounded-xl object-cover"
        />

        <Heading
            variant="small"
            :title="exhibition.title"
            :description="exhibition.theme"
        />

        <!-- Admin-authored rich text; only staff can write it. -->
        <div
            v-if="exhibition.description"
            class="prose prose-sm dark:prose-invert max-w-none"
            v-html="exhibition.description"
        />

        <div
            v-if="entries.length === 0"
            class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground dark:border-sidebar-border"
        >
            No work has been selected for this exhibition yet.
            <Link
                :href="show(exhibition.slug).url"
                class="underline underline-offset-4"
            >
                See the brief
            </Link>
        </div>

        <div v-else class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <figure
                v-for="entry in entries"
                :key="entry.id"
                class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
            >
                <img
                    v-if="entry.photo_url"
                    :src="entry.photo_url"
                    :alt="
                        entry.caption ?? `Photograph by ${entry.photographer}`
                    "
                    loading="lazy"
                    class="aspect-square w-full object-cover"
                />

                <figcaption class="flex flex-col gap-2 p-4">
                    <div
                        v-if="entry.judges_choice || entry.peoples_choice"
                        class="flex flex-wrap gap-2"
                    >
                        <span
                            v-if="entry.judges_choice"
                            class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200"
                        >
                            Judges' Choice
                        </span>
                        <!-- Filled in by Phase 8's voting; until then the flag
                             is never set and this never renders. -->
                        <span
                            v-if="entry.peoples_choice"
                            class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-900 dark:bg-sky-900/40 dark:text-sky-200"
                        >
                            People's Choice
                        </span>
                    </div>

                    <p class="font-medium">{{ entry.photographer }}</p>
                    <p
                        v-if="entry.caption"
                        class="text-sm text-muted-foreground"
                    >
                        {{ entry.caption }}
                    </p>
                </figcaption>
            </figure>
        </div>
    </div>
</template>
