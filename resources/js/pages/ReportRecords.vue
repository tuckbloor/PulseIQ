<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Download } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { show as asset } from '@/routes/assets';
import { show as audit } from '@/routes/audits';
import { feedback } from '@/routes/customers';
import { show as document } from '@/routes/documents';
import { show as ncr } from '@/routes/nonconformances';
import { index, recordsExport } from '@/routes/reports';
import { show as risk } from '@/routes/risks';
import { show as supplier } from '@/routes/suppliers';
import { show as training } from '@/routes/training';

const destinations = {
    documents: document,
    nonconformances: ncr,
    audits: audit,
    risks: risk,
    training,
    assets: asset,
    suppliers: supplier,
};

type RecordRow = {
    row_id: number;
    id: number;
    title: string;
    customer_id?: number;
};

const props = defineProps<{
    module: keyof typeof destinations | 'customers';
    moduleName: string;
    metric: string;
    period: { from: string; to: string };
    records: {
        data: RecordRow[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

function recordLink(row: RecordRow) {
    if (props.module === 'customers') {
        return feedback({ customer: row.customer_id!, feedback: row.id });
    }

    return destinations[props.module](row.id);
}
</script>

<template>
    <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-7 sm:px-8">
        <Head :title="metric" />
        <header class="rounded-2xl p-6 workspace-banner sm:p-8">
            <Link
                :href="index({ query: period })"
                class="mb-4 inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" /> Quality reports
            </Link>
            <p class="text-sm font-medium text-muted-foreground">
                {{ moduleName }}
            </p>
            <Button as-child variant="outline" class="float-right ml-3">
                <a
                    :href="
                        recordsExport.url(module, {
                            query: { ...period, metric },
                        })
                    "
                    ><Download /> Records CSV</a
                >
            </Button>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight">
                {{ metric }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ records.total }}
                {{ records.total === 1 ? 'result' : 'results' }}
            </p>
        </header>

        <ul
            v-if="records.data.length"
            class="divide-y overflow-hidden rounded-xl border bg-card"
        >
            <li v-for="row in records.data" :key="row.row_id">
                <Link
                    :href="recordLink(row)"
                    class="flex items-center justify-between gap-3 px-5 py-4 text-sm font-medium hover:bg-muted/60"
                >
                    <span class="break-words">{{ row.title }}</span>
                    <ArrowRight class="size-4 shrink-0 text-muted-foreground" />
                </Link>
            </li>
        </ul>
        <p
            v-else
            class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
        >
            No matching records.
        </p>

        <nav
            v-if="records.last_page > 1"
            aria-label="Report pages"
            class="flex flex-wrap items-center gap-3"
        >
            <Button v-if="records.prev_page_url" as-child variant="outline"
                ><Link :href="records.prev_page_url">Previous</Link></Button
            >
            <p class="text-sm text-muted-foreground">
                Page {{ records.current_page }} of {{ records.last_page }}
            </p>
            <Button v-if="records.next_page_url" as-child variant="outline"
                ><Link :href="records.next_page_url">Next</Link></Button
            >
        </nav>
    </div>
</template>
