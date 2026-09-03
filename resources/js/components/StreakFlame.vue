<script setup lang="ts">
import { Flame } from '@lucide/vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        current: number;
        longest?: number;
        size?: 'sm' | 'lg';
    }>(),
    { size: 'sm' },
);

/**
 * A cold streak is grey, not orange.
 *
 * Zero is the common case for somebody who missed yesterday, and showing it in
 * the same flame colour as a live run would make the number meaningless at a
 * glance -- which is the only way anybody reads it.
 */
const lit = computed(() => props.current > 0);
</script>

<template>
    <div class="flex items-center gap-2">
        <Flame
            :class="[
                size === 'lg' ? 'size-6' : 'size-4',
                lit ? 'text-orange-500' : 'text-muted-foreground',
            ]"
            aria-hidden="true"
        />

        <div class="flex flex-col leading-tight">
            <span
                class="font-semibold tabular-nums"
                :class="size === 'lg' ? 'text-2xl' : 'text-sm'"
            >
                {{ current }}
                <span class="text-xs font-normal text-muted-foreground">
                    {{ current === 1 ? 'day' : 'days' }}
                </span>
            </span>

            <span
                v-if="longest !== undefined && longest > current"
                class="text-xs text-muted-foreground"
            >
                best {{ longest }}
            </span>
        </div>
    </div>
</template>
