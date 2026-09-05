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
 * Null renders the built-in mark below, so a platform that has never uploaded
 * one still has a logo rather than a gap — and the uploaded one reaches every
 * page that shows a logo without any of them being told about it.
 */
const logo = computed<string | null>(
    () =>
        (page.props.brand as { logo: string | null } | undefined)?.logo ?? null,
);

const name = computed(() => String(page.props.name ?? ''));
</script>

<template>
    <!-- object-contain: an admin's artwork is whatever shape they made it, and
         cropping their logo to a square is not ours to do. -->
    <img
        v-if="logo"
        :src="logo"
        :alt="name"
        :class="className"
        v-bind="$attrs"
        class="object-contain"
    />

    <svg
        v-else
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 42"
        :class="className"
        v-bind="$attrs"
    >
        <path
            fill="currentColor"
            fill-rule="evenodd"
            clip-rule="evenodd"
            d="M17.2 5.633 8.6.855 0 5.633v26.51l16.2 9 16.2-9v-8.442l7.6-4.223V9.856l-8.6-4.777-8.6 4.777V18.3l-5.6 3.111V5.633ZM38 18.301l-5.6 3.11v-6.157l5.6-3.11V18.3Zm-1.06-7.856-5.54 3.078-5.54-3.079 5.54-3.078 5.54 3.079ZM24.8 18.3v-6.157l5.6 3.111v6.158L24.8 18.3Zm-1 1.732 5.54 3.078-13.14 7.302-5.54-3.078 13.14-7.3v-.002Zm-16.2 7.89 7.6 4.222V38.3L2 30.966V7.92l5.6 3.111v16.892ZM8.6 9.3 3.06 6.222 8.6 3.143l5.54 3.08L8.6 9.3Zm21.8 15.51-13.2 7.334V38.3l13.2-7.334v-6.156ZM9.6 11.034l5.6-3.11v14.6l-5.6 3.11v-14.6Z"
        />
    </svg>
</template>
