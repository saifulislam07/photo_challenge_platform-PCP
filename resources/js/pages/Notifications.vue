<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { today as challengeToday } from '@/routes/challenge';
import {
    index as notificationsIndex,
    read,
    readAll,
} from '@/routes/notifications';

type Notification = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    icon: string;
    type: string | null;
    read: boolean;
    created_at: string | null;
};

type Paginated = {
    data: Notification[];
    current_page: number;
    last_page: number;
    total: number;
};

const props = defineProps<{
    notifications: Paginated;
    filter: string | null;
    types: { key: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notifications', href: notificationsIndex() }],
    },
});

const anyUnread = computed(() =>
    props.notifications.data.some((notification) => !notification.read),
);

const open = (notification: Notification) => {
    if (!notification.read) {
        router.post(read(notification.id).url, {}, { preserveScroll: true });
    }

    if (notification.url) {
        router.visit(notification.url);
    }
};

const markAllRead = () =>
    router.post(readAll().url, {}, { preserveScroll: true });

const filterBy = (type: string | null) =>
    router.get(notificationsIndex().url, type ? { type } : {}, {
        preserveState: false,
    });

const goToPage = (page: number) =>
    router.get(
        notificationsIndex().url,
        { page, ...(props.filter ? { type: props.filter } : {}) },
        { preserveState: false },
    );

const formatDate = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString(undefined, {
              day: 'numeric',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '';
</script>

<template>
    <Head title="Notifications" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <Heading
                variant="small"
                title="Notifications"
                description="Reading this list does not mark anything read."
            />

            <Button
                v-if="anyUnread"
                size="sm"
                variant="outline"
                @click="markAllRead"
            >
                Mark all read
            </Button>
        </div>

        <nav class="flex flex-wrap gap-2" aria-label="Filter by type">
            <Button
                size="sm"
                :variant="filter === null ? 'default' : 'outline'"
                @click="filterBy(null)"
            >
                All
            </Button>
            <Button
                v-for="type in types"
                :key="type.key"
                size="sm"
                :variant="filter === type.key ? 'default' : 'outline'"
                @click="filterBy(type.key)"
            >
                {{ type.label }}
            </Button>
        </nav>

        <EmptyState
            v-if="notifications.total === 0"
            :message="
                filter
                    ? 'Nothing of this kind yet.'
                    : 'Nothing yet. Upload today\'s photograph and the first one will find you.'
            "
            action-label="Today's challenge"
            :action-href="challengeToday().url"
        />

        <ul v-else class="flex flex-col">
            <li
                v-for="notification in notifications.data"
                :key="notification.id"
                class="border-b border-sidebar-border/40"
            >
                <button
                    type="button"
                    class="flex w-full items-start gap-3 px-2 py-3 text-left transition-colors hover:bg-muted"
                    :class="notification.read ? '' : 'bg-primary/5'"
                    @click="open(notification)"
                >
                    <span
                        class="mt-1.5 size-2 shrink-0 rounded-full"
                        :class="
                            notification.read ? 'bg-transparent' : 'bg-primary'
                        "
                        aria-hidden="true"
                    />

                    <span class="flex flex-1 flex-col gap-0.5">
                        <span class="font-medium">{{
                            notification.title
                        }}</span>
                        <span class="text-sm text-muted-foreground">{{
                            notification.body
                        }}</span>
                    </span>

                    <span class="shrink-0 text-xs text-muted-foreground">
                        {{ formatDate(notification.created_at) }}
                    </span>

                    <span class="sr-only">{{
                        notification.read ? 'Read' : 'Unread'
                    }}</span>
                </button>
            </li>
        </ul>

        <nav
            v-if="notifications.last_page > 1"
            class="flex flex-wrap items-center gap-2"
            aria-label="Pagination"
        >
            <Button
                size="sm"
                variant="outline"
                :disabled="notifications.current_page === 1"
                @click="goToPage(notifications.current_page - 1)"
            >
                Previous
            </Button>
            <span class="text-sm text-muted-foreground">
                Page {{ notifications.current_page }} of
                {{ notifications.last_page }}
            </span>
            <Button
                size="sm"
                variant="outline"
                :disabled="
                    notifications.current_page === notifications.last_page
                "
                @click="goToPage(notifications.current_page + 1)"
            >
                Next
            </Button>
        </nav>
    </div>
</template>
