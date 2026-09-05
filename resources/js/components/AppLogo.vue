<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();

const name = computed(() => page.props.name);

/**
 * The coloured tile behind the built-in mark is part of that mark, not part of
 * the layout: an uploaded logo has its own background and colours, and putting
 * it on a primary-coloured square would fight both.
 */
const hasOwnLogo = computed(() =>
    Boolean((page.props.brand as { logo: string | null } | undefined)?.logo),
);
</script>

<template>
    <div
        class="flex aspect-square size-8 items-center justify-center rounded-md"
        :class="
            hasOwnLogo
                ? ''
                : 'bg-sidebar-primary text-sidebar-primary-foreground'
        "
    >
        <AppLogoIcon
            :class="
                hasOwnLogo
                    ? 'size-8'
                    : 'size-5 fill-current text-white dark:text-black'
            "
        />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>
