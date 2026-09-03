<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        /** ISO 8601 instant the countdown runs down to. */
        to: string;
        /** Shown once the deadline has passed. */
        endedLabel?: string;
        /** Turns urgent below this many minutes remaining. */
        urgentBelowMinutes?: number;
    }>(),
    {
        endedLabel: 'Closed',
        urgentBelowMinutes: 60,
    },
);

/**
 * Seconds left, ticked locally rather than re-fetched.
 *
 * The deadline is an absolute instant from the server, so a clock that runs on
 * in the browser stays right as long as the two agree -- and a page left open
 * over a deadline rolls over to "Closed" on its own rather than lying until
 * somebody reloads it.
 */
const remaining = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

const recompute = () => {
    const ms = new Date(props.to).getTime() - Date.now();
    remaining.value = Number.isNaN(ms) ? 0 : Math.max(0, Math.floor(ms / 1000));
};

onMounted(() => {
    recompute();
    timer = setInterval(recompute, 1000);
});

onBeforeUnmount(() => clearInterval(timer));

const ended = computed(() => remaining.value <= 0);
const urgent = computed(
    () => !ended.value && remaining.value < props.urgentBelowMinutes * 60,
);

const parts = computed(() => {
    const total = remaining.value;

    return {
        days: Math.floor(total / 86400),
        hours: Math.floor((total % 86400) / 3600),
        minutes: Math.floor((total % 3600) / 60),
        seconds: total % 60,
    };
});

const pad = (n: number) => String(n).padStart(2, '0');

/**
 * Days are dropped once inside the last one, and seconds are only shown when
 * they mean something -- "3 days 04:12" reads better than a six-field clock,
 * and a seconds digit two days out is just noise moving on the page.
 */
const display = computed(() => {
    const { days, hours, minutes, seconds } = parts.value;

    if (days > 0) {
        return `${days}d ${pad(hours)}:${pad(minutes)}`;
    }

    return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
});

/**
 * Announced to screen readers by the minute, not by the second: a live region
 * that changes every second is unusable.
 */
const spoken = computed(() => {
    const { days, hours, minutes } = parts.value;

    if (days > 0) {
        return `${days} days ${hours} hours remaining`;
    }

    if (hours > 0) {
        return `${hours} hours ${minutes} minutes remaining`;
    }

    return `${minutes} minutes remaining`;
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 tabular-nums"
        :class="urgent ? 'text-destructive' : ''"
    >
        <span v-if="ended" class="text-muted-foreground">{{ endedLabel }}</span>

        <template v-else>
            <!-- The digits carry a second-by-second value that would flood a
                 live region, so they are hidden from it and a minute-grained
                 sentence is announced instead. -->
            <span aria-hidden="true">{{ display }}</span>
            <span class="sr-only" aria-live="polite">{{ spoken }}</span>
        </template>
    </span>
</template>
