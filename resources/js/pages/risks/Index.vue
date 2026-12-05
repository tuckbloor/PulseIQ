<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Plus, ShieldAlert } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/risks';
import { formatDate } from '../nonconformances/labels';

type Risk = {
    id: number;
    reference: string;
    title: string;
    owner_name: string;
    likelihood: number;
    impact: number;
    residual_likelihood: number | null;
    residual_impact: number | null;
    review_due_on: string;
    closed_at: string | null;
    open_mitigations: number;
};
const props = defineProps<{
    risks: { data: Risk[]; current_page: number; last_page: number };
    filter: string;
    today: string;
    source: { id: number; question: string } | null;
    owners: { id: number; name: string; email: string }[];
}>();
const creating = ref(Boolean(props.source));
const filters = { open: 'Open risks', overdue: 'Overdue', closed: 'Closed' };
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Risk register', href: index() },
        ],
    },
});
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="Risk register" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Risk register
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Assess likelihood and impact, assign mitigations, and review
                    the remaining risk.
                </p>
            </div>
            <Button
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="creating"
                @click="creating = !creating"
            >
                <Plus /> {{ creating ? 'Close form' : 'Log a risk' }}
            </Button>
        </header>
        <section v-if="creating" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Log a risk</h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <div
                    v-if="source"
                    class="rounded-lg bg-muted/65 p-3 text-sm sm:col-span-2"
                >
                    <input type="hidden" name="finding_id" :value="source.id" />
                    <p class="font-medium">Related audit finding</p>
                    <p class="mt-1 text-muted-foreground">
                        {{ source.question }}
                    </p>
                    <InputError :message="errors.finding_id" />
                </div>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Risk title
                    <Input name="title" required maxlength="180" /><InputError
                        :message="errors.title"
                    />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Risk and potential consequences
                    <textarea
                        name="description"
                        rows="3"
                        maxlength="5000"
                        required
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.description" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Likelihood
                    <Input
                        name="likelihood"
                        type="number"
                        min="1"
                        max="5"
                        required
                    /><span class="text-xs font-normal text-muted-foreground"
                        >1 = rare · 5 = almost certain</span
                    ><InputError :message="errors.likelihood" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Impact
                    <Input
                        name="impact"
                        type="number"
                        min="1"
                        max="5"
                        required
                    /><span class="text-xs font-normal text-muted-foreground"
                        >1 = negligible · 5 = severe</span
                    ><InputError :message="errors.impact" />
                </label>
                <label
                    v-if="owners.length"
                    class="grid min-w-0 gap-2 text-sm font-medium"
                    >Owner
                    <select
                        name="owner_id"
                        class="h-9 min-w-0 rounded-md border bg-background px-3"
                    >
                        <option value="">Assign to me</option>
                        <option
                            v-for="owner in owners"
                            :key="owner.id"
                            :value="owner.id"
                        >
                            {{ owner.name }} ({{ owner.email }})
                        </option>
                    </select>
                    <InputError :message="errors.owner_id" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Review due
                    <Input
                        name="review_due_on"
                        type="date"
                        :min="today"
                        required
                    /><InputError :message="errors.review_due_on" />
                </label>
                <div class="sm:col-span-2">
                    <Button type="submit" :disabled="processing"
                        >Save risk</Button
                    >
                </div>
            </Form>
        </section>

        <section class="overflow-hidden rounded-2xl border bg-card">
            <nav
                aria-label="Risk filters"
                class="flex flex-wrap gap-1 border-b p-4"
            >
                <Button
                    v-for="(label, value) in filters"
                    :key="value"
                    as-child
                    :variant="filter === value ? 'secondary' : 'ghost'"
                >
                    <Link
                        :href="index({ query: { filter: value } })"
                        :aria-current="filter === value ? 'page' : undefined"
                        >{{ label }}</Link
                    >
                </Button>
            </nav>
            <ul v-if="risks.data.length" class="divide-y">
                <li v-for="risk in risks.data" :key="risk.id">
                    <Link
                        :href="show(risk.id)"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ risk.reference }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ risk.title }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ risk.owner_name
                                }}<span v-if="!risk.closed_at">
                                    · Review due
                                    {{ formatDate(risk.review_due_on) }}</span
                                >
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge variant="outline"
                                >Initial score
                                {{ risk.likelihood * risk.impact }}/25</Badge
                            >
                            <Badge
                                v-if="
                                    risk.residual_likelihood &&
                                    risk.residual_impact
                                "
                                variant="secondary"
                                >Residual
                                {{
                                    risk.residual_likelihood *
                                    risk.residual_impact
                                }}/25</Badge
                            >
                            <Badge
                                v-if="risk.open_mitigations"
                                variant="secondary"
                                >{{ risk.open_mitigations }} open</Badge
                            >
                            <Badge
                                v-if="
                                    !risk.closed_at &&
                                    risk.review_due_on < today
                                "
                                variant="destructive"
                                >Review overdue</Badge
                            >
                        </div>
                    </Link>
                </li>
            </ul>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <ShieldAlert class="size-6 text-muted-foreground" />
                <p class="font-medium">No {{ filter }} risks</p>
            </div>
            <nav
                v-if="risks.last_page > 1"
                class="flex justify-end gap-2 border-t p-4"
                aria-label="Risk pages"
            >
                <Button v-if="risks.current_page > 1" as-child variant="outline"
                    ><Link
                        :href="
                            index({
                                query: { filter, page: risks.current_page - 1 },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="risks.current_page < risks.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: { filter, page: risks.current_page + 1 },
                            })
                        "
                        >Next</Link
                    ></Button
                >
            </nav>
        </section>
    </div>
</template>
