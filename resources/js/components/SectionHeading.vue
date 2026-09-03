<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    title: string;
    /** Optional "see all" link, rendered to the right of the heading. */
    linkLabel?: string;
    linkHref?: string;
}>();
</script>

<template>
    <div class="flex items-end justify-between gap-4">
        <h2 class="text-2xl font-semibold">{{ title }}</h2>

        <Link
            v-if="linkLabel && linkHref"
            :href="linkHref"
            class="shrink-0 text-sm text-muted-foreground underline underline-offset-4"
        >
            {{ linkLabel }}
        </Link>
    </div>
</template>
