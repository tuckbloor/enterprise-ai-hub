<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

defineProps<{ label: string; items: NavItem[] }>();

const { isCurrentUrl } = useCurrentUrl();
const { setOpenMobile } = useSidebar();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel
            class="mb-1 h-6 px-2 text-[10px] font-semibold tracking-widest text-sidebar-foreground/60 uppercase"
            >{{ label }}</SidebarGroupLabel
        >
        <SidebarMenu class="gap-1">
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(item.href)"
                    :tooltip="item.title"
                    class="group/nav h-8 gap-3 rounded-lg px-2.5 text-sidebar-foreground/85 data-[active=true]:bg-[#d7f88d] data-[active=true]:text-[#152720] data-[active=true]:hover:bg-[#e3ffa7] data-[active=true]:hover:text-[#152720]"
                >
                    <Link
                        :href="item.href"
                        :aria-current="
                            isCurrentUrl(item.href) ? 'page' : undefined
                        "
                        @click="setOpenMobile(false)"
                    >
                        <component :is="item.icon" aria-hidden="true" />
                        <span>{{ item.title }}</span>
                        <ChevronRight
                            aria-hidden="true"
                            class="ml-auto size-3! opacity-0 group-data-[active=true]/nav:opacity-100 group-data-[collapsible=icon]:hidden"
                        />
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
