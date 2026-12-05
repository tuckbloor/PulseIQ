<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Building2, Plus, Search } from '@lucide/vue';
import { ref } from 'vue';
import PartnerFields from '@/components/PartnerFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/suppliers';
import { formatDate } from '../nonconformances/labels';

type Supplier = {
    id: number;
    code: string;
    name: string;
    status: string;
    next_review_on: string | null;
};
const props = defineProps<{
    suppliers: { data: Supplier[]; current_page: number; last_page: number };
    canManage: boolean;
    filter: string;
    search: string;
    today: string;
}>();
const adding = ref(false);
const searchInput = ref(props.search);
const filters = {
    all: 'All suppliers',
    approved: 'Approved',
    due: 'Reviews due',
};
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Suppliers', href: index() },
        ],
    },
});
function searchSuppliers() {
    router.get(
        index.url(),
        { filter: props.filter, search: searchInput.value },
        { preserveState: true },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="Suppliers" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Suppliers
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Check approval status, review delivery performance, and
                    track supplier defects.
                </p>
            </div>
            <Button
                v-if="canManage"
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="adding"
                @click="adding = !adding"
                ><Plus />
                {{ adding ? 'Close form' : 'Register supplier' }}</Button
            >
        </header>
        <section v-if="adding" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Register a supplier</h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="space-y-4"
            >
                <PartnerFields
                    name-label="Supplier name"
                    include-scope
                    :errors="errors"
                /><Button type="submit" :disabled="processing"
                    >Save supplier</Button
                >
            </Form>
        </section>
        <section class="overflow-hidden rounded-2xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <nav aria-label="Supplier filters" class="flex flex-wrap gap-1">
                    <Button
                        v-for="(label, value) in filters"
                        :key="value"
                        as-child
                        :variant="filter === value ? 'secondary' : 'ghost'"
                    >
                        <Link
                            :href="index({ query: { filter: value, search } })"
                            :aria-current="
                                filter === value ? 'page' : undefined
                            "
                            >{{ label }}</Link
                        >
                    </Button>
                </nav>
                <form class="flex gap-2" @submit.prevent="searchSuppliers">
                    <Input
                        v-model="searchInput"
                        type="search"
                        aria-label="Search suppliers"
                        placeholder="Find by code or name"
                        maxlength="100"
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        size="icon"
                        aria-label="Search"
                        ><Search
                    /></Button>
                </form>
            </div>
            <ul v-if="suppliers.data.length" class="divide-y">
                <li v-for="supplier in suppliers.data" :key="supplier.id">
                    <Link
                        :href="show(supplier.id)"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ supplier.code }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ supplier.name }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge
                                :variant="
                                    supplier.status === 'suspended'
                                        ? 'destructive'
                                        : 'outline'
                                "
                                class="capitalize"
                                >{{ supplier.status }}</Badge
                            >
                            <Badge
                                v-if="supplier.next_review_on"
                                :variant="
                                    supplier.next_review_on < today
                                        ? 'destructive'
                                        : 'secondary'
                                "
                                >{{
                                    supplier.next_review_on < today
                                        ? 'Review overdue'
                                        : 'Review ' +
                                          formatDate(supplier.next_review_on)
                                }}</Badge
                            >
                        </div>
                    </Link>
                </li>
            </ul>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <Building2 class="size-6 text-muted-foreground" />
                <p class="font-medium">No suppliers in this view</p>
            </div>
            <nav
                v-if="suppliers.last_page > 1"
                aria-label="Supplier pages"
                class="flex justify-end gap-2 border-t p-4"
            >
                <Button
                    v-if="suppliers.current_page > 1"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    search,
                                    page: suppliers.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="suppliers.current_page < suppliers.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    search,
                                    page: suppliers.current_page + 1,
                                },
                            })
                        "
                        >Next</Link
                    ></Button
                >
            </nav>
        </section>
    </div>
</template>
