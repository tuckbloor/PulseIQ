<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, FileText } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { show as showDocument } from '@/routes/documents';
import { index, review, show, submit } from '@/routes/training';
import { formatDate } from '../nonconformances/labels';
import { trainingStatus } from './status';
import type { TrainingSummary } from './status';

const props = defineProps<{
    record: TrainingSummary & {
        requirements: string;
        evidence: string | null;
        submitted_at: string | null;
        review_note: string | null;
        reviewer_name: string | null;
        reviewed_at: string | null;
    };
    document: {
        id: number;
        code: string;
        title: string;
        revision: number;
        canOpen: boolean;
    } | null;
    acknowledged: boolean;
    canSubmit: boolean;
    canReview: boolean;
    today: string;
}>();
const decision = ref('verified');
setLayoutProps({
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'People and training', href: index() },
        { title: props.record.title, href: show(props.record.id) },
    ],
});
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="record.title" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index()"
                class="mb-5 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                ><ArrowLeft class="size-4" /> People and training</Link
            >
            <div class="flex items-center gap-2">
                <span class="text-sm text-muted-foreground capitalize">{{
                    record.type
                }}</span
                ><Badge class="bg-primary/10 text-primary">{{
                    trainingStatus(record, today)
                }}</Badge>
            </div>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words sm:text-4xl"
            >
                {{ record.title }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ record.learner_name }} · Due {{ formatDate(record.due_on)
                }}<span v-if="record.expires_on">
                    · Expires {{ formatDate(record.expires_on) }}</span
                >
            </p>
        </header>
        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <div>
                <h2 class="font-semibold">Requirements</h2>
                <p
                    class="mt-2 text-sm leading-6 break-words whitespace-pre-wrap"
                >
                    {{ record.requirements }}
                </p>
            </div>
            <div v-if="document" class="rounded-xl bg-muted/60 p-4 text-sm">
                <p class="flex items-center gap-2 font-semibold">
                    <FileText class="size-4" /> {{ document.code }} · Rev.
                    {{ document.revision }} · {{ document.title }}
                </p>
                <Link
                    v-if="document.canOpen"
                    :href="showDocument(document.id)"
                    class="mt-2 inline-block font-semibold text-primary hover:underline"
                    >Open document</Link
                >
                <p v-if="record.superseded" class="mt-2 text-muted-foreground">
                    This training refers to an earlier revision. Request a new
                    assignment for the current copy.
                </p>
                <p v-else-if="!acknowledged" class="mt-2 text-muted-foreground">
                    Acknowledge the controlled copy before submitting training
                    evidence.
                </p>
            </div>
        </section>
        <section class="space-y-4 rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Completion evidence</h2>
            <div v-if="record.evidence" class="rounded-xl bg-muted/60 p-3">
                <p class="text-sm leading-6 break-words whitespace-pre-wrap">
                    {{ record.evidence }}
                </p>
                <p
                    v-if="record.submitted_at"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    Submitted {{ formatDate(record.submitted_at) }}
                </p>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                No evidence submitted yet.
            </p>
            <Form
                v-if="canSubmit && acknowledged"
                v-bind="submit.form(record.id)"
                v-slot="{ errors, processing }"
                class="space-y-3"
            >
                <label class="grid gap-2 text-sm"
                    >Describe the training completed or competency demonstrated
                    <textarea
                        name="evidence"
                        rows="4"
                        maxlength="5000"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.evidence" />
                </label>
                <InputError :message="errors.workflow" /><Button
                    type="submit"
                    :disabled="processing"
                    >Submit for review</Button
                >
            </Form>
        </section>
        <section
            v-if="record.review_note || canReview"
            class="space-y-4 rounded-2xl border bg-card p-5"
        >
            <h2 class="font-semibold">Review</h2>
            <div v-if="record.review_note" class="rounded-xl bg-muted/60 p-3">
                <p class="text-xs font-semibold">
                    {{ record.reviewer_name
                    }}<span v-if="record.reviewed_at">
                        · {{ formatDate(record.reviewed_at) }}</span
                    >
                </p>
                <p
                    class="mt-2 text-sm leading-6 break-words whitespace-pre-wrap"
                >
                    {{ record.review_note }}
                </p>
            </div>
            <Form
                v-if="canReview"
                v-bind="review.form(record.id)"
                v-slot="{ errors, processing }"
                class="space-y-3"
            >
                <label class="grid max-w-sm gap-2 text-sm"
                    >Decision
                    <select
                        v-model="decision"
                        name="decision"
                        class="h-9 rounded-md border bg-background px-3"
                    >
                        <option value="verified">Verify completion</option>
                        <option value="returned">
                            Return for more evidence
                        </option></select
                    ><InputError :message="errors.decision" />
                </label>
                <label
                    v-if="decision === 'verified'"
                    class="grid max-w-sm gap-2 text-sm"
                    >Expiry date (optional)
                    <Input
                        name="expires_on"
                        type="date"
                        :min="today"
                    /><InputError :message="errors.expires_on" />
                </label>
                <label class="grid gap-2 text-sm"
                    >Review notes
                    <textarea
                        name="review_note"
                        rows="3"
                        maxlength="5000"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.review_note" />
                </label>
                <InputError :message="errors.workflow" /><Button
                    type="submit"
                    :disabled="processing"
                    >Save review</Button
                >
            </Form>
        </section>
    </div>
</template>
