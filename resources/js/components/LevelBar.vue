<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    /** The tier name, from LevelSettings::for(). */
    name: string;
    /** The next tier up, or null at the top. */
    next: string | null;
    /** Points still to earn for it, or null at the top. */
    pointsToNext: number | null;
    /** The member's total, used to size the filled portion. */
    points: number;
}>();

/**
 * How far through the current tier the member is.
 *
 * The tier's own span is (points + points_to_next) - the threshold it opened
 * at, and the page is not told that threshold. What it is told is enough:
 * the remaining distance against the whole run to the next tier. At the top
 * tier there is nothing left to fill, so the bar reads full rather than empty
 * -- an empty bar for the highest rank would say exactly the wrong thing.
 */
const percent = computed(() => {
    if (props.next === null || props.pointsToNext === null) {
        return 100;
    }

    const span = props.points + props.pointsToNext;

    if (span <= 0) {
        return 0;
    }

    return Math.min(100, Math.round((props.points / span) * 100));
});
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <div class="flex items-baseline justify-between gap-2 text-sm">
            <span class="font-medium">{{ name }}</span>
            <span v-if="next" class="text-xs text-muted-foreground">
                {{ pointsToNext }} to {{ next }}
            </span>
            <span v-else class="text-xs text-muted-foreground">Top tier</span>
        </div>

        <div
            class="h-2 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            :aria-valuenow="percent"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="
                next ? `Progress towards ${next}` : `${name}, the top tier`
            "
        >
            <!-- motion-reduce: the fill animates on load, which is exactly the
                 kind of movement a reader who asked for less of it did not. -->
            <div
                class="h-full rounded-full bg-primary transition-[width] duration-700 motion-reduce:transition-none"
                :style="{ width: `${percent}%` }"
            />
        </div>
    </div>
</template>
