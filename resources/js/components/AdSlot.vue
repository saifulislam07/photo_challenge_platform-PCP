<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { click } from '@/routes/ads';

type Ad = {
    id: number;
    type: 'adsense' | 'direct_banner';
    /** Network markup. Admin-authored; only staff can write it. */
    code: string | null;
    banner_url: string | null;
    /** The sponsor's name, used as alt text and the disclosure label. */
    sponsor: string | null;
    has_link: boolean;
};

const props = defineProps<{ position: string }>();

const page = usePage();

/**
 * The advertisement the server chose for this position, if any.
 *
 * Null is the normal answer, and this component then renders nothing at all --
 * no empty box, no reserved space, no layout shift. An ad-free member gets
 * null for every position, which is the whole of how that benefit works: the
 * page never learns there was an advertisement to skip.
 */
const ad = computed<Ad | null>(() => {
    const slots = page.props.ads as Record<string, Ad> | undefined;

    return slots?.[props.position] ?? null;
});
</script>

<template>
    <!-- Labelled, always. A banner that does not say it is one is the thing
         readers resent most, and "Sponsored" costs nothing. -->
    <aside
        v-if="ad"
        class="flex flex-col gap-1"
        :aria-label="ad.sponsor ? `Sponsored by ${ad.sponsor}` : 'Sponsored'"
    >
        <span class="text-xs tracking-wide text-muted-foreground uppercase">
            {{ ad.sponsor ? `Sponsored by ${ad.sponsor}` : 'Sponsored' }}
        </span>

        <a
            v-if="ad.type === 'direct_banner' && ad.banner_url && ad.has_link"
            :href="click(ad.id).url"
            rel="sponsored noopener"
            target="_blank"
        >
            <img
                :src="ad.banner_url"
                :alt="ad.sponsor ?? 'Advertisement'"
                loading="lazy"
                class="w-full rounded-xl object-contain"
            />
        </a>

        <img
            v-else-if="ad.type === 'direct_banner' && ad.banner_url"
            :src="ad.banner_url"
            :alt="ad.sponsor ?? 'Advertisement'"
            loading="lazy"
            class="w-full rounded-xl object-contain"
        />

        <!-- Network markup, written by an admin holding the ads permission.
             There is no way to run AdSense without injecting its script. -->
        <div v-else-if="ad.code" v-html="ad.code" />
    </aside>
</template>
