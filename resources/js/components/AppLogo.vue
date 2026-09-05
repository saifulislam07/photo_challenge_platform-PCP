<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
</script>

<template>
    <!-- The mark and the wordmark are the same component now: with a logo it
         is the image, without one it is the site's name. Printing the name
         beside it here would show it twice on an install that has a logo. -->
    <div class="grid min-w-0 flex-1 text-left text-sm">
        <AppLogoIcon
            wordmark
            class="min-w-0"
            image-class="h-8 w-auto max-w-full shrink-0 object-contain"
            text-class="truncate leading-tight font-semibold"
        />
    </div>
</template>
