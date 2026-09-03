<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

withDefaults(
    defineProps<{
        name: string;
        /** What earns it. Shown on hover and to screen readers. */
        description?: string | null;
        icon?: string | null;
        /**
         * False dims the chip. An unearned badge is shown, not hidden: knowing
         * what is next is most of why anybody chases one.
         */
        earned?: boolean;
    }>(),
    { earned: true },
);
</script>

<template>
    <Tooltip>
        <TooltipTrigger as-child>
            <div
                class="flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm"
                :class="
                    earned
                        ? 'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100'
                        : 'border-sidebar-border/70 text-muted-foreground opacity-60'
                "
            >
                <span v-if="icon" aria-hidden="true">{{ icon }}</span>
                <span class="font-medium">{{ name }}</span>
                <span v-if="!earned" class="sr-only">(not yet earned)</span>
            </div>
        </TooltipTrigger>

        <TooltipContent v-if="description">{{ description }}</TooltipContent>
    </Tooltip>
</template>
