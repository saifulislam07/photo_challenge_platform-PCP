<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ImagePlus } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/challenge';

withDefaults(defineProps<{ compact?: boolean }>(), { compact: false });

const input = ref<InstanceType<typeof Input> | null>(null);
const dragging = ref(false);
const filename = ref<string | null>(null);

/**
 * A blob: URL for the chosen file, revoked when it is replaced.
 *
 * The preview is drawn from the file the browser already holds rather than
 * waiting on a round trip, so somebody who picked the wrong frame finds out
 * before they spend a multi-megabyte upload on it. Every URL is revoked --
 * they pin the whole image in memory until they are.
 */
const preview = ref<string | null>(null);

const setPreview = (file: File | null) => {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = file ? URL.createObjectURL(file) : null;
    filename.value = file?.name ?? null;
};

onBeforeUnmount(() => setPreview(null));

const fileInput = (): HTMLInputElement | null =>
    (input.value?.$el as HTMLInputElement | undefined) ?? null;

const onPick = (event: Event) =>
    setPreview((event.target as HTMLInputElement).files?.[0] ?? null);

/**
 * Dropping writes into the real file input rather than keeping the file in
 * component state, so the form submits the same way whether the photograph was
 * dropped or chosen -- one path to get wrong instead of two.
 */
const onDrop = (event: DragEvent) => {
    dragging.value = false;

    const file = event.dataTransfer?.files?.[0];
    const element = fileInput();

    if (!file || !element || !file.type.startsWith('image/')) {
        return;
    }

    const transfer = new DataTransfer();
    transfer.items.add(file);
    element.files = transfer.files;

    setPreview(file);
};
</script>

<template>
    <Form
        v-bind="store.form()"
        class="flex flex-col gap-6"
        v-slot="{ errors, processing, progress }"
    >
        <div class="grid gap-2">
            <Label for="photo" :class="compact ? 'sr-only' : ''">
                Your photo
            </Label>

            <!-- A label, not a div with a click handler: the file input stays
                 the control, so keyboard and screen-reader users get the
                 native picker and the drop zone is only an addition. -->
            <label
                for="photo"
                class="flex cursor-pointer flex-col items-center justify-center gap-3 rounded-xl border-2 border-dashed px-6 text-center transition-colors"
                :class="[
                    compact ? 'py-8' : 'py-12',
                    dragging
                        ? 'border-primary bg-primary/5'
                        : 'border-sidebar-border/70 hover:border-primary/50 dark:border-sidebar-border',
                ]"
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="onDrop"
            >
                <img
                    v-if="preview"
                    :src="preview"
                    alt="The photograph you are about to upload"
                    class="max-h-72 rounded-lg object-contain"
                />

                <template v-else>
                    <ImagePlus
                        class="size-8 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="font-medium">
                        Drop a photograph, or click to choose one
                    </span>
                </template>

                <span class="text-sm text-muted-foreground">
                    {{
                        filename ??
                        'JPEG, PNG or WebP, at least 800×800 pixels, up to 12 MB.'
                    }}
                </span>
            </label>

            <Input
                id="photo"
                ref="input"
                type="file"
                name="photo"
                accept="image/jpeg,image/png,image/webp"
                class="sr-only"
                required
                @change="onPick"
            />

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

        <!-- Multi-megabyte files over a phone connection: a spinner alone
             leaves somebody guessing whether it has stalled. -->
        <div
            v-if="progress"
            class="h-2 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            :aria-valuenow="progress.percentage"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-label="Upload progress"
        >
            <div
                class="h-full bg-primary transition-[width]"
                :style="{ width: `${progress.percentage}%` }"
            />
        </div>

        <div class="flex items-center gap-4">
            <Button :disabled="processing" data-test="upload-photo">
                Upload today's photo
            </Button>
        </div>
    </Form>
</template>
