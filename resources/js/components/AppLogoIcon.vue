<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({
    inheritAttrs: false,
});

withDefaults(
    defineProps<{
        /**
         * Show the site's name beside the logo.
         *
         * On for the header and footer, where the logo is usually a mark that
         * means nothing on its own. Off where the brand is decoration next to
         * a page that already says what it is.
         *
         * With no logo the name is shown either way — it *is* the logo then,
         * which is why no call site prints it itself. One that did would show
         * the name twice on an install that has a logo, and the auth pages
         * would show nothing at all on one that does not.
         */
        wordmark?: boolean;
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
        wordmark: false,
        imageClass: 'h-8 w-auto object-contain',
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
        <img
            v-if="logo"
            :src="logo"
            :alt="wordmark ? '' : name"
            :class="imageClass"
        />

        <span v-if="wordmark || !logo" :class="textClass">{{ name }}</span>
    </span>
</template>
