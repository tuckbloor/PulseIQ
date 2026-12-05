<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search, Users } from '@lucide/vue';
import { ref } from 'vue';
import PartnerFields from '@/components/PartnerFields.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/customers';

type Customer = {
    id: number;
    code: string;
    name: string;
    open_complaints: number;
    overdue_responses: number;
};
const props = defineProps<{
    customers: { data: Customer[]; current_page: number; last_page: number };
    search: string;
}>();
const adding = ref(false);
const searchInput = ref(props.search);
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Customers', href: index() },
        ],
    },
});
function searchCustomers() {
    router.get(
        index.url(),
        { search: searchInput.value },
        { preserveState: true },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="Customers" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Customers
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Log complaints and feedback, track responses, and follow up
                    through CAPA.
                </p>
            </div>
            <Button
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="adding"
                @click="adding = !adding"
                ><Plus />
                {{ adding ? 'Close form' : 'Register customer' }}</Button
            >
        </header>
        <section v-if="adding" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Register a customer</h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="space-y-4"
            >
                <PartnerFields
                    name-label="Customer name"
                    :errors="errors"
                /><Button type="submit" :disabled="processing"
                    >Save customer</Button
                >
            </Form>
        </section>
        <section class="overflow-hidden rounded-2xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <h2 class="font-semibold">Customer register</h2>
                <form class="flex gap-2" @submit.prevent="searchCustomers">
                    <Input
                        v-model="searchInput"
                        type="search"
                        aria-label="Search customers"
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
            <ul v-if="customers.data.length" class="divide-y">
                <li v-for="customer in customers.data" :key="customer.id">
                    <Link
                        :href="show(customer.id)"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ customer.code }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ customer.name }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge variant="outline"
                                >{{ customer.open_complaints }} open
                                {{
                                    customer.open_complaints === 1
                                        ? 'complaint'
                                        : 'complaints'
                                }}</Badge
                            >
                            <Badge
                                v-if="customer.overdue_responses"
                                variant="destructive"
                                >{{ customer.overdue_responses }} overdue</Badge
                            >
                        </div>
                    </Link>
                </li>
            </ul>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <Users class="size-6 text-muted-foreground" />
                <p class="font-medium">No matching customers</p>
            </div>
            <nav
                v-if="customers.last_page > 1"
                aria-label="Customer pages"
                class="flex justify-end gap-2 border-t p-4"
            >
                <Button
                    v-if="customers.current_page > 1"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    search,
                                    page: customers.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="customers.current_page < customers.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    search,
                                    page: customers.current_page + 1,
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
