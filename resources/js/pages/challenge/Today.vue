<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store, today as todayRoute } from '@/routes/challenge';

type Window = {
    title: string;
    ends_on: string;
    points_per_upload: number;
    missed_penalty: number;
};

type Upload = {
    id: number;
    caption: string | null;
    photo_url: string | null;
    uploaded_at: string;
};

defineProps<{
    today: string;
    window: Window | null;
    upload: Upload | null;
    total_points: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Today's challenge", href: todayRoute() }],
    },
});
</script>

<template>
    <Head title="Today's challenge" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            variant="small"
            title="Today's challenge"
            :description="`One photo a day. You have ${total_points} points.`"
        />

        <!-- No window covers today, so there is nothing to upload into. Said
             plainly rather than showing a form that would only reject them. -->
        <div
            v-if="!window"
            class="rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
        >
            <p class="font-medium">The challenge is not open today.</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Check back when the next challenge period starts — nothing is
                deducted on days the challenge is closed.
            </p>
        </div>

        <template v-else>
            <div
                class="rounded-xl border border-sidebar-border/70 p-4 text-sm dark:border-sidebar-border"
            >
                <p class="font-medium">{{ window.title }}</p>
                <p class="mt-1 text-muted-foreground">
                    Open until {{ window.ends_on }}. An upload is worth
                    {{ window.points_per_upload }} points; missing a day costs
                    {{ window.missed_penalty }}.
                </p>
            </div>

            <!-- Already uploaded: show the photo rather than a form that would
                 be rejected on submit. -->
            <div
                v-if="upload"
                class="rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border"
            >
                <p class="font-medium">Today's photo is in.</p>
                <img
                    v-if="upload.photo_url"
                    :src="upload.photo_url"
                    :alt="upload.caption ?? 'Your photo for today'"
                    class="mt-4 max-h-96 rounded-lg object-contain"
                />
                <p
                    v-if="upload.caption"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ upload.caption }}
                </p>
                <p class="mt-3 text-sm text-muted-foreground">
                    Come back tomorrow for the next one.
                </p>
            </div>

            <Form
                v-else
                v-bind="store.form()"
                class="flex flex-col gap-6"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="photo">Your photo</Label>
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
                        maxlength="500"
                        placeholder="Optional — where was it, what were you after?"
                    />
                    <InputError class="mt-2" :message="errors.caption" />
                </div>

                <div class="flex items-center gap-4">
                    <Button :disabled="processing" data-test="upload-photo">
                        Upload today's photo
                    </Button>
                </div>
            </Form>
        </template>
    </div>
</template>
