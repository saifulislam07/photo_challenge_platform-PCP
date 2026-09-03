<script setup lang="ts">
import { ChevronLeft, ChevronRight, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

type Slide = {
    id: number;
    photo_url: string | null;
    caption: string | null;
    photographer: string;
};

const props = defineProps<{
    slides: Slide[];
    /** The slide to show, or null when the lightbox is closed. */
    openAt: number | null;
}>();

const emit = defineEmits<{ close: [] }>();

const index = ref(0);
const panel = ref<HTMLElement | null>(null);

/**
 * The element that had focus when the lightbox opened.
 *
 * Kept so it can be given focus back on close: a reader dismissing the
 * lightbox should land on the photograph they opened, not at the top of the
 * document with their place in the grid lost.
 */
let opener: HTMLElement | null = null;

const current = computed(() => props.slides[index.value] ?? null);
const isOpen = computed(() => props.openAt !== null);

const go = (step: number) => {
    const count = props.slides.length;

    if (count > 0) {
        // Wraps rather than stopping: an arrow that does nothing at the end of
        // a gallery reads as a broken key, not as a boundary.
        index.value = (index.value + step + count) % count;
    }
};

const close = () => emit('close');

const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        close();
    } else if (event.key === 'ArrowRight') {
        go(1);
    } else if (event.key === 'ArrowLeft') {
        go(-1);
    } else if (event.key === 'Tab') {
        // A modal that lets focus wander behind it is a modal in appearance
        // only. Two controls and a panel is a small enough trap to hold here.
        const focusable = panel.value?.querySelectorAll<HTMLElement>(
            'button, [href], [tabindex]:not([tabindex="-1"])',
        );

        if (!focusable || focusable.length === 0) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
};

watch(
    () => props.openAt,
    async (at) => {
        if (at === null) {
            document.removeEventListener('keydown', onKey);
            document.body.style.removeProperty('overflow');
            opener?.focus();
            opener = null;

            return;
        }

        opener = document.activeElement as HTMLElement | null;
        index.value = at;
        document.addEventListener('keydown', onKey);
        // The page behind must not scroll under the overlay.
        document.body.style.overflow = 'hidden';

        await nextTick();
        panel.value?.querySelector<HTMLElement>('button')?.focus();
    },
);

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    document.body.style.removeProperty('overflow');
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="isOpen && current"
            ref="panel"
            class="fixed inset-0 z-50 flex flex-col bg-black/90 p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="`${current.caption ?? 'Photograph'} by ${current.photographer}`"
            @click.self="close"
        >
            <div class="flex justify-end">
                <button
                    type="button"
                    class="rounded-full p-2 text-white/80 hover:bg-white/10 hover:text-white"
                    aria-label="Close"
                    @click="close"
                >
                    <X class="size-6" />
                </button>
            </div>

            <div
                class="flex flex-1 items-center justify-center gap-2 overflow-hidden"
            >
                <button
                    v-if="slides.length > 1"
                    type="button"
                    class="rounded-full p-2 text-white/80 hover:bg-white/10 hover:text-white"
                    aria-label="Previous photograph"
                    @click="go(-1)"
                >
                    <ChevronLeft class="size-8" />
                </button>

                <img
                    v-if="current.photo_url"
                    :src="current.photo_url"
                    :alt="
                        current.caption ??
                        `Photograph by ${current.photographer}`
                    "
                    class="max-h-full max-w-full object-contain"
                />

                <button
                    v-if="slides.length > 1"
                    type="button"
                    class="rounded-full p-2 text-white/80 hover:bg-white/10 hover:text-white"
                    aria-label="Next photograph"
                    @click="go(1)"
                >
                    <ChevronRight class="size-8" />
                </button>
            </div>

            <div class="pt-4 text-center text-sm text-white/80">
                <p class="font-medium text-white">
                    {{ current.photographer }}
                </p>
                <p v-if="current.caption" class="mt-1">{{ current.caption }}</p>
                <p v-if="slides.length > 1" class="mt-1 text-white/60">
                    {{ index + 1 }} of {{ slides.length }}
                </p>
            </div>
        </div>
    </Teleport>
</template>
