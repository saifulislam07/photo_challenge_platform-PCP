<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

/**
 * What is not there, and what to do about it.
 *
 * Every empty state on the platform goes through this component so that none
 * of them can say "no data". An empty leaderboard on a new install is not a
 * failure, it is an invitation, and the difference is entirely in the wording.
 */
defineProps<{
    /** Why it is empty, in a sentence. */
    message: string;
    /** Where the reader can go to change that. */
    actionLabel?: string;
    actionHref?: string;
}>();
</script>

<template>
    <div
        class="flex flex-col items-start gap-3 rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
    >
        <p class="text-sm text-muted-foreground">{{ message }}</p>

        <Button v-if="actionLabel && actionHref" as-child size="sm">
            <Link :href="actionHref">{{ actionLabel }}</Link>
        </Button>
    </div>
</template>
