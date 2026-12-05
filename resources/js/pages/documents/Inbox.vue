<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { inbox, index, readAll, show } from '@/routes/documents';

type Notification = {
    id: string;
    message: string;
    document_id: number | null;
    created_at: string;
    read_at: string | null;
};

defineProps<{
    notifications: {
        data: Notification[];
        current_page: number;
        last_page: number;
    };
    unreadCount: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Document control', href: index() },
            { title: 'Inbox', href: inbox() },
        ],
    },
});
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-8">
        <Head title="Document inbox" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-xl border bg-card p-5 sm:p-6"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">
                    Document inbox
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{ unreadCount }} unread
                </p>
            </div>
            <Form
                v-if="unreadCount"
                v-bind="readAll.form()"
                v-slot="{ processing }"
            >
                <Button type="submit" variant="outline" :disabled="processing"
                    >Mark all as read</Button
                >
            </Form>
        </header>
        <ul
            v-if="notifications.data.length"
            class="divide-y overflow-hidden rounded-xl border bg-card"
        >
            <li
                v-for="notification in notifications.data"
                :key="notification.id"
                class="flex items-start gap-3 p-4"
                :class="{ 'bg-muted/45': !notification.read_at }"
            >
                <Bell class="mt-1 size-4 shrink-0 text-muted-foreground" />
                <div>
                    <Link
                        v-if="notification.document_id"
                        :href="show(notification.document_id)"
                        class="font-medium hover:underline"
                        >{{ notification.message }}</Link
                    >
                    <p v-else class="font-medium">{{ notification.message }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ new Date(notification.created_at).toLocaleString()
                        }}<span v-if="!notification.read_at"> · Unread</span>
                    </p>
                </div>
            </li>
        </ul>
        <p
            v-else
            class="rounded-xl border bg-card p-10 text-center text-sm text-muted-foreground"
        >
            No notifications yet.
        </p>
        <nav
            v-if="notifications.last_page > 1"
            aria-label="Inbox pages"
            class="flex gap-2"
        >
            <Button
                v-if="notifications.current_page > 1"
                variant="outline"
                as-child
                ><Link
                    :href="
                        inbox({
                            query: { page: notifications.current_page - 1 },
                        })
                    "
                    >Previous</Link
                ></Button
            >
            <Button
                v-if="notifications.current_page < notifications.last_page"
                variant="outline"
                as-child
                ><Link
                    :href="
                        inbox({
                            query: { page: notifications.current_page + 1 },
                        })
                    "
                    >Next</Link
                ></Button
            >
        </nav>
    </div>
</template>
