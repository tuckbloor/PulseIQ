<script setup lang="ts">
import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Download, History } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import {
    acknowledge,
    decide,
    distribute,
    download,
    index,
    publish,
    revise,
    show,
    submit,
    withdraw,
} from '@/routes/documents';
import { create as createTraining } from '@/routes/documents/training';

const page = usePage();

type Assignment = { due_on: string; acknowledged_at: string | null };
type Recipient = Assignment & {
    id: number;
    recipient_id: number | null;
    recipient_name: string;
};
type Activity = {
    id: number;
    actor_name: string;
    action: string;
    details: string | null;
    created_at: string;
};
type Revision = {
    id: number;
    number: number;
    status: string;
    filename: string;
    summary: string;
    published_at: string | null;
    reviewer: { id: number; name: string } | null;
    reviewer_exclusions: number[];
    admin_self_approval: boolean;
    review_due_on: string | null;
    can_review: boolean;
    assignment: Assignment | null;
    distributions: Recipient[];
    activity: Activity[];
};
type Person = { id: number; name: string; email: string; quality_role: string };

const props = defineProps<{
    document: {
        id: number;
        code: string;
        title: string;
    };
    revisions: Revision[];
    canManage: boolean;
    canPublish: boolean;
    reviewRole: string;
    reviewDue: string;
    acknowledgmentDue: string;
    users: Person[];
    today: string;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Document control', href: index() },
        { title: props.document.code, href: show(props.document.id) },
    ],
});

const current = computed(() =>
    props.revisions.find((revision) => revision.status === 'published'),
);
const latest = computed(() => props.revisions[0]);
const nextDraftAvailable = computed(
    () =>
        latest.value &&
        ['draft', 'published', 'changes_requested', 'withdrawn'].includes(
            latest.value.status,
        ),
);

function reviewersFor(revision: Revision) {
    return props.users.filter(
        (user) =>
            ['manager', 'reviewer'].includes(user.quality_role) &&
            (props.reviewRole === 'either' ||
                user.quality_role === props.reviewRole ||
                user.id === revision.reviewer?.id) &&
            (!revision.reviewer_exclusions.includes(user.id) ||
                (revision.admin_self_approval &&
                    user.quality_role === 'manager' &&
                    props.reviewRole !== 'reviewer')),
    );
}

function availableRecipients(revision: Revision) {
    return props.users.filter(
        (user) =>
            !revision.distributions.some(
                (assignment) => assignment.recipient_id === user.id,
            ),
    );
}

function formatDate(date: string) {
    const localDate = date.length === 10 ? date + 'T00:00:00' : date;
    return new Date(localDate).toLocaleDateString(undefined, {
        dateStyle: 'medium',
    });
}

function formatTime(date: string) {
    return new Date(date).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
</script>

<template>
    <div class="mx-auto w-full max-w-6xl space-y-7 px-4 py-8 sm:px-8">
        <Head :title="document.title" />
        <header class="rounded-xl border bg-card p-5 sm:p-6">
            <Link
                :href="index()"
                class="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> Document control</Link
            >
            <p class="mt-5 font-mono text-sm text-muted-foreground">
                {{ document.code }}
            </p>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                {{ document.title }}
            </h1>
        </header>

        <section
            v-if="current"
            class="flex flex-wrap items-start justify-between gap-4 rounded-xl border bg-muted/35 p-5"
        >
            <div>
                <h2 class="font-semibold">Current controlled copy</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Revision {{ current.number
                    }}<span v-if="current.published_at">
                        · Published {{ formatDate(current.published_at) }}</span
                    >
                </p>
                <p
                    v-if="
                        current.assignment &&
                        !current.assignment.acknowledged_at
                    "
                    class="mt-2 text-sm"
                    :class="{
                        'text-destructive': current.assignment.due_on < today,
                    }"
                >
                    {{
                        current.assignment.due_on < today
                            ? 'Overdue since'
                            : 'Acknowledgment due'
                    }}
                    {{ formatDate(current.assignment.due_on) }}
                </p>
                <p
                    v-if="current.assignment?.acknowledged_at"
                    class="mt-2 text-sm"
                >
                    Acknowledged
                    {{ formatTime(current.assignment.acknowledged_at) }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline"
                    ><a :href="download.url([document.id, current.id])"
                        ><Download /> Download controlled copy</a
                    ></Button
                >
                <Button
                    v-if="page.props.auth.user.quality_role === 'manager'"
                    as-child
                    variant="outline"
                >
                    <Link :href="createTraining([document.id, current.id])"
                        >Assign training</Link
                    >
                </Button>
                <Form
                    v-if="
                        current.assignment &&
                        !current.assignment.acknowledged_at
                    "
                    v-bind="acknowledge.form([document.id, current.id])"
                    v-slot="{ errors, processing }"
                >
                    <Button type="submit" :disabled="processing"
                        >Acknowledge receipt</Button
                    >
                    <InputError :message="errors.revision" />
                </Form>
            </div>
        </section>

        <div class="space-y-3">
            <h2 class="text-xl font-semibold tracking-tight">Revisions</h2>
            <details
                v-for="revision in revisions"
                :key="revision.id"
                :open="revision.id === latest?.id"
                class="rounded-xl border bg-card"
            >
                <summary class="cursor-pointer px-5 py-4">
                    <span class="ml-2 font-semibold"
                        >Revision {{ revision.number }}</span
                    >
                    <Badge variant="outline" class="ml-3 capitalize">{{
                        revision.status.replaceAll('_', ' ')
                    }}</Badge>
                </summary>
                <div class="space-y-5 border-t p-5">
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <p class="text-sm whitespace-pre-wrap">
                                {{ revision.summary }}
                            </p>
                            <p
                                class="mt-1 text-xs break-all text-muted-foreground"
                            >
                                {{ revision.filename }}
                            </p>
                        </div>
                        <Button
                            v-if="revision.id !== current?.id"
                            as-child
                            variant="outline"
                            size="sm"
                        >
                            <a :href="download.url([document.id, revision.id])"
                                ><Download /> Download revision
                                {{ revision.number }}</a
                            >
                        </Button>
                    </div>

                    <p
                        v-if="revision.reviewer"
                        class="text-sm text-muted-foreground"
                    >
                        Reviewer: {{ revision.reviewer.name
                        }}<span v-if="revision.review_due_on">
                            · Review due
                            {{ formatDate(revision.review_due_on) }}</span
                        >
                        <span
                            v-if="
                                revision.status === 'in_review' &&
                                revision.review_due_on &&
                                revision.review_due_on < today
                            "
                            class="ml-2 text-destructive"
                            >Overdue</span
                        >
                    </p>

                    <section
                        v-if="
                            canManage &&
                            ['draft', 'in_review'].includes(revision.status)
                        "
                        class="space-y-3 rounded-lg border p-4"
                    >
                        <h3 class="font-semibold">
                            {{
                                revision.status === 'draft'
                                    ? 'Submit for review'
                                    : 'Update review assignment'
                            }}
                        </h3>
                        <Form
                            v-if="reviewersFor(revision).length"
                            v-bind="submit.form([document.id, revision.id])"
                            v-slot="{ errors, processing }"
                            class="space-y-3"
                        >
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-2 text-sm"
                                    >Reviewer
                                    <select
                                        name="reviewer_id"
                                        :value="revision.reviewer?.id ?? ''"
                                        class="min-h-9 rounded-md border bg-background px-3"
                                        required
                                    >
                                        <option value="" disabled>
                                            Select a reviewer
                                        </option>
                                        <option
                                            v-for="person in reviewersFor(
                                                revision,
                                            )"
                                            :key="person.id"
                                            :value="person.id"
                                        >
                                            {{ person.name }} ({{
                                                person.email
                                            }})
                                        </option>
                                    </select>
                                    <InputError :message="errors.reviewer_id" />
                                </label>
                                <label class="grid gap-2 text-sm"
                                    >Review due
                                    <Input
                                        type="date"
                                        name="due_on"
                                        :default-value="
                                            revision.review_due_on ?? reviewDue
                                        "
                                        :min="today"
                                        required
                                    />
                                    <InputError :message="errors.due_on" />
                                </label>
                            </div>
                            <InputError :message="errors.revision" />
                            <Button type="submit" :disabled="processing">{{
                                revision.status === 'draft'
                                    ? 'Send for review'
                                    : 'Save assignment'
                            }}</Button>
                        </Form>
                        <p v-else class="text-sm text-muted-foreground">
                            An independent reviewer needs QMS access before this
                            draft can be submitted.
                        </p>
                    </section>

                    <section
                        v-if="revision.can_review"
                        class="space-y-3 rounded-lg border p-4"
                    >
                        <h3 class="font-semibold">Record review decision</h3>
                        <Form
                            v-bind="decide.form([document.id, revision.id])"
                            v-slot="{ errors, processing }"
                            class="space-y-3"
                        >
                            <label class="grid max-w-sm gap-2 text-sm"
                                >Decision
                                <select
                                    name="decision"
                                    class="min-h-9 rounded-md border bg-background px-3"
                                    required
                                >
                                    <option value="">Select a decision</option>
                                    <option value="approved">
                                        Approve revision
                                    </option>
                                    <option value="changes_requested">
                                        Request changes
                                    </option>
                                </select>
                                <InputError :message="errors.decision" />
                            </label>
                            <label class="grid gap-2 text-sm"
                                >Review note (required when requesting changes)
                                <textarea
                                    name="note"
                                    maxlength="2000"
                                    rows="3"
                                    class="rounded-md border bg-background p-3"
                                />
                                <InputError :message="errors.note" />
                            </label>
                            <InputError :message="errors.revision" />
                            <Button type="submit" :disabled="processing"
                                >Save decision</Button
                            >
                        </Form>
                    </section>

                    <p
                        v-if="
                            canManage &&
                            revision.status === 'approved' &&
                            !canPublish
                        "
                        class="text-sm text-muted-foreground"
                    >
                        This revision is approved and waiting for an admin to
                        publish it.
                    </p>
                    <section
                        v-if="
                            canManage &&
                            (revision.status === 'published' ||
                                (revision.status === 'approved' &&
                                    canPublish)) &&
                            availableRecipients(revision).length
                        "
                        class="space-y-3 rounded-lg border p-4"
                    >
                        <h3 class="font-semibold">
                            {{
                                revision.status === 'approved'
                                    ? 'Publish and distribute'
                                    : 'Add recipients'
                            }}
                        </h3>
                        <p
                            v-if="revision.status === 'approved' && current"
                            class="text-sm text-muted-foreground"
                        >
                            Publishing supersedes revision {{ current.number }}.
                            Select everyone who needs this new controlled copy.
                        </p>
                        <Form
                            v-bind="
                                (revision.status === 'approved'
                                    ? publish
                                    : distribute
                                ).form([document.id, revision.id])
                            "
                            v-slot="{ errors, processing }"
                            reset-on-success
                            class="space-y-3"
                        >
                            <fieldset>
                                <legend class="mb-2 text-sm font-medium">
                                    Recipients
                                </legend>
                                <div
                                    class="grid max-h-48 gap-2 overflow-auto rounded-md border p-3 sm:grid-cols-2"
                                >
                                    <label
                                        v-for="person in availableRecipients(
                                            revision,
                                        )"
                                        :key="person.id"
                                        class="flex items-start gap-2 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            name="recipient_ids[]"
                                            :value="person.id"
                                            class="mt-1"
                                        />
                                        <span
                                            >{{ person.name }}
                                            <span
                                                class="block text-xs break-all text-muted-foreground"
                                                >{{ person.email }}</span
                                            ></span
                                        >
                                    </label>
                                </div>
                                <InputError
                                    :message="
                                        errors.recipient_ids ||
                                        Object.entries(errors).find(([key]) =>
                                            key.startsWith('recipient_ids.'),
                                        )?.[1]
                                    "
                                />
                            </fieldset>
                            <label class="grid max-w-sm gap-2 text-sm"
                                >Acknowledgment due
                                <Input
                                    name="due_on"
                                    type="date"
                                    :min="today"
                                    :default-value="acknowledgmentDue"
                                    required
                                />
                                <InputError :message="errors.due_on" />
                            </label>
                            <InputError :message="errors.revision" />
                            <Button type="submit" :disabled="processing">{{
                                revision.status === 'approved'
                                    ? 'Publish controlled copy'
                                    : 'Distribute copy'
                            }}</Button>
                        </Form>
                    </section>

                    <details
                        v-if="
                            canManage &&
                            ['draft', 'in_review', 'approved'].includes(
                                revision.status,
                            )
                        "
                        class="rounded-lg border p-4"
                    >
                        <summary class="cursor-pointer text-sm font-medium">
                            Withdraw revision
                        </summary>
                        <Form
                            v-bind="withdraw.form([document.id, revision.id])"
                            v-slot="{ errors, processing }"
                            class="mt-3 space-y-3"
                        >
                            <label class="grid gap-2 text-sm"
                                >Reason for withdrawal
                                <textarea
                                    name="reason"
                                    maxlength="2000"
                                    rows="3"
                                    class="rounded-md border bg-background p-3"
                                    required
                                />
                                <InputError :message="errors.reason" />
                            </label>
                            <InputError :message="errors.revision" />
                            <Button
                                type="submit"
                                variant="outline"
                                :disabled="processing"
                                >Withdraw revision</Button
                            >
                        </Form>
                    </details>

                    <section v-if="revision.distributions.length">
                        <h3 class="mb-2 font-semibold">
                            Distribution and acknowledgments
                        </h3>
                        <ul class="divide-y rounded-lg border">
                            <li
                                v-for="recipient in revision.distributions"
                                :key="recipient.id"
                                class="flex flex-wrap justify-between gap-2 px-4 py-3 text-sm"
                            >
                                <span>{{ recipient.recipient_name }}</span>
                                <span
                                    v-if="recipient.acknowledged_at"
                                    class="text-muted-foreground"
                                    >Acknowledged
                                    {{
                                        formatTime(recipient.acknowledged_at)
                                    }}</span
                                >
                                <span
                                    v-else-if="revision.status === 'superseded'"
                                    class="text-muted-foreground"
                                    >Superseded before acknowledgment</span
                                >
                                <span
                                    v-else
                                    :class="{
                                        'text-destructive':
                                            recipient.due_on < today,
                                    }"
                                    >{{
                                        recipient.due_on < today
                                            ? 'Overdue since'
                                            : 'Due'
                                    }}
                                    {{ formatDate(recipient.due_on) }}</span
                                >
                            </li>
                        </ul>
                    </section>

                    <section v-if="revision.activity.length">
                        <h3 class="mb-2 flex items-center gap-2 font-semibold">
                            <History class="size-4 text-muted-foreground" />
                            Audit trail
                        </h3>
                        <ol class="divide-y rounded-lg border">
                            <li
                                v-for="entry in revision.activity"
                                :key="entry.id"
                                class="px-4 py-3 text-sm"
                            >
                                <div
                                    class="flex flex-wrap justify-between gap-2"
                                >
                                    <span
                                        >{{ entry.action }}
                                        <span class="text-muted-foreground"
                                            >· {{ entry.actor_name }}</span
                                        ></span
                                    >
                                    <time
                                        :datetime="entry.created_at"
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            formatTime(entry.created_at)
                                        }}</time
                                    >
                                </div>
                                <p
                                    v-if="entry.details"
                                    class="mt-1 whitespace-pre-wrap text-muted-foreground"
                                >
                                    {{ entry.details }}
                                </p>
                            </li>
                        </ol>
                    </section>
                </div>
            </details>
        </div>

        <section
            v-if="canManage && latest && nextDraftAvailable"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <h2 class="text-lg font-semibold">
                {{
                    latest.status === 'draft'
                        ? 'Replace draft'
                        : 'Upload next revision'
                }}
            </h2>
            <p
                v-if="latest.status === 'draft'"
                class="text-sm text-muted-foreground"
            >
                The existing draft will be withdrawn and kept in the audit
                trail.
            </p>
            <Form
                v-bind="revise.form([document.id, latest.id])"
                v-slot="{ errors, processing }"
                reset-on-success
                class="space-y-3"
            >
                <label class="grid gap-2 text-sm"
                    >Revision summary
                    <textarea
                        name="summary"
                        maxlength="2000"
                        required
                        rows="3"
                        class="rounded-md border bg-background p-3"
                    />
                    <InputError :message="errors.summary" />
                </label>
                <label class="grid gap-2 text-sm"
                    >Revision file
                    <Input
                        type="file"
                        name="file"
                        accept=".pdf,.docx,.xlsx,.pptx,.txt"
                        required
                    />
                    <span class="text-xs text-muted-foreground"
                        >PDF, Word, Excel, PowerPoint or text, up to 2 MB.</span
                    >
                    <InputError :message="errors.file" />
                </label>
                <InputError :message="errors.revision" />
                <Button type="submit" :disabled="processing"
                    >Upload draft</Button
                >
            </Form>
        </section>
    </div>
</template>
