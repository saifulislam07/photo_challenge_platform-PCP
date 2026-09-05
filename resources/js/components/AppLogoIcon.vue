<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({
    inheritAttrs: false,
});

withDefaults(
    defineProps<{
        /**
         * How the uploaded logo is sized.
         *
         * A height plus `w-auto`, never a square: a logo is whatever shape its
         * designer made it, and `size-6` on a wide one letterboxes it into a
         * 24px box until it is unreadable.
         */
        imageClass?: string;
        /** How the site name is styled. */
        textClass?: string;
    }>(),
    {
        imageClass: 'h-11 w-auto object-contain',
        textClass: 'font-semibold whitespace-nowrap',
    },
);

const page = usePage();

/** The logo an admin uploaded on Settings → General, if there is one. */
const logo = computed<string | null>(
    () =>
        (page.props.brand as { logo: string | null } | undefined)?.logo ?? null,
);

const name = computed(() => String(page.props.name ?? ''));
</script>

<template>
    <span class="inline-flex items-center gap-2" v-bind="$attrs">
        <img v-if="logo" :src="logo" :alt="name" :class="imageClass" />

        <!-- No logo: the site's name *is* the logo. No call site prints the
             name itself, or an install with a logo would show it twice --
             which is exactly what a logo containing its own wordmark did. -->
        <span v-else :class="textClass">{{ name }}</span>
    </span>
</template>
