<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
// Aliased: the page also receives an `awards` prop, and an unaliased
// import would shadow it inside the template.
import { awards as awardsRoute } from '@/routes';

type Standing = {
    rank: number;
    user_id: number;
    name: string;
    points: number;
};

type Award = {
    id: number;
    title: string;
    description: string | null;
    recipient: string;
};

defineProps<{
    year: number;
    years: number[];
    standings: Standing[];
    awards: Award[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Awards', href: awardsRoute() }],
    },
});

const showYear = (year: number) => router.get(awardsRoute(year).url);
</script>

<template>
    <Head :title="`${year} Awards`" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            :title="`${year} Awards`"
            description="The year's standings, and the prizes that were given."
        />

        <div v-if="years.length > 1" class="flex flex-wrap gap-1">
            <Button
                v-for="option in years"
                :key="option"
                size="sm"
                :variant="option === year ? 'default' : 'ghost'"
                @click="showYear(option)"
            >
                {{ option }}
            </Button>
        </div>

        <!-- Two lists, deliberately not merged. The standings come from the
             ledger; the prizes are somebody's decision. They are allowed to
             disagree, and often will. -->
        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">Prizes</h2>

            <div
                v-if="awards.length === 0"
                class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground dark:border-sidebar-border"
            >
                No prizes have been recorded for {{ year }}. The standings
                beside this list are complete either way — they come from the
                ledger, not from anybody's decision.
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2">
                <div
                    v-for="award in awards"
                    :key="award.id"
                    class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                >
                    <p class="text-sm text-muted-foreground">
                        {{ award.title }}
                    </p>
                    <p class="text-lg font-semibold">{{ award.recipient }}</p>
                    <p
                        v-if="award.description"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        {{ award.description }}
                    </p>
                </div>
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">{{ year }} standings</h2>

            <div
                v-if="standings.length === 0"
                class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground dark:border-sidebar-border"
            >
                Nobody earned points in {{ year }}.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr class="border-b border-sidebar-border/70">
                            <th class="w-16 py-2 pr-4 font-medium">#</th>
                            <th class="py-2 pr-4 font-medium">Photographer</th>
                            <th class="py-2 text-right font-medium">Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in standings"
                            :key="row.user_id"
                            class="border-b border-sidebar-border/40"
                        >
                            <td class="py-2 pr-4 tabular-nums">
                                {{ row.rank }}
                            </td>
                            <td class="py-2 pr-4">{{ row.name }}</td>
                            <td
                                class="py-2 text-right font-medium tabular-nums"
                            >
                                {{ row.points }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
