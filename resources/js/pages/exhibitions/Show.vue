<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index as exhibitionsIndex } from '@/routes/exhibitions';
import * as submissions from '@/routes/exhibitions/submissions';

type Exhibition = {
    slug: string;
    title: string;
    theme: string;
    description: string | null;
    cover_url: string | null;
    status: string;
    status_label: string;
    is_open: boolean;
    submission_start_at: string;
    submission_end_at: string;
    max_drafts_per_user: number;
};

type Submission = {
    id: number;
    caption: string | null;
    status: string;
    status_label: string;
    is_editable: boolean;
    photo_url: string | null;
};

const props = defineProps<{
    exhibition: Exhibition;
    mine: Submission[];
    remaining_drafts: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Exhibitions', href: exhibitionsIndex() }],
    },
});

const formatDate = (iso: string) =>
    new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

const submitEntry = (id: number) =>
    router.post(
        submissions.submit({
            exhibition: props.exhibition.slug,
            submission: id,
        }).url,
    );

const discardDraft = (id: number) =>
    router.delete(
        submissions.destroy({
            exhibition: props.exhibition.slug,
            submission: id,
        }).url,
    );
</script>

<template>
    <Head :title="exhibition.title" />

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

        <div
            class="rounded-xl border border-sidebar-border/70 p-4 text-sm dark:border-sidebar-border"
        >
            <p class="font-medium">
                {{
                    exhibition.is_open
                        ? 'Open for submissions'
                        : exhibition.status_label
                }}
            </p>
            <p class="mt-1 text-muted-foreground">
                {{ formatDate(exhibition.submission_start_at) }} —
                {{ formatDate(exhibition.submission_end_at) }}. Up to
                {{ exhibition.max_drafts_per_user }} drafts per member.
            </p>
        </div>

        <!-- Admin-authored rich text. Rendered as HTML because that is what
             the Quill editor produces, and only staff can write it. -->
        <div
            v-if="exhibition.description"
            class="prose prose-sm dark:prose-invert max-w-none"
            v-html="exhibition.description"
        />

        <!-- Your entries -------------------------------------------------- -->
        <section v-if="remaining_drafts !== null" class="flex flex-col gap-4">
            <h2 class="text-lg font-medium">Your entries</h2>

            <div
                v-if="mine.length === 0"
                class="rounded-xl border border-sidebar-border/70 p-4 text-sm text-muted-foreground dark:border-sidebar-border"
            >
                You have not entered this exhibition yet.
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2">
                <div
                    v-for="entry in mine"
                    :key="entry.id"
                    class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
                >
                    <img
                        v-if="entry.photo_url"
                        :src="entry.photo_url"
                        :alt="entry.caption ?? 'Your entry'"
                        class="aspect-square w-full object-cover"
                    />
                    <div class="flex flex-1 flex-col gap-2 p-4">
                        <span
                            class="w-fit rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="
                                entry.is_editable
                                    ? 'bg-muted text-muted-foreground'
                                    : 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'
                            "
                        >
                            {{ entry.status_label }}
                        </span>
                        <p v-if="entry.caption" class="text-sm">
                            {{ entry.caption }}
                        </p>

                        <div
                            v-if="entry.is_editable && exhibition.is_open"
                            class="mt-auto flex gap-2 pt-2"
                        >
                            <Button size="sm" @click="submitEntry(entry.id)">
                                Submit
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                @click="discardDraft(entry.id)"
                            >
                                Discard
                            </Button>
                        </div>
                        <p
                            v-else-if="!entry.is_editable"
                            class="mt-auto pt-2 text-xs text-muted-foreground"
                        >
                            Submitted entries can no longer be changed.
                        </p>
                    </div>
                </div>
            </div>

            <!-- The form only appears when a draft can actually be started.
                 Showing it otherwise would mean rejecting every attempt. -->
            <Form
                v-if="exhibition.is_open && remaining_drafts > 0"
                v-bind="submissions.store.form(exhibition.slug)"
                class="flex flex-col gap-6 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                v-slot="{ errors, processing }"
            >
                <p class="text-sm text-muted-foreground">
                    {{ remaining_drafts }} draft{{
                        remaining_drafts === 1 ? '' : 's'
                    }}
                    remaining.
                </p>

                <div class="grid gap-2">
                    <Label for="photo">Photo</Label>
                    <Input
                        id="photo"
                        type="file"
                        name="photo"
                        accept="image/jpeg,image/png,image/webp"
                        required
                    />
                    <p class="text-sm text-muted-foreground">
                        JPEG, PNG or WebP, at least 800×800 pixels, up to 12 MB.
                    </p>
                    <InputError class="mt-2" :message="errors.photo" />
                </div>

                <div class="grid gap-2">
                    <Label for="caption">Caption</Label>
                    <Textarea
                        id="caption"
                        name="caption"
                        maxlength="1000"
                        placeholder="Optional — what is this photo about?"
                    />
                    <InputError class="mt-2" :message="errors.caption" />
                </div>

                <div>
                    <Button :disabled="processing" data-test="save-draft">
                        Save draft
                    </Button>
                </div>
            </Form>

            <p
                v-else-if="exhibition.is_open"
                class="text-sm text-muted-foreground"
            >
                You are holding the maximum number of drafts. Submit or discard
                one to start another.
            </p>
            <p v-else class="text-sm text-muted-foreground">
                Submissions are closed for this exhibition.
            </p>
        </section>

        <p v-else class="text-sm text-muted-foreground">
            Sign in to enter this exhibition.
        </p>
    </div>
</template>
