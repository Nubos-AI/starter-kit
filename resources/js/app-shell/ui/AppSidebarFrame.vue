<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import type { NavNode, NavSection } from '@/shared/types';
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from '@/shared/ui/primitives/sidebar';
import NavDrillDown from './NavDrillDown.vue';

const props = withDefaults(
  defineProps<{
    homeHref: NonNullable<InertiaLinkProps['href']>;
    mainSections: NavSection[];
    configuration?: NavNode[];
  }>(),
  { configuration: () => [] },
);
</script>

<template>
  <Sidebar collapsible="icon" variant="sidebar" class="[&_[data-sidebar=menu-button]]:text-base">
    <SidebarHeader>
      <slot name="header" />
      <SidebarMenu>
        <SidebarMenuItem>
          <SidebarMenuButton size="lg" as-child>
            <Link :href="props.homeHref" data-sidebar-home>
              <slot name="logo" />
            </Link>
          </SidebarMenuButton>
        </SidebarMenuItem>
      </SidebarMenu>
    </SidebarHeader>

    <SidebarContent>
      <slot name="before" />
      <NavDrillDown :main-sections="props.mainSections" :configuration="props.configuration" />
      <slot name="after" />
    </SidebarContent>

    <SidebarFooter>
      <slot name="footer" />
    </SidebarFooter>
  </Sidebar>
</template>
