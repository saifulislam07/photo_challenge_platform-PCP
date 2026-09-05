<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdSlot from '@/components/AdSlot.vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { leaderboard } from '@/routes';
import { today as challengeToday } from '@/routes/challenge';
import { show as photographerShow } from '@/routes/photographers';

type Entry = {
    rank: number;
    user_id: number;
    name: string;
    points: number;
};

type Me = {
    rank: number;
    user_id: number;
    points: number;
} | null;

const props = defineProps<{
    scope: 'all-time' | 'monthly';
    month: string;
    months: string[];
    entries: {
        data: Entry[];
        current_page: number;
        last_page: number;
        total: number;
    };
    me: Me;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Leaderboard', href: leaderboard() }],
    },
});

/** Is the signed-in member's row already visible on this page? */
const meIsOnThisPage = computed(
    () =>
        props.me !== null &&
        props.entries.data.some((entry) => entry.user_id === props.me?.user_id),
);

const monthLabel = (month: string) =>
    new Date(`${month}-01T00:00:00`).toLocaleDateString(undefined, {
        month: 'long',
        year: 'numeric',
    });

const go = (params: Record<string, string | number>) =>
    router.get(leaderboard().url, params, {
        preserveScroll: true,
        preserveState: true,
    });

const showScope = (scope: 'all-time' | 'monthly') =>
    go(scope === 'monthly' ? { scope, month: props.month } : { scope });

const showMonth = (month: string) => go({ scope: 'monthly', month });

const showPage = (page: number) =>
    go(
        props.scope === 'monthly'
            ? { scope: props.scope, month: props.month, page }
            : { scope: props.scope, page },
    );
</script>

<template>
    <Head title="Leaderboard" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Leaderboard"
            description="Every point earned, ranked."
        />

        <div class="flex flex-wrap items-center gap-3">
            <div
                class="flex gap-1 rounded-lg border border-sidebar-border/70 p-1"
            >
                <Button
                    v-for="option in ['all-time', 'monthly'] as const"
                    :key="option"
                    :variant="scope === option ? 'default' : 'ghost'"
                    size="sm"
                    @click="showScope(option)"
                >
                    {{ option === 'all-time' ? 'All time' : 'Monthly' }}
                </Button>
            </div>

            <Select
                v-if="scope === 'monthly' && months.length > 0"
                :model-value="month"
                @update:model-value="(value) => showMonth(String(value))"
            >
                <SelectTrigger class="w-56">
                    <SelectValue :placeholder="monthLabel(month)" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem v-for="m in months" :key="m" :value="m">
                        {{ monthLabel(m) }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <!-- Pinned above the table when the member's own row is not on the
             page they are looking at -- the whole reason for computing their
             rank separately instead of hunting for it in the listing. -->
        <div
            v-if="me && !meIsOnThisPage"
            class="flex items-center justify-between rounded-xl border border-primary/40 bg-primary/5 px-4 py-3"
        >
            <span class="text-sm font-medium">
                You are #{{ me.rank }} of {{ entries.total }}
            </span>
            <span class="font-semibold">{{ me.points }}</span>
        </div>

        <AdSlot position="leaderboard_page" />

        <EmptyState
            v-if="entries.total === 0"
            :message="`No points have been earned ${scope === 'monthly' ? `in ${monthLabel(month)}` : 'yet'}. The board fills as soon as people start uploading.`"
            action-label="Today's challenge"
            :action-href="challengeToday().url"
        />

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
                        v-for="entry in entries.data"
                        :key="entry.user_id"
                        class="border-b border-sidebar-border/40"
                        :class="
                            me && entry.user_id === me.user_id
                                ? 'bg-primary/5 font-medium'
                                : ''
                        "
                    >
                        <td class="py-2 pr-4 tabular-nums">{{ entry.rank }}</td>
                        <td class="py-2 pr-4">
                            <Link
                                :href="photographerShow(entry.user_id).url"
                                class="underline-offset-4 hover:underline"
                            >
                                {{ entry.name }}
                            </Link>
                            <span
                                v-if="me && entry.user_id === me.user_id"
                                class="ml-1 text-xs text-muted-foreground"
                                >(you)</span
                            >
                        </td>
                        <td class="py-2 text-right font-medium tabular-nums">
                            {{ entry.points }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav
            v-if="entries.last_page > 1"
            class="flex flex-wrap items-center gap-2"
        >
            <Button
                size="sm"
                variant="outline"
                :disabled="entries.current_page === 1"
                @click="showPage(entries.current_page - 1)"
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground">
                Page {{ entries.current_page }} of {{ entries.last_page }}
            </span>
            <Button
                size="sm"
                variant="outline"
                :disabled="entries.current_page === entries.last_page"
                @click="showPage(entries.current_page + 1)"
            >
                Next
            </Button>
        </nav>
    </div>
</template>
