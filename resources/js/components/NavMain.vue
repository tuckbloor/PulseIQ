<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

defineProps<{ label: string; items: NavItem[]; activeHref?: string }>();
const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <SidebarGroup class="px-3 py-0 group-data-[collapsible=icon]:px-2">
        <SidebarGroupLabel
            class="h-6 px-2 text-[0.66rem] font-semibold tracking-[0.12em] uppercase"
            >{{ label }}</SidebarGroupLabel
        >
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="activeHref === toUrl(item.href)"
                    :tooltip="item.title"
                    class="h-8 rounded-md data-[active=true]:font-semibold"
                >
                    <Link
                        :href="item.href"
                        :aria-current="
                            isCurrentUrl(item.href)
                                ? 'page'
                                : activeHref === toUrl(item.href)
                                  ? 'location'
                                  : undefined
                        "
                    >
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
