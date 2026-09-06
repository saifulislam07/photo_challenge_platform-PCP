<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Search as SearchIcon } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import SectionHeading from '@/components/SectionHeading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { search } from '@/routes';
import {
    index as exhibitionsIndex,
    show as exhibitionShow,
} from '@/routes/exhibitions';
import { show as photographerShow } from '@/routes/photographers';

type Photographer = {
    id: number;
    name: string;
    bio: string | null;
    avatar_url: string | null;
};

type ExhibitionResult = {
    slug: string;
    title: string;
    theme: string;
    cover_url: string | null;
    status_label: string;
};

const props = defineProps<{
    /** null when the box was empty or held a single character. */
    query: string | null;
    photographers: Photographer[];
    exhibitions: ExhibitionResult[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Search', href: search() }] },
});

const term = ref(props.query ?? '');

const submit = () =>
    router.get(search().url, { q: term.value }, { preserveState: false });

const nothingFound =
    props.query !== null &&
    props.photographers.length === 0 &&
    props.exhibitions.length === 0;
</script>

<template>
    <Head :title="query ? `Search: ${query}` : 'Search'" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Search"
            description="Photographers and exhibitions."
        />

        <form class="flex items-center gap-2" @submit.prevent="submit">
            <Input
                v-model="term"
                type="search"
                name="q"
                placeholder="A name, a theme, a title"
                aria-label="Search"
                class="max-w-md"
            />
            <Button type="submit">
                <SearchIcon class="size-4" />
                Search
            </Button>
        </form>

        <!-- Nothing typed yet is not an empty result, and saying "no matches"
             for a box nobody has filled in would be wrong. -->
        <p v-if="query === null" class="text-sm text-muted-foreground">
            Type at least two characters.
        </p>

        <EmptyState
            v-else-if="nothingFound"
            :message="`Nothing matched “${query}”. Draft exhibitions and accounts that have not verified their email are not searchable.`"
            action-label="Browse the exhibitions"
            :action-href="exhibitionsIndex().url"
        />

        <template v-else>
            <section
                v-if="photographers.length > 0"
                class="flex flex-col gap-3"
            >
                <SectionHeading title="Photographers" />

                <ul class="flex flex-col">
                    <li
                        v-for="photographer in photographers"
                        :key="photographer.id"
                        class="border-b border-sidebar-border/40"
                    >
                        <Link
                            :href="photographerShow(photographer.id).url"
                            class="flex items-center gap-3 py-3 transition-colors hover:bg-muted"
                        >
                            <img
                                v-if="photographer.avatar_url"
                                :src="photographer.avatar_url"
                                alt=""
                                class="size-10 shrink-0 rounded-full object-cover"
                            />
                            <span
                                v-else
                                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-semibold text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{ photographer.name.charAt(0) }}
                            </span>

                            <span class="flex flex-col">
                                <span class="font-medium">{{
                                    photographer.name
                                }}</span>
                                <span
                                    v-if="photographer.bio"
                                    class="line-clamp-1 text-sm text-muted-foreground"
                                >
                                    {{ photographer.bio }}
                                </span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section v-if="exhibitions.length > 0" class="flex flex-col gap-3">
                <SectionHeading title="Exhibitions" />

                <div
                    class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
                >
                    <Link
                        v-for="exhibition in exhibitions"
                        :key="exhibition.slug"
                        :href="exhibitionShow(exhibition.slug).url"
                        class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 transition-colors hover:border-primary/50 dark:border-sidebar-border"
                    >
                        <img
                            v-if="exhibition.cover_url"
                            :src="exhibition.cover_url"
                            alt=""
                            loading="lazy"
                            class="aspect-video w-full object-cover"
                        />
                        <span class="flex flex-col gap-1 p-4">
                            <span class="font-medium">{{
                                exhibition.title
                            }}</span>
                            <span class="text-sm text-muted-foreground">{{
                                exhibition.theme
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                exhibition.status_label
                            }}</span>
                        </span>
                    </Link>
                </div>
            </section>
        </template>
    </div>
</template>
