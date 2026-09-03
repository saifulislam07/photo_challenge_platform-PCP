<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
    read: boolean;
    created_at: string | null;
};

const page = usePage();

const notifications = computed(
    () =>
        (page.props.notifications as {
            unread: number;
            recent: Notification[];
        } | null) ?? null,
);

const unread = computed(() => notifications.value?.unread ?? 0);
const recent = computed(() => notifications.value?.recent ?? []);

/**
 * Following a notification marks it read; glancing at the list does not.
 *
 * The visit is a separate request rather than a redirect from the mark, so a
 * failed mark cannot swallow the navigation the member actually asked for.
 */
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

const relative = (iso: string | null) => {
    if (!iso) {
        return '';
    }

    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    if (minutes < 1440) {
        return `${Math.floor(minutes / 60)}h ago`;
    }

    return `${Math.floor(minutes / 1440)}d ago`;
};
</script>

<template>
    <DropdownMenu v-if="notifications">
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative"
                :aria-label="
                    unread > 0
                        ? `Notifications, ${unread} unread`
                        : 'Notifications'
                "
            >
                <Bell class="size-5" />
                <!-- Capped at 9+: the badge is a signal, not a readout, and a
                     three-digit number in a 16px circle is neither. -->
                <span
                    v-if="unread > 0"
                    class="absolute -top-0.5 -right-0.5 flex size-4 items-center justify-center rounded-full bg-primary text-[10px] font-medium text-primary-foreground tabular-nums"
                >
                    {{ unread > 9 ? '9+' : unread }}
                </span>
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" class="w-80">
            <DropdownMenuLabel class="flex items-center justify-between gap-2">
                <span>Notifications</span>
                <button
                    v-if="unread > 0"
                    type="button"
                    class="text-xs font-normal text-muted-foreground underline-offset-4 hover:underline"
                    @click="markAllRead"
                >
                    Mark all read
                </button>
            </DropdownMenuLabel>

            <DropdownMenuSeparator />

            <p
                v-if="recent.length === 0"
                class="px-2 py-6 text-center text-sm text-muted-foreground"
            >
                Nothing yet.
            </p>

            <DropdownMenuItem
                v-for="notification in recent"
                :key="notification.id"
                class="flex cursor-pointer flex-col items-start gap-0.5"
                :class="notification.read ? '' : 'bg-primary/5'"
                @select="open(notification)"
            >
                <span class="flex w-full items-center gap-2">
                    <span
                        v-if="!notification.read"
                        class="size-1.5 shrink-0 rounded-full bg-primary"
                        aria-hidden="true"
                    />
                    <span class="flex-1 font-medium">{{
                        notification.title
                    }}</span>
                    <span class="shrink-0 text-xs text-muted-foreground">{{
                        relative(notification.created_at)
                    }}</span>
                </span>
                <span class="text-xs text-wrap text-muted-foreground">
                    {{ notification.body }}
                </span>
            </DropdownMenuItem>

            <DropdownMenuSeparator />

            <DropdownMenuItem as-child>
                <Link :href="notificationsIndex().url" class="justify-center">
                    See all
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
