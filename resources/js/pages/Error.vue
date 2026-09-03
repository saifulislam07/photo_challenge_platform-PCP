<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { home, leaderboard } from '@/routes';
import { index as exhibitionsIndex } from '@/routes/exhibitions';

defineProps<{
    status: number;
    title: string;
    message: string;
}>();

const page = usePage();
</script>

<template>
    <Head :title="title" />

    <div
        class="flex min-h-screen flex-col items-center justify-center gap-6 bg-background px-6 text-center text-foreground"
    >
        <Link :href="home().url" class="flex items-center gap-2 font-semibold">
            <AppLogoIcon class="size-6" />
            {{ page.props.name }}
        </Link>

        <p class="text-6xl font-semibold text-muted-foreground tabular-nums">
            {{ status }}
        </p>

        <h1 class="text-2xl font-semibold">{{ title }}</h1>

        <p class="max-w-md text-pretty text-muted-foreground">{{ message }}</p>

        <!-- Three ways out, not one. Somebody who hit a dead link usually
             wanted something specific, and "go home" makes them start their
             search over from the top. -->
        <div class="flex flex-wrap items-center justify-center gap-3">
            <Link :href="home().url">
                <Button>Back to the front page</Button>
            </Link>
            <Link :href="exhibitionsIndex().url">
                <Button variant="outline">Exhibitions</Button>
            </Link>
            <Link :href="leaderboard().url">
                <Button variant="outline">Leaderboard</Button>
            </Link>
        </div>
    </div>
</template>
