<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/notification-preferences';

type NotificationType = {
    key: string;
    label: string;
    description: string;
    /** The channels this type may use at all — the ceiling, not the setting. */
    channels: string[];
};

const props = defineProps<{
    types: NotificationType[];
    preferences: Record<string, Record<string, boolean>>;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Notifications', href: edit() }] },
});

/**
 * Seeded from the server's resolved preferences rather than from raw stored
 * JSON, so a type added since the member last saved arrives switched on here
 * exactly as it does in delivery.
 */
const form = useForm({
    preferences: JSON.parse(JSON.stringify(props.preferences)) as Record<
        string,
        Record<string, boolean>
    >,
});

const channelLabels: Record<string, string> = {
    mail: 'Email',
    database: 'In the app',
};

const submit = () => form.patch(update().url, { preserveScroll: true });
</script>

<template>
    <Head title="Notification settings" />

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Notifications"
            description="Choose what you hear about, and where."
        />

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <div
                v-for="type in types"
                :key="type.key"
                class="flex flex-col gap-3 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <div>
                    <p class="font-medium">{{ type.label }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ type.description }}
                    </p>
                </div>

                <!-- Only the channels a type actually offers. A member can
                     switch a channel off, never on for a type that does not
                     send on it -- a tickbox that does nothing is worse than
                     no tickbox. -->
                <div class="flex flex-wrap gap-6">
                    <div
                        v-for="channel in type.channels"
                        :key="channel"
                        class="flex items-center gap-2"
                    >
                        <Checkbox
                            :id="`${type.key}-${channel}`"
                            v-model="form.preferences[type.key][channel]"
                        />
                        <Label :for="`${type.key}-${channel}`">
                            {{ channelLabels[channel] ?? channel }}
                        </Label>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="form.processing">Save</Button>
                <p
                    v-if="form.recentlySuccessful"
                    class="text-sm text-muted-foreground"
                >
                    Saved.
                </p>
            </div>
        </form>
    </div>
</template>
