<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Frame, Search as SearchIcon, User } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { search } from '@/routes';
import { show as exhibitionShow } from '@/routes/exhibitions';
import { show as photographerShow } from '@/routes/photographers';
import { quick } from '@/routes/search';

type Photographer = { id: number; name: string; bio: string | null };
type ExhibitionResult = { slug: string; title: string; theme: string };

const open = ref(false);
const term = ref('');
const photographers = ref<Photographer[]>([]);
const exhibitions = ref<ExhibitionResult[]>([]);

/**
 * The request in flight, so a slower earlier one cannot overwrite a newer
 * result. Typing produces overlapping requests and they do not come back in
 * order; without this the box shows results for a prefix of what was typed.
 */
let inFlight: AbortController | null = null;
let debounce: ReturnType<typeof setTimeout> | undefined;

const reset = () => {
    photographers.value = [];
    exhibitions.value = [];
};

const run = async (query: string) => {
    inFlight?.abort();

    if (query.trim().length < 2) {
        reset();

        return;
    }

    const controller = new AbortController();
    inFlight = controller;

    try {
        const response = await fetch(
            `${quick().url}?q=${encodeURIComponent(query)}`,
            {
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            },
        );

        if (!response.ok) {
            reset();

            return;
        }

        const data = await response.json();
        photographers.value = data.photographers ?? [];
        exhibitions.value = data.exhibitions ?? [];
    } catch {
        // An aborted request is the normal case here, not a failure: it means
        // the reader kept typing, which is exactly what should cancel it.
    }
};

watch(term, (query) => {
    clearTimeout(debounce);
    // 200ms: long enough that a fast typist sends one request rather than
    // eight, short enough that the results feel like they follow the keys.
    debounce = setTimeout(() => void run(query), 200);
});

const onKey = (event: KeyboardEvent) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
    }
};

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    clearTimeout(debounce);
    inFlight?.abort();
});

const go = (url: string) => {
    open.value = false;
    router.visit(url);
};

const seeAll = () => go(`${search().url}?q=${encodeURIComponent(term.value)}`);
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        aria-label="Search"
        @click="open = true"
    >
        <SearchIcon class="size-5" />
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="max-w-lg">
            <DialogHeader>
                <DialogTitle>Search</DialogTitle>
                <DialogDescription>
                    Photographers and exhibitions. Press
                    <kbd class="rounded border px-1 text-xs">Ctrl</kbd>
                    +
                    <kbd class="rounded border px-1 text-xs">K</kbd>
                    to open this anywhere.
                </DialogDescription>
            </DialogHeader>

            <Input
                v-model="term"
                type="search"
                placeholder="A name, a theme, a title"
                aria-label="Search"
                autofocus
            />

            <div class="flex max-h-80 flex-col gap-4 overflow-y-auto">
                <section v-if="photographers.length > 0">
                    <p
                        class="mb-1 text-xs tracking-wide text-muted-foreground uppercase"
                    >
                        Photographers
                    </p>
                    <button
                        v-for="photographer in photographers"
                        :key="photographer.id"
                        type="button"
                        class="flex w-full items-center gap-2 rounded-md px-2 py-2 text-left text-sm hover:bg-muted"
                        @click="go(photographerShow(photographer.id).url)"
                    >
                        <User
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="font-medium">{{ photographer.name }}</span>
                    </button>
                </section>

                <section v-if="exhibitions.length > 0">
                    <p
                        class="mb-1 text-xs tracking-wide text-muted-foreground uppercase"
                    >
                        Exhibitions
                    </p>
                    <button
                        v-for="exhibition in exhibitions"
                        :key="exhibition.slug"
                        type="button"
                        class="flex w-full items-center gap-2 rounded-md px-2 py-2 text-left text-sm hover:bg-muted"
                        @click="go(exhibitionShow(exhibition.slug).url)"
                    >
                        <Frame
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="flex flex-col">
                            <span class="font-medium">{{
                                exhibition.title
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                exhibition.theme
                            }}</span>
                        </span>
                    </button>
                </section>

                <p
                    v-if="
                        term.trim().length >= 2 &&
                        photographers.length === 0 &&
                        exhibitions.length === 0
                    "
                    class="px-2 py-6 text-center text-sm text-muted-foreground"
                >
                    Nothing matched.
                </p>
            </div>

            <Button
                v-if="term.trim().length >= 2"
                variant="outline"
                size="sm"
                @click="seeAll"
            >
                See all results
            </Button>
        </DialogContent>
    </Dialog>
</template>
