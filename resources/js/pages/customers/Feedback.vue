<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import {
    close,
    feedback,
    index,
    raiseComplaint,
    respond,
    show,
} from '@/routes/customers';
import { show as showNcr } from '@/routes/nonconformances';
import { formatDate, stages } from '../nonconformances/labels';
import type { Stage } from '../nonconformances/labels';

const props = defineProps<{
    customer: { id: number; code: string; name: string };
    entry: {
        id: number;
        reference: string;
        title: string;
        type: 'complaint' | 'feedback';
        description: string;
        received_on: string;
        due_on: string | null;
        response: string | null;
        responded_on: string | null;
        responder_name: string | null;
        resolution: string | null;
        closed_at: string | null;
        closed_by_name: string | null;
    };
    ncr: { id: number; reference: string; status: Stage } | null;
    today: string;
}>();
const overdue = computed(
    () =>
        !props.entry.closed_at &&
        !props.entry.responded_on &&
        props.entry.due_on !== null &&
        props.entry.due_on < props.today,
);
const closeBlock = computed(() => {
    if (props.entry.type === 'complaint' && !props.entry.responded_on)
        return 'Record the customer response before closing the complaint.';
    if (props.ncr && props.ncr.status !== 'closed')
        return 'Complete the linked NCR and CAPA workflow before closing this complaint.';
    return '';
});
setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Customers', href: index() },
        { title: props.customer.code, href: show(props.customer.id) },
        {
            title: props.entry.reference,
            href: feedback([props.customer.id, props.entry.id]),
        },
    ],
});
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="entry.reference + ' · ' + entry.title" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="show(customer.id)"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> {{ customer.name }}</Link
            >
            <div class="flex items-center gap-2">
                <span class="text-sm text-muted-foreground capitalize"
                    >{{ entry.reference }} · {{ entry.type }}</span
                ><Badge :variant="overdue ? 'destructive' : 'secondary'">{{
                    entry.closed_at
                        ? 'Closed'
                        : entry.responded_on
                          ? 'Responded'
                          : overdue
                            ? 'Response overdue'
                            : 'Open'
                }}</Badge>
            </div>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ entry.title }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Received {{ formatDate(entry.received_on)
                }}<span v-if="entry.due_on">
                    · Response due {{ formatDate(entry.due_on) }}</span
                >
            </p>
        </header>
        <section class="space-y-3 rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Customer report</h2>
            <p class="text-sm leading-6 break-words whitespace-pre-wrap">
                {{ entry.description }}
            </p>
        </section>

        <div class="grid items-start gap-5 lg:grid-cols-[1.35fr_1fr]">
            <section class="space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="text-lg font-semibold">Customer response</h2>
                <div v-if="entry.response" class="rounded-xl bg-muted/60 p-3">
                    <p class="text-xs font-semibold">
                        {{ entry.responder_name
                        }}<span v-if="entry.responded_on">
                            · {{ formatDate(entry.responded_on) }}</span
                        >
                    </p>
                    <p
                        class="mt-1 text-sm leading-6 break-words whitespace-pre-wrap"
                    >
                        {{ entry.response }}
                    </p>
                </div>
                <p
                    v-else-if="entry.closed_at"
                    class="text-sm text-muted-foreground"
                >
                    No response recorded.
                </p>
                <Form
                    v-else
                    v-bind="respond.form([customer.id, entry.id])"
                    v-slot="{ errors, processing }"
                    class="space-y-3"
                >
                    <label class="grid max-w-sm gap-2 text-sm"
                        >Response date
                        <Input
                            name="responded_on"
                            type="date"
                            :min="entry.received_on"
                            :max="today"
                            :default-value="today"
                            required
                        /><InputError :message="errors.responded_on" />
                    </label>
                    <label class="grid gap-2 text-sm"
                        >Response sent to the customer
                        <textarea
                            name="response"
                            rows="4"
                            maxlength="5000"
                            required
                            class="rounded-md border bg-background p-3"
                        /><InputError :message="errors.response" />
                    </label>
                    <InputError :message="errors.workflow" /><Button
                        type="submit"
                        :disabled="processing"
                        >Record response</Button
                    >
                </Form>
            </section>

            <section
                v-if="entry.type === 'complaint'"
                class="space-y-4 rounded-2xl border bg-card p-5"
            >
                <h2 class="text-lg font-semibold">NCR and CAPA</h2>
                <div
                    v-if="ncr"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-muted/60 p-3"
                >
                    <Link
                        :href="showNcr(ncr.id)"
                        class="text-sm font-semibold text-primary hover:underline"
                        >Open {{ ncr.reference }}</Link
                    ><Badge variant="outline">{{ stages[ncr.status] }}</Badge>
                </div>
                <Form
                    v-else-if="!entry.closed_at"
                    v-bind="raiseComplaint.form([customer.id, entry.id])"
                    v-slot="{ errors, processing }"
                    class="space-y-3"
                >
                    <p class="text-sm text-muted-foreground">
                        Raise a linked NCR if this complaint needs investigation
                        and corrective action.
                    </p>
                    <label class="grid gap-2 text-sm"
                        >Severity
                        <select
                            name="severity"
                            class="h-9 rounded-md border bg-background px-3"
                        >
                            <option value="minor">Minor</option>
                            <option value="major">Major</option>
                            <option value="critical">Critical</option></select
                        ><InputError :message="errors.severity" />
                    </label>
                    <InputError :message="errors.workflow" /><Button
                        type="submit"
                        variant="outline"
                        :disabled="processing"
                        >Raise linked NCR</Button
                    >
                </Form>
                <p v-else class="text-sm text-muted-foreground">
                    No linked NCR.
                </p>
            </section>
        </div>

        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <h2 class="text-lg font-semibold">Resolution</h2>
            <div v-if="entry.closed_at" class="rounded-xl bg-muted/60 p-3">
                <p class="text-xs font-semibold">
                    Closed {{ formatDate(entry.closed_at) }} ·
                    {{ entry.closed_by_name }}
                </p>
                <p
                    class="mt-1 text-sm leading-6 break-words whitespace-pre-wrap"
                >
                    {{ entry.resolution }}
                </p>
            </div>
            <p v-else-if="closeBlock" class="text-sm text-muted-foreground">
                {{ closeBlock }}
            </p>
            <Form
                v-else
                v-bind="close.form([customer.id, entry.id])"
                v-slot="{ errors, processing }"
                class="space-y-3"
            >
                <label class="grid gap-2 text-sm"
                    >Outcome and closure rationale
                    <textarea
                        name="resolution"
                        rows="3"
                        maxlength="5000"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.resolution" />
                </label>
                <InputError :message="errors.workflow" /><Button
                    type="submit"
                    :disabled="processing"
                    >Close entry</Button
                >
            </Form>
        </section>
    </div>
</template>
