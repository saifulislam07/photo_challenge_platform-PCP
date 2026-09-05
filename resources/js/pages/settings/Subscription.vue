<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index as membershipIndex } from '@/routes/membership';
import { cancel, edit } from '@/routes/subscription';

type BenefitDefinition = {
    label: string;
    description: string;
    type: string;
};

type Current = {
    id: number;
    plan: string;
    status: string;
    status_label: string;
    ends_at: string | null;
    benefits: Record<string, number | boolean>;
};

type HistoryRow = {
    id: number;
    plan: string;
    status: string;
    status_label: string;
    starts_at: string | null;
    ends_at: string | null;
};

defineProps<{
    current: Current | null;
    history: HistoryRow[];
    catalogue: Record<string, BenefitDefinition>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Subscription', href: edit() }] },
});

const cancelSubscription = (id: number) => router.post(cancel(id).url);

const describe = (
    key: string,
    value: number | boolean,
    catalogue: Record<string, BenefitDefinition>,
) => {
    const definition = catalogue[key];

    if (!definition) {
        return key;
    }

    return typeof value === 'number'
        ? `${value} ${definition.label.toLowerCase()}`
        : definition.label;
};

const formatDate = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleDateString(undefined, {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          })
        : '—';
</script>

<template>
    <Head title="Subscription" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Subscription"
            description="What you are on, and what it grants."
        />

        <EmptyState
            v-if="!current"
            message="You are not subscribed. Everything on the platform works without a membership — a plan buys room to work, not a better place on the board."
            action-label="See the plans"
            :action-href="membershipIndex().url"
        />

        <div
            v-else
            class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="text-lg font-medium">{{ current.plan }}</p>
                <span class="text-sm text-muted-foreground">
                    {{ current.status_label }}
                </span>
            </div>

            <p v-if="current.ends_at" class="text-sm text-muted-foreground">
                Runs to {{ formatDate(current.ends_at) }}.
            </p>

            <ul class="flex flex-col gap-2 text-sm">
                <li
                    v-for="(value, key) in current.benefits"
                    :key="key"
                    class="flex items-center gap-2"
                >
                    <Check
                        class="size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    {{ describe(key, value, catalogue) }}
                </li>
            </ul>

            <div class="flex flex-wrap gap-3">
                <Button as-child variant="outline" size="sm">
                    <Link :href="membershipIndex().url">Change plan</Link>
                </Button>
                <!-- Cancelling leaves the end date alone: somebody who
                     cancels has paid to the end of their term. -->
                <Button
                    v-if="current.status === 'active'"
                    variant="outline"
                    size="sm"
                    @click="cancelSubscription(current.id)"
                >
                    Cancel
                </Button>
            </div>

            <p class="text-xs text-muted-foreground">
                Cancelling keeps your benefits to the end of the term you have
                already paid for.
            </p>
        </div>

        <section v-if="history.length > 0" class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">History</h2>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr class="border-b border-sidebar-border/70">
                            <th class="py-2 pr-4 font-medium">Plan</th>
                            <th class="py-2 pr-4 font-medium">From</th>
                            <th class="py-2 pr-4 font-medium">To</th>
                            <th class="py-2 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in history"
                            :key="row.id"
                            class="border-b border-sidebar-border/40"
                        >
                            <td class="py-2 pr-4">{{ row.plan }}</td>
                            <td class="py-2 pr-4 text-muted-foreground">
                                {{ formatDate(row.starts_at) }}
                            </td>
                            <td class="py-2 pr-4 text-muted-foreground">
                                {{ formatDate(row.ends_at) }}
                            </td>
                            <td class="py-2 text-muted-foreground">
                                {{ row.status_label }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
