<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Heart, MessageCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdSlot from '@/components/AdSlot.vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import Lightbox from '@/components/Lightbox.vue';
import { Button } from '@/components/ui/button';
import { feed } from '@/routes';
import { today as challengeToday } from '@/routes/challenge';
import { like } from '@/routes/community';
import { show as photographerShow } from '@/routes/photographers';

type Upload = {
    id: number;
    caption: string | null;
    photographer: string;
    photographer_id: number;
    photo_url: string | null;
    uploaded_on: string;
    likes: number;
    comments: number;
    liked_by_me: boolean;
};

type Paginated = {
    data: Upload[];
    current_page: number;
    last_page: number;
    total: number;
};

defineProps<{ uploads: Paginated }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Today', href: feed() }] },
});

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth.user));

/** preserveScroll: a like should not throw the reader back to the top. */
const toggleLike = (upload: Upload) =>
    router.post(
        like({ type: 'photo', id: upload.id }).url,
        {},
        { preserveScroll: true },
    );

const lightboxAt = ref<number | null>(null);

const goToPage = (n: number) =>
    router.get(feed().url, { page: n }, { preserveState: false });

const formatDate = (date: string) =>
    new Date(date).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
    });
</script>

<template>
    <Head title="Today" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Today"
            description="One photograph a day, from everybody shooting today."
        />

        <AdSlot position="feed_inline" />

        <EmptyState
            v-if="uploads.total === 0"
            message="Nothing has been shared yet. Yours would be the first."
            action-label="Upload today's photo"
            :action-href="challengeToday().url"
        />

        <div
            v-else
            class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <figure
                v-for="(upload, index) in uploads.data"
                :key="upload.id"
                class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
            >
                <button
                    v-if="upload.photo_url"
                    type="button"
                    class="group"
                    :aria-label="`View ${upload.caption ?? 'photograph'} by ${upload.photographer} full size`"
                    @click="lightboxAt = index"
                >
                    <img
                        :src="upload.photo_url"
                        :alt="
                            upload.caption ??
                            `Photograph by ${upload.photographer}`
                        "
                        loading="lazy"
                        class="aspect-square w-full object-cover transition-opacity group-hover:opacity-90"
                    />
                </button>

                <figcaption class="flex flex-1 flex-col gap-2 p-4">
                    <div class="flex items-baseline justify-between gap-2">
                        <Link
                            :href="photographerShow(upload.photographer_id).url"
                            class="font-medium underline-offset-4 hover:underline"
                        >
                            {{ upload.photographer }}
                        </Link>
                        <span class="text-xs text-muted-foreground">
                            {{ formatDate(upload.uploaded_on) }}
                        </span>
                    </div>

                    <p
                        v-if="upload.caption"
                        class="text-sm text-muted-foreground"
                    >
                        {{ upload.caption }}
                    </p>

                    <!-- Counts show to everybody; the buttons only act for
                         somebody signed in, so a visitor sees the community
                         without being nagged to join on every photograph. -->
                    <div class="mt-auto flex flex-wrap items-center gap-2 pt-2">
                        <Button
                            v-if="signedIn"
                            size="sm"
                            :variant="
                                upload.liked_by_me ? 'default' : 'outline'
                            "
                            @click="toggleLike(upload)"
                        >
                            <Heart class="size-4" />
                            {{ upload.likes }}
                        </Button>
                        <span
                            v-else
                            class="flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            <Heart class="size-4" />
                            {{ upload.likes }}
                        </span>

                        <span
                            class="flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            <MessageCircle class="size-4" />
                            {{ upload.comments }}
                        </span>
                    </div>
                </figcaption>
            </figure>
        </div>

        <nav
            v-if="uploads.last_page > 1"
            class="flex flex-wrap items-center gap-2"
            aria-label="Pagination"
        >
            <Button
                size="sm"
                variant="outline"
                :disabled="uploads.current_page === 1"
                @click="goToPage(uploads.current_page - 1)"
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground">
                Page {{ uploads.current_page }} of {{ uploads.last_page }}
            </span>
            <Button
                size="sm"
                variant="outline"
                :disabled="uploads.current_page === uploads.last_page"
                @click="goToPage(uploads.current_page + 1)"
            >
                Next
            </Button>
        </nav>

        <Lightbox
            :slides="uploads.data"
            :open-at="lightboxAt"
            @close="lightboxAt = null"
        />
    </div>
</template>
