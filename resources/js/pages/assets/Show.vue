<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, History } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { complete, index, reassign, schedule, show } from '@/routes/assets';
import { formatDate } from '../nonconformances/labels';

const serviceTypes = {
    maintenance: 'Maintenance',
    calibration: 'Calibration',
    inspection: 'Inspection',
};
type ServiceType = keyof typeof serviceTypes;
type Pending = {
    id: number;
    type: ServiceType;
    instructions: string;
    assignee_id: number | null;
    assignee_name: string;
    due_on: string;
    repeat_every_days: number | null;
    can_complete: boolean;
};
type HistoryItem = {
    id: number;
    type: ServiceType;
    assignee_name: string;
    due_on: string;
    outcome: 'passed' | 'failed';
    evidence: string;
    completed_at: string;
};
const props = defineProps<{
    asset: {
        id: number;
        tag: string;
        name: string;
        location: string;
        serial_number: string | null;
        description: string | null;
        on_hold: boolean;
    };
    pending: Pending[];
    history: { data: HistoryItem[]; current_page: number; last_page: number };
    canManage: boolean;
    members: { id: number; name: string; email: string }[];
    today: string;
}>();
const availableTypes = computed(() =>
    Object.entries(serviceTypes).filter(
        ([type]) => !props.pending.some((service) => service.type === type),
    ),
);
setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Assets', href: index() },
        { title: props.asset.tag, href: show(props.asset.id) },
    ],
});
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="asset.tag + ' · ' + asset.name" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Assets</Link
            >
            <div class="flex items-center gap-3">
                <span class="font-mono text-sm text-muted-foreground">{{
                    asset.tag
                }}</span
                ><Badge v-if="asset.on_hold" variant="destructive"
                    >On hold</Badge
                >
            </div>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ asset.name }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ asset.location
                }}<span v-if="asset.serial_number">
                    · Serial {{ asset.serial_number }}</span
                >
            </p>
        </header>
        <p
            v-if="asset.on_hold"
            class="rounded-xl border border-red-400/50 bg-red-100 p-4 text-sm font-medium text-red-950 dark:bg-red-500/15 dark:text-red-100"
        >
            Equipment on hold. Record a passing result for each failed service
            type to clear the hold.
        </p>
        <p
            v-if="asset.description"
            class="rounded-xl border bg-card p-4 text-sm leading-6 break-words whitespace-pre-wrap"
        >
            {{ asset.description }}
        </p>

        <div class="grid items-start gap-5 lg:grid-cols-[1.25fr_1fr]">
            <section class="min-w-0 space-y-4 rounded-2xl border bg-card p-5">
                <h2 class="text-lg font-semibold">Scheduled service</h2>
                <p v-if="!pending.length" class="text-sm text-muted-foreground">
                    No service scheduled.
                </p>
                <article
                    v-for="service in pending"
                    :key="service.id"
                    class="space-y-3 rounded-xl border p-4"
                >
                    <header
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h3 class="font-semibold">
                            {{ serviceTypes[service.type] }}
                        </h3>
                        <Badge
                            :variant="
                                service.due_on < today
                                    ? 'destructive'
                                    : 'outline'
                            "
                            >{{
                                service.due_on < today ? 'Overdue' : 'Scheduled'
                            }}</Badge
                        >
                    </header>
                    <p
                        class="text-sm leading-6 break-words whitespace-pre-wrap"
                    >
                        {{ service.instructions }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ service.assignee_name }} · Due
                        {{ formatDate(service.due_on)
                        }}<span v-if="service.repeat_every_days">
                            · Repeats every {{ service.repeat_every_days }} days
                            after a pass</span
                        >
                    </p>
                    <details
                        v-if="service.can_complete"
                        class="rounded-xl border p-3"
                    >
                        <summary class="cursor-pointer text-sm font-semibold">
                            Record result
                        </summary>
                        <Form
                            v-bind="complete.form([asset.id, service.id])"
                            v-slot="{ errors, processing }"
                            class="mt-3 space-y-3"
                        >
                            <label class="grid gap-2 text-sm"
                                >Outcome
                                <select
                                    name="outcome"
                                    class="h-9 rounded-md border bg-background px-3"
                                    required
                                >
                                    <option value="">Select outcome</option>
                                    <option value="passed">Passed</option>
                                    <option value="failed">
                                        Failed — place equipment on hold
                                    </option>
                                </select>
                                <InputError :message="errors.outcome" />
                            </label>
                            <label class="grid gap-2 text-sm"
                                >Service evidence
                                <textarea
                                    name="evidence"
                                    rows="3"
                                    maxlength="5000"
                                    required
                                    class="rounded-md border bg-background p-3"
                                /><InputError :message="errors.evidence" />
                            </label>
                            <Button type="submit" :disabled="processing"
                                >Save result</Button
                            >
                        </Form>
                    </details>
                    <details v-if="canManage" class="rounded-xl border p-3">
                        <summary class="cursor-pointer text-sm font-semibold">
                            Change assignment
                        </summary>
                        <Form
                            v-bind="reassign.form([asset.id, service.id])"
                            v-slot="{ errors, processing }"
                            class="mt-3 space-y-3"
                        >
                            <label class="grid min-w-0 gap-2 text-sm"
                                >Assigned to
                                <select
                                    name="assignee_id"
                                    :value="service.assignee_id ?? ''"
                                    class="h-9 min-w-0 rounded-md border bg-background px-3"
                                    required
                                >
                                    <option value="">Select a member</option>
                                    <option
                                        v-for="member in members"
                                        :key="member.id"
                                        :value="member.id"
                                    >
                                        {{ member.name }} ({{ member.email }})
                                    </option>
                                </select>
                                <InputError :message="errors.assignee_id" />
                            </label>
                            <label class="grid gap-2 text-sm"
                                >Due date
                                <Input
                                    name="due_on"
                                    type="date"
                                    :min="today"
                                    :default-value="service.due_on"
                                    required
                                /><InputError :message="errors.due_on" />
                            </label>
                            <InputError :message="errors.workflow" /><Button
                                type="submit"
                                variant="outline"
                                :disabled="processing"
                                >Update assignment</Button
                            >
                        </Form>
                    </details>
                </article>

                <details
                    v-if="canManage && availableTypes.length"
                    class="rounded-xl border p-4"
                >
                    <summary class="cursor-pointer text-sm font-semibold">
                        Schedule service
                    </summary>
                    <Form
                        v-bind="schedule.form(asset.id)"
                        v-slot="{ errors, processing }"
                        reset-on-success
                        class="mt-4 grid gap-3 sm:grid-cols-2"
                    >
                        <label class="grid gap-2 text-sm"
                            >Service type
                            <select
                                name="type"
                                class="h-9 rounded-md border bg-background px-3"
                                required
                            >
                                <option value="">Select type</option>
                                <option
                                    v-for="[value, label] in availableTypes"
                                    :key="value"
                                    :value="value"
                                >
                                    {{ label }}
                                </option></select
                            ><InputError :message="errors.type" />
                        </label>
                        <label class="grid gap-2 text-sm"
                            >Due date
                            <Input
                                name="due_on"
                                type="date"
                                :min="today"
                                required
                            /><InputError :message="errors.due_on" />
                        </label>
                        <label class="grid min-w-0 gap-2 text-sm sm:col-span-2"
                            >Assigned to
                            <select
                                name="assignee_id"
                                class="h-9 min-w-0 rounded-md border bg-background px-3"
                                required
                            >
                                <option value="">Select a member</option>
                                <option
                                    v-for="member in members"
                                    :key="member.id"
                                    :value="member.id"
                                >
                                    {{ member.name }} ({{ member.email }})
                                </option></select
                            ><InputError :message="errors.assignee_id" />
                        </label>
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Instructions
                            <textarea
                                name="instructions"
                                rows="3"
                                maxlength="3000"
                                required
                                class="rounded-md border bg-background p-3"
                            /><InputError :message="errors.instructions" />
                        </label>
                        <label class="grid gap-2 text-sm sm:col-span-2"
                            >Repeat after a pass (days, optional)
                            <Input
                                name="repeat_every_days"
                                type="number"
                                min="1"
                                max="3650"
                            /><InputError :message="errors.repeat_every_days" />
                        </label>
                        <div class="sm:col-span-2">
                            <Button type="submit" :disabled="processing"
                                >Schedule service</Button
                            >
                        </div>
                    </Form>
                </details>
            </section>

            <section class="min-w-0 rounded-2xl border bg-card p-5">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <History class="size-5 text-muted-foreground" /> Service
                    history
                </h2>
                <p
                    v-if="!history.data.length"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    No completed service yet.
                </p>
                <ol v-else class="mt-2 divide-y">
                    <li
                        v-for="service in history.data"
                        :key="service.id"
                        class="space-y-1 py-3"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="text-sm font-semibold">
                                {{ serviceTypes[service.type] }}
                            </p>
                            <Badge
                                :variant="
                                    service.outcome === 'failed'
                                        ? 'destructive'
                                        : 'outline'
                                "
                                class="capitalize"
                                >{{ service.outcome }}</Badge
                            >
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ service.assignee_name }} ·
                            {{ formatDate(service.completed_at) }}
                        </p>
                        <p
                            class="text-sm leading-6 break-words whitespace-pre-wrap"
                        >
                            {{ service.evidence }}
                        </p>
                    </li>
                </ol>
                <nav
                    v-if="history.last_page > 1"
                    class="mt-3 flex gap-2"
                    aria-label="Service history pages"
                >
                    <Button
                        v-if="history.current_page > 1"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                show(asset.id, {
                                    query: { page: history.current_page - 1 },
                                })
                            "
                            >Previous</Link
                        ></Button
                    >
                    <Button
                        v-if="history.current_page < history.last_page"
                        as-child
                        variant="outline"
                        ><Link
                            :href="
                                show(asset.id, {
                                    query: { page: history.current_page + 1 },
                                })
                            "
                            >Next</Link
                        ></Button
                    >
                </nav>
            </section>
        </div>
    </div>
</template>
