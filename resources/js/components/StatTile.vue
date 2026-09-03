<script setup lang="ts">
withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        /** The line under the number: rank, remainder, unit. */
        hint?: string;
        /** Draws the eye on a page of otherwise equal tiles. */
        accent?: 'none' | 'gold' | 'sky' | 'flame';
    }>(),
    { accent: 'none' },
);

const accents: Record<string, string> = {
    none: '',
    gold: 'text-amber-600 dark:text-amber-400',
    sky: 'text-sky-600 dark:text-sky-400',
    flame: 'text-orange-600 dark:text-orange-400',
};
</script>

<template>
    <div
        class="flex flex-col rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
    >
        <p class="text-sm text-muted-foreground">{{ label }}</p>
        <p class="text-2xl font-semibold tabular-nums" :class="accents[accent]">
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-xs text-muted-foreground">{{ hint }}</p>
    </div>
</template>
