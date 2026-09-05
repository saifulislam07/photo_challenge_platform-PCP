<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import SectionHeading from '@/components/SectionHeading.vue';
import { Button } from '@/components/ui/button';
import { home, register } from '@/routes';
import { checkout } from '@/routes/membership';

type BenefitDefinition = {
    label: string;
    description: string;
    type: string;
};

type Plan = {
    slug: string;
    name: string;
    description: string | null;
    price: string;
    currency: string;
    duration_days: number;
    benefits: Record<string, number | boolean>;
};

type Current = {
    plan: string;
    status_label: string;
    ends_at: string | null;
};

defineProps<{
    plans: Plan[];
    catalogue: Record<string, BenefitDefinition>;
    /** null for a visitor: the page sells rather than reports. */
    current: Current | null;
}>();

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth.user));

const buy = (plan: Plan) => router.post(checkout(plan.slug).url);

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
              month: 'long',
              year: 'numeric',
          })
        : '';
</script>

<template>
    <Head title="Membership" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <header
            class="border-b border-sidebar-border/70 dark:border-sidebar-border"
        >
            <div
                class="mx-auto flex w-full max-w-4xl items-center justify-between gap-4 px-6 py-4"
            >
                <Link
                    :href="home().url"
                    class="flex items-center gap-2 font-semibold"
                >
                    <AppLogoIcon class="size-6" />
                    {{ page.props.name }}
                </Link>
            </div>
        </header>

        <main class="mx-auto w-full max-w-4xl flex-1 px-6 py-12">
            <SectionHeading title="Membership" />

            <p class="mt-4 max-w-2xl text-lg text-pretty text-muted-foreground">
                Membership buys you room to work — more drafts, no advertising,
                a profile you can make your own.
            </p>

            <!-- Said plainly, and on the page somebody is deciding on. The
                 leaderboard is only worth something if it cannot be bought. -->
            <p class="mt-3 max-w-2xl text-sm text-muted-foreground">
                It does not buy points, rank, or a better chance of being
                selected. Those are earned by uploading and decided by the
                judging panel, and no plan changes either.
            </p>

            <div
                v-if="current"
                class="mt-8 rounded-xl border border-primary bg-primary/5 p-4"
            >
                <p class="font-medium">
                    You are on {{ current.plan }} — {{ current.status_label }}
                </p>
                <p v-if="current.ends_at" class="text-sm text-muted-foreground">
                    Runs to {{ formatDate(current.ends_at) }}.
                </p>
            </div>

            <div
                v-if="plans.length === 0"
                class="mt-8 rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground dark:border-sidebar-border"
            >
                No plans are on sale at the moment. Everything on the platform
                works without one.
            </div>

            <div v-else class="mt-8 grid gap-6 sm:grid-cols-2">
                <div
                    v-for="plan in plans"
                    :key="plan.slug"
                    class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
                >
                    <div>
                        <h2 class="text-xl font-semibold">{{ plan.name }}</h2>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">
                            {{ plan.currency }} {{ plan.price }}
                            <span
                                class="text-sm font-normal text-muted-foreground"
                            >
                                / {{ plan.duration_days }} days
                            </span>
                        </p>
                    </div>

                    <p
                        v-if="plan.description"
                        class="text-sm text-muted-foreground"
                    >
                        {{ plan.description }}
                    </p>

                    <ul class="flex flex-col gap-2 text-sm">
                        <li
                            v-for="(value, key) in plan.benefits"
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

                    <Button v-if="signedIn" class="mt-auto" @click="buy(plan)">
                        {{ current ? 'Extend with this plan' : 'Subscribe' }}
                    </Button>
                    <Button v-else as-child class="mt-auto">
                        <Link :href="register().url">Join to subscribe</Link>
                    </Button>
                </div>
            </div>
        </main>

        <AppFooter />
    </div>
</template>
