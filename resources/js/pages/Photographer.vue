<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import BadgeChip from '@/components/BadgeChip.vue';
import Heading from '@/components/Heading.vue';
import LevelBar from '@/components/LevelBar.vue';
import SectionHeading from '@/components/SectionHeading.vue';
import StatTile from '@/components/StatTile.vue';
import StreakFlame from '@/components/StreakFlame.vue';
import { Button } from '@/components/ui/button';
import { TooltipProvider } from '@/components/ui/tooltip';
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

type RecentUpload = {
    id: number;
    caption: string | null;
    photo_url: string | null;
    uploaded_on: string;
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
    recent: RecentUpload[];
    /** False means they opted out, which is not the same as having none. */
    shares_daily_photos: boolean;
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

    <TooltipProvider :delay-duration="200">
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
                <StatTile
                    label="Points"
                    :value="photographer.points.toLocaleString()"
                    :hint="
                        photographer.rank
                            ? `#${photographer.rank} all time`
                            : undefined
                    "
                />

                <div
                    class="flex flex-col justify-center rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                >
                    <LevelBar
                        :name="photographer.level.name"
                        :next="photographer.level.next"
                        :points-to-next="photographer.level.points_to_next"
                        :points="photographer.points"
                    />
                </div>

                <div
                    class="flex flex-col justify-center rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                >
                    <p class="mb-1 text-sm text-muted-foreground">Streak</p>
                    <StreakFlame
                        :current="photographer.current_streak"
                        :longest="photographer.longest_streak"
                        size="lg"
                    />
                </div>

                <StatTile
                    label="All-time rank"
                    :value="photographer.rank ? `#${photographer.rank}` : '—'"
                    :hint="photographer.rank ? undefined : 'No points yet'"
                    accent="gold"
                />
            </section>

            <!-- Badges ------------------------------------------------------- -->
            <section v-if="badges.length > 0" class="flex flex-col gap-3">
                <SectionHeading title="Badges" />

                <div class="flex flex-wrap gap-3">
                    <BadgeChip
                        v-for="badge in badges"
                        :key="badge.slug ?? badge.awarded_at"
                        :name="badge.name ?? 'Badge'"
                        :description="
                            badge.description
                                ? `${badge.description} — earned ${formatDate(badge.awarded_at)}`
                                : `Earned ${formatDate(badge.awarded_at)}`
                        "
                    />
                </div>
            </section>

            <!-- Daily work ----------------------------------------------------
             Separated from the exhibited work rather than mixed in: these
             are the everyday frames, and putting them beside selected work
             would flatten the distinction the platform is built on. -->
            <section class="flex flex-col gap-3">
                <SectionHeading title="Recent photographs" />

                <div
                    v-if="!shares_daily_photos"
                    class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground dark:border-sidebar-border"
                >
                    <!-- A choice, not an absence. Saying "nothing uploaded yet"
                     here would misrepresent somebody else's work. -->
                    {{
                        is_self
                            ? 'Your daily photographs are hidden. You can change that in your profile settings.'
                            : 'This photographer keeps their daily photographs private.'
                    }}
                </div>

                <div
                    v-else-if="recent.length === 0"
                    class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground dark:border-sidebar-border"
                >
                    {{
                        is_self
                            ? "You haven't uploaded a daily photograph yet."
                            : 'No daily photographs yet.'
                    }}
                </div>

                <div v-else class="grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
                    <img
                        v-for="upload in recent"
                        :key="upload.id"
                        :src="upload.photo_url ?? undefined"
                        :alt="upload.caption ?? 'Daily photograph'"
                        loading="lazy"
                        class="aspect-square w-full rounded-xl object-cover"
                    />
                </div>
            </section>

            <!-- Work --------------------------------------------------------- -->
            <section class="flex flex-col gap-3">
                <SectionHeading title="Exhibited work" />

                <div
                    v-if="selected.length === 0"
                    class="rounded-xl border border-sidebar-border/70 p-6 text-sm text-muted-foreground"
                >
                    {{
                        is_self
                            ? 'None of your work has been selected for an exhibition yet. Entries are judged after submissions close.'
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
    </TooltipProvider>
</template>
