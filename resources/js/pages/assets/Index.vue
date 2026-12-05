<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search, Wrench } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { index, show, store } from '@/routes/assets';
import { formatDate } from '../nonconformances/labels';

type Asset = {
    id: number;
    tag: string;
    name: string;
    location: string;
    next_due_on: string | null;
    on_hold: boolean;
};
const props = defineProps<{
    assets: { data: Asset[]; current_page: number; last_page: number };
    filter: string;
    search: string;
    today: string;
    canManage: boolean;
}>();
const adding = ref(false);
const searchInput = ref(props.search);
const filters = {
    all: 'All assets',
    mine: 'My service tasks',
    overdue: 'Overdue service',
};
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Assets', href: index() },
        ],
    },
});

function searchAssets() {
    router.get(
        index.url(),
        { filter: props.filter, search: searchInput.value },
        { preserveState: true },
    );
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-7 sm:px-8">
        <Head title="Assets" />
        <header
            class="flex flex-wrap items-end justify-between gap-4 rounded-2xl p-6 workspace-banner sm:p-8"
        >
            <div>
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    Assets
                </h1>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Track maintenance, calibration, inspections, and equipment
                    holds.
                </p>
            </div>
            <Button
                v-if="canManage"
                type="button"
                class="bg-primary text-primary-foreground hover:bg-primary/90"
                :aria-expanded="adding"
                @click="adding = !adding"
            >
                <Plus /> {{ adding ? 'Close form' : 'Register asset' }}
            </Button>
        </header>
        <section v-if="adding" class="rounded-2xl border bg-card p-5">
            <h2 class="mb-4 text-lg font-semibold">Register an asset</h2>
            <Form
                v-bind="store.form()"
                v-slot="{ errors, processing }"
                class="grid gap-4 sm:grid-cols-2"
            >
                <label class="grid gap-2 text-sm font-medium"
                    >Asset tag
                    <Input
                        name="tag"
                        placeholder="EQ-001"
                        required
                        maxlength="40"
                    /><InputError :message="errors.tag" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Equipment name
                    <Input name="name" required maxlength="180" /><InputError
                        :message="errors.name"
                    />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Location
                    <Input
                        name="location"
                        required
                        maxlength="180"
                    /><InputError :message="errors.location" />
                </label>
                <label class="grid gap-2 text-sm font-medium"
                    >Serial number (optional)
                    <Input name="serial_number" maxlength="180" /><InputError
                        :message="errors.serial_number"
                    />
                </label>
                <label class="grid gap-2 text-sm font-medium sm:col-span-2"
                    >Description (optional)
                    <textarea
                        name="description"
                        rows="3"
                        maxlength="3000"
                        class="rounded-md border bg-background p-3"
                    /><InputError :message="errors.description" />
                </label>
                <div>
                    <Button type="submit" :disabled="processing"
                        >Save asset</Button
                    >
                </div>
            </Form>
        </section>
        <section class="overflow-hidden rounded-2xl border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <nav aria-label="Asset filters" class="flex flex-wrap gap-1">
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
                <form class="flex gap-2" @submit.prevent="searchAssets">
                    <Input
                        v-model="searchInput"
                        type="search"
                        aria-label="Find equipment"
                        placeholder="Search by tag, name or location"
                        maxlength="100"
                        class="w-64 max-w-[65vw]"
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
            <ul v-if="assets.data.length" class="divide-y">
                <li v-for="asset in assets.data" :key="asset.id">
                    <Link
                        :href="show(asset.id)"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 hover:bg-muted/50"
                    >
                        <div class="min-w-0">
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ asset.tag }}
                            </p>
                            <p class="font-semibold break-words">
                                {{ asset.name }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ asset.location }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <Badge v-if="asset.on_hold" variant="destructive"
                                >On hold</Badge
                            >
                            <Badge
                                v-if="asset.next_due_on"
                                :variant="
                                    asset.next_due_on < today
                                        ? 'destructive'
                                        : 'outline'
                                "
                                >{{
                                    asset.next_due_on < today
                                        ? 'Overdue since '
                                        : 'Next due '
                                }}{{ formatDate(asset.next_due_on) }}</Badge
                            >
                            <span v-else class="text-muted-foreground"
                                >No service scheduled</span
                            >
                        </div>
                    </Link>
                </li>
            </ul>
            <div
                v-else
                class="grid justify-items-center gap-2 p-10 text-center"
            >
                <Wrench class="size-6 text-muted-foreground" />
                <p class="font-medium">No assets in this view</p>
            </div>
            <nav
                v-if="assets.last_page > 1"
                aria-label="Asset pages"
                class="flex justify-end gap-2 border-t p-4"
            >
                <Button
                    v-if="assets.current_page > 1"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    search,
                                    page: assets.current_page - 1,
                                },
                            })
                        "
                        >Previous</Link
                    ></Button
                >
                <Button
                    v-if="assets.current_page < assets.last_page"
                    as-child
                    variant="outline"
                    ><Link
                        :href="
                            index({
                                query: {
                                    filter,
                                    search,
                                    page: assets.current_page + 1,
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
