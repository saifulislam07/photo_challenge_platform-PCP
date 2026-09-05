<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();

const name = computed(() => page.props.name);

/**
 * With no uploaded logo the mark is dropped entirely and the name stands on
 * its own. The coloured tile belongs to a mark, not to the layout — an empty
 * tile beside a wordmark is a hole where something used to be.
 */
const hasLogo = computed(() =>
    Boolean((page.props.brand as { logo: string | null } | undefined)?.logo),
);
</script>

<template>
    <div
        v-if="hasLogo"
        class="flex aspect-square size-8 items-center justify-center rounded-md"
    >
        <AppLogoIcon class="size-8" />
    </div>

    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>
