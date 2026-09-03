<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { follow } from '@/routes/community';
import { gallery } from '@/routes/exhibitions';

type Level = {
    name: string;
    next: string | null;
    points_to_next: number | null;
};

type Photographer = {
    id: number;
    name: string;
    bio: string | null;
    avatar_url: string | null;
    points: number;
    current_streak: number;
    longest_streak: number;
    level: Level;
    rank: number | null;
    followers: number;
    following: number;
};

type Badge = {
    slug: string | null;
    name: string | null;
    description: string | null;
    awarded_at: string;
};

type SelectedWork = {
    id: number;
    caption: string | null;
    photo_url: string | null;
    exhibition_slug: string | null;
    exhibition_title: string | null;
};

const props = defineProps<{
    photographer: Photographer;
    badges: Badge[];
    selected: SelectedWork[];
    /** null for a visitor, and for the member looking at their own page. */
    is_following: boolean | null;
    is_self: boolean;
}>();

const toggleFollow = () =>
    router.post(
        follow(props.photographer.id).url,
        {},
        { preserveScroll: true },
    );

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        month: 'short',
        year: 'numeric',
    });
</script>

<template>
    <Head :title="photographer.name" />

    <div class="flex flex-col gap-8 p-4">
        <!-- Identity ----------------------------------------------------- -->
        <section class="flex flex-wrap items-start gap-6">
            <img
                v-if="photographer.avatar_url"
                :src="photographer.avatar_url"
                :alt="photographer.name"
                class="size-24 rounded-full object-cover"
            />
            <div
                v-else
                class="flex size-24 items-center justify-center rounded-full bg-muted text-2xl font-semibold text-muted-foreground"
                aria-hidden="true"
            >
                {{ photographer.name.charAt(0) }}
            </div>

            <div class="flex flex-1 flex-col gap-2">
                <Heading
                    variant="small"
                    :title="photographer.name"
                    :description="photographer.level.name"
                />

                <p
                    v-if="photographer.bio"
                    class="max-w-2xl text-muted-foreground"
                >
                    {{ photographer.bio }}
                </p>

                <p class="text-sm text-muted-foreground">
                    {{ photographer.followers }} followers &middot;
                    {{ photographer.following }} following
                </p>
            </div>

            <!-- Absent rather than disabled for a visitor or for your own
                 page: a greyed-out button explains itself less well than no
                 button at all. -->
            <Button
                v-if="is_following !== null"
                :variant="is_following ? 'outline' : 'default'"
                @click="toggleFollow"
            >
                {{ is_following ? 'Following' : 'Follow' }}
            </Button>
        </section>

        <!-- Standing ----------------------------------------------------- -->
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-sidebar-border/70 p-4">
                <p class="text-sm text-muted-foreground">Points</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ photographer.points }}
                </p>
                <p
                    v-if="photographer.rank"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    #{{ photographer.rank }} all time
                </p>
            </div>

            <div class="rounded-xl border border-sidebar-border/70 p-4">
                <p class="text-sm text-muted-foreground">Level</p>
                <p class="text-2xl font-semibold">
                    {{ photographer.level.name }}
                </p>
                <p
                    v-if="photographer.level.next"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{ photographer.level.points_to_next }} to
                    {{ photographer.level.next }}
                </p>
            </div>

            <div class="rounded-xl border border-sidebar-border/70 p-4">
                <p class="text-sm text-muted-foreground">Current streak</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ photographer.current_streak }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ photographer.current_streak === 1 ? 'day' : 'days' }}
                </p>
            </div>

            <div class="rounded-xl border border-sidebar-border/70 p-4">
                <p class="text-sm text-muted-foreground">Longest streak</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ photographer.longest_streak }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ photographer.longest_streak === 1 ? 'day' : 'days' }}
                </p>
            </div>
        </section>

        <!-- Badges ------------------------------------------------------- -->
        <section v-if="badges.length > 0" class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">Badges</h2>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="badge in badges"
                    :key="badge.slug ?? badge.awarded_at"
                    class="rounded-xl border border-sidebar-border/70 p-4"
                >
                    <p class="font-medium">{{ badge.name }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ badge.description }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Earned {{ formatDate(badge.awarded_at) }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Work --------------------------------------------------------- -->
        <section class="flex flex-col gap-3">
            <h2 class="text-lg font-medium">Exhibited work</h2>

            <div
                v-if="selected.length === 0"
                class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground"
            >
                {{
                    is_self
                        ? 'None of your work has been selected for an exhibition yet.'
                        : 'No work selected for an exhibition yet.'
                }}
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-3 lg:grid-cols-4">
                <component
                    :is="work.exhibition_slug ? Link : 'div'"
                    v-for="work in selected"
                    :key="work.id"
                    :href="
                        work.exhibition_slug
                            ? gallery(work.exhibition_slug).url
                            : undefined
                    "
                    class="overflow-hidden rounded-xl border border-sidebar-border/70 transition-colors hover:border-primary/50"
                >
                    <img
                        v-if="work.photo_url"
                        :src="work.photo_url"
                        :alt="work.caption ?? 'Exhibited photograph'"
                        loading="lazy"
                        class="aspect-square w-full object-cover"
                    />
                    <p
                        v-if="work.exhibition_title"
                        class="p-3 text-xs text-muted-foreground"
                    >
                        {{ work.exhibition_title }}
                    </p>
                </component>
            </div>
        </section>
    </div>
</template>
