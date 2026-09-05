<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

const page = usePage();

/**
 * The logo an admin uploaded on Settings → General, if there is one.
 *
 * When there is none this renders **nothing at all**, and every call site is
 * left showing the site's name on its own — a wordmark. That beats shipping
 * the starter kit's generic mark on a photography platform, and an install
 * that has never uploaded a logo still looks deliberate rather than unfinished.
 */
const logo = computed<string | null>(
    () =>
        (page.props.brand as { logo: string | null } | undefined)?.logo ?? null,
);

const name = computed(() => String(page.props.name ?? ''));
</script>

<template>
    <!-- object-contain: an admin's artwork is whatever shape they made it, and
         cropping their logo to fit a square is not ours to do. -->
    <img
        v-if="logo"
        :src="logo"
        :alt="name"
        :class="className"
        v-bind="$attrs"
        class="object-contain"
    />
</template>
