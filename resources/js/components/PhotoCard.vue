<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show as photographerShow } from '@/routes/photographers';

/**
 * One photograph, as it appears anywhere it is not the whole page.
 *
 * The image and the photographer's name link to two different places, so the
 * card cannot be one big <Link> -- an anchor may not contain another. Each
 * half links for itself, and the card is a plain element.
 */
withDefaults(
    defineProps<{
        photoUrl: string | null;
        photographer: string;
        photographerId: number;
        caption?: string | null;
        /** Where the photograph itself leads, usually its exhibition gallery. */
        href?: string | null;
        /** A line under the caption: the exhibition, a date. */
        meta?: string | null;
        judgesChoice?: boolean;
        peoplesChoice?: boolean;
    }>(),
    { judgesChoice: false, peoplesChoice: false },
);
</script>

<template>
    <figure
        class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 transition-colors hover:border-primary/50 dark:border-sidebar-border"
    >
        <component :is="href ? Link : 'div'" :href="href ?? undefined">
            <img
                v-if="photoUrl"
                :src="photoUrl"
                :alt="caption ?? `Photograph by ${photographer}`"
                loading="lazy"
                class="aspect-square w-full object-cover"
            />
            <div
                v-else
                class="flex aspect-square w-full items-center justify-center bg-muted text-sm text-muted-foreground"
            >
                Processing
            </div>
        </component>

        <figcaption class="flex flex-1 flex-col gap-2 p-4">
            <div
                v-if="judgesChoice || peoplesChoice"
                class="flex flex-wrap gap-2"
            >
                <span
                    v-if="judgesChoice"
                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200"
                >
                    Judges' Choice
                </span>
                <span
                    v-if="peoplesChoice"
                    class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-900 dark:bg-sky-900/40 dark:text-sky-200"
                >
                    People's Choice
                </span>
            </div>

            <Link
                :href="photographerShow(photographerId).url"
                class="font-medium underline-offset-4 hover:underline"
            >
                {{ photographer }}
            </Link>

            <p v-if="caption" class="text-sm text-muted-foreground">
                {{ caption }}
            </p>

            <p v-if="meta" class="text-xs text-muted-foreground">{{ meta }}</p>

            <!-- Likes, votes, comments: supplied by the page, because only the
                 gallery has the viewer state they need. -->
            <div v-if="$slots.actions" class="mt-auto pt-2">
                <slot name="actions" />
            </div>
        </figcaption>
    </figure>
</template>
