<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const name = usePage().props.name;
</script>

<template>
    <div
        class="grid size-8 shrink-0 place-items-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground"
    >
        <AppLogoIcon class="size-4.5" />
    </div>
    <div class="grid min-w-0 flex-1 text-left">
        <span
            class="truncate text-base leading-tight font-semibold tracking-tight"
            >{{ name }}</span
        >
        <span
            class="truncate text-[0.68rem] leading-tight text-muted-foreground"
            >Quality management</span
        >
    </div>
</template>
