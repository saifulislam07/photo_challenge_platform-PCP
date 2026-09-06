<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Award, Heart, MessageCircle, Users, Vote } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import AdSlot from '@/components/AdSlot.vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import Lightbox from '@/components/Lightbox.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { comment, like, vote } from '@/routes/community';
import { destroy as destroyComment } from '@/routes/community/comment';
import { index as exhibitionsIndex, show } from '@/routes/exhibitions';
import { show as photographerShow } from '@/routes/photographers';

type Comment = {
    id: number;
    body: string;
    author: string | null;
    author_id: number;
    /** Whether the viewer wrote it -- only then is a delete button offered. */
    mine: boolean;
};

type Entry = {
    id: number;
    caption: string | null;
    photographer: string;
    photographer_id: number;
    photo_url: string | null;
    thumbnail_url: string | null;
    judges_choice: boolean;
    peoples_choice: boolean;
    likes: number;
    comments: number;
    votes: number;
    liked_by_me: boolean;
    voted_by_me: boolean;
    thread: Comment[];
};

type Exhibition = {
    slug: string;
    title: string;
    theme: string;
    description: string | null;
    cover_url: string | null;
    status_label: string;
    submission_end_at: string;
};

defineProps<{
    exhibition: Exhibition;
    entries: Entry[];
    voting_open: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exhibitions', href: exhibitionsIndex() }],
    },
});

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth.user));

/** preserveScroll: a like should not throw the reader back to the top. */
const toggleLike = (entry: Entry) =>
    router.post(
        like({ type: 'submission', id: entry.id }).url,
        {},
        { preserveScroll: true },
    );

const toggleVote = (entry: Entry) =>
    router.post(vote(entry.id).url, {}, { preserveScroll: true });

/** Which threads are expanded. Collapsed by default: the counts carry the
 *  page, and six open threads would bury the photographs. */
const open = ref<Set<number>>(new Set());

const toggleThread = (entry: Entry) => {
    const next = new Set(open.value);

    if (next.has(entry.id)) {
        next.delete(entry.id);
    } else {
        next.add(entry.id);
    }

    open.value = next;
};

/** One draft per entry, so typing under one photograph does not leak into
 *  the box under the next. */
const drafts = reactive<Record<number, string>>({});

const submitComment = (entry: Entry) => {
    const body = (drafts[entry.id] ?? '').trim();

    if (body === '') {
        return;
    }

    router.post(
        comment({ type: 'submission', id: entry.id }).url,
        { body },
        {
            preserveScroll: true,
            onSuccess: () => {
                drafts[entry.id] = '';
            },
        },
    );
};

const removeComment = (id: number) =>
    router.delete(destroyComment(id).url, { preserveScroll: true });

/** Index of the photograph the lightbox is showing, or null when closed. */
const lightboxAt = ref<number | null>(null);
</script>

<template>
    <Head :title="`${exhibition.title} — Gallery`" />

    <div class="flex flex-col gap-6 p-4">
        <img
            v-if="exhibition.cover_url"
            :src="exhibition.cover_url"
            alt=""
            class="max-h-80 w-full rounded-xl object-cover"
        />

        <Heading
            variant="small"
            :title="exhibition.title"
            :description="exhibition.theme"
        />

        <!-- Admin-authored rich text; only staff can write it. -->
        <div
            v-if="exhibition.description"
            class="prose prose-sm dark:prose-invert max-w-none"
            v-html="exhibition.description"
        />

        <p v-if="voting_open" class="text-sm text-muted-foreground">
            Vote for your favourite — one vote per exhibition, and you can move
            it while voting is open.
        </p>

        <EmptyState
            v-if="entries.length === 0"
            message="No work has been selected for this exhibition yet. Judging happens after submissions close."
            action-label="Read the brief"
            :action-href="show(exhibition.slug).url"
        />

        <div
            v-else
            class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <figure
                v-for="(entry, index) in entries"
                :key="entry.id"
                class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
            >
                <!-- A button, not a bare image with a click handler: on a
                     photography site the full-size view is the point, and it
                     has to be reachable from the keyboard. -->
                <button
                    v-if="entry.photo_url"
                    type="button"
                    class="group"
                    :aria-label="`View ${entry.caption ?? 'photograph'} by ${entry.photographer} full size`"
                    @click="lightboxAt = index"
                >
                    <img
                        :src="entry.photo_url"
                        :alt="
                            entry.caption ??
                            `Photograph by ${entry.photographer}`
                        "
                        loading="lazy"
                        class="aspect-square w-full object-cover transition-opacity group-hover:opacity-90"
                    />
                </button>

                <figcaption class="flex flex-1 flex-col gap-2 p-4">
                    <div
                        v-if="entry.judges_choice || entry.peoples_choice"
                        class="flex flex-wrap gap-2"
                    >
                        <span
                            v-if="entry.judges_choice"
                            class="flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200"
                        >
                            <Award class="size-3" aria-hidden="true" />
                            Judges' Choice
                        </span>
                        <span
                            v-if="entry.peoples_choice"
                            class="flex items-center gap-1 rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-900 dark:bg-sky-900/40 dark:text-sky-200"
                        >
                            <Users class="size-3" aria-hidden="true" />
                            People's Choice
                        </span>
                    </div>

                    <Link
                        :href="photographerShow(entry.photographer_id).url"
                        class="font-medium underline-offset-4 hover:underline"
                    >
                        {{ entry.photographer }}
                    </Link>

                    <p
                        v-if="entry.caption"
                        class="text-sm text-muted-foreground"
                    >
                        {{ entry.caption }}
                    </p>

                    <!-- Counts show to everybody; the buttons only act for
                         somebody signed in, so a visitor sees the community
                         without being nagged to join on every photograph. -->
                    <div class="mt-auto flex flex-wrap items-center gap-2 pt-2">
                        <Button
                            v-if="signedIn"
                            size="sm"
                            :variant="entry.liked_by_me ? 'default' : 'outline'"
                            @click="toggleLike(entry)"
                        >
                            <Heart class="size-4" />
                            {{ entry.likes }}
                        </Button>
                        <span
                            v-else
                            class="flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            <Heart class="size-4" />
                            {{ entry.likes }}
                        </span>

                        <Button
                            size="sm"
                            variant="ghost"
                            :aria-expanded="open.has(entry.id)"
                            @click="toggleThread(entry)"
                        >
                            <MessageCircle class="size-4" />
                            {{ entry.comments }}
                        </Button>

                        <Button
                            v-if="signedIn && voting_open"
                            size="sm"
                            :variant="entry.voted_by_me ? 'default' : 'outline'"
                            @click="toggleVote(entry)"
                        >
                            <Vote class="size-4" />
                            {{ entry.votes }}
                        </Button>
                        <span
                            v-else-if="voting_open"
                            class="flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            <Vote class="size-4" />
                            {{ entry.votes }}
                        </span>
                    </div>

                    <!-- The thread. Reading it needs nobody signed in; adding
                         to it does. -->
                    <div
                        v-if="open.has(entry.id)"
                        class="flex flex-col gap-3 border-t border-sidebar-border/70 pt-3 dark:border-sidebar-border"
                    >
                        <p
                            v-if="entry.thread.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            No comments yet.
                        </p>

                        <p
                            v-else-if="entry.comments > entry.thread.length"
                            class="text-xs text-muted-foreground"
                        >
                            Showing the latest {{ entry.thread.length }} of
                            {{ entry.comments }}.
                        </p>

                        <div
                            v-for="line in entry.thread"
                            :key="line.id"
                            class="flex items-start gap-2 text-sm"
                        >
                            <div class="flex-1">
                                <Link
                                    :href="photographerShow(line.author_id).url"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ line.author }}
                                </Link>
                                <span class="ml-1 text-muted-foreground">{{
                                    line.body
                                }}</span>
                            </div>

                            <button
                                v-if="line.mine"
                                type="button"
                                class="text-xs text-muted-foreground underline-offset-4 hover:underline"
                                @click="removeComment(line.id)"
                            >
                                Delete
                            </button>
                        </div>

                        <form
                            v-if="signedIn"
                            class="flex items-center gap-2"
                            @submit.prevent="submitComment(entry)"
                        >
                            <Input
                                v-model="drafts[entry.id]"
                                :aria-label="`Comment on ${entry.photographer}'s photograph`"
                                placeholder="Say something kind"
                                class="h-9"
                            />
                            <Button size="sm" type="submit">Post</Button>
                        </form>
                    </div>
                </figcaption>
            </figure>
        </div>

        <!-- After the wall, never between the photographs on it. -->
        <AdSlot position="gallery_page" />

        <Lightbox
            :slides="entries"
            :open-at="lightboxAt"
            @close="lightboxAt = null"
        />
    </div>
</template>
