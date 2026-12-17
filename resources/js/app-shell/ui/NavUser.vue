<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';
import type { UserIdentity } from '@/shared/types';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/shared/ui/primitives/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/shared/ui/primitives/sidebar';
import UserInfo from './UserInfo.vue';
import UserMenuContent from './UserMenuContent.vue';

const props = withDefaults(
  defineProps<{
    user?: UserIdentity;
    extensionPoint?: string | null;
  }>(),
  {
    user: undefined,
    extensionPoint: 'menus.nav-user',
  },
);

const page = usePage();
const user = computed<UserIdentity>(() => props.user ?? page.props.auth.user);
const { isMobile, state } = useSidebar();
</script>

<template>
  <SidebarMenu>
    <SidebarMenuItem>
      <DropdownMenu>
        <DropdownMenuTrigger as-child>
          <SidebarMenuButton
            size="lg"
            class="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
            data-test="sidebar-menu-button"
          >
            <UserInfo :user="user" />
            <ChevronsUpDown class="ml-auto size-4" />
          </SidebarMenuButton>
        </DropdownMenuTrigger>
        <DropdownMenuContent
          :extension-point="props.extensionPoint ?? undefined"
          :extension-context="$props"
          class="w-(--reka-dropdown-menu-trigger-width) min-w-56 rounded-lg"
          :side="isMobile ? 'bottom' : state === 'collapsed' ? 'left' : 'bottom'"
          align="end"
          :side-offset="4"
        >
          <slot :user="user">
            <UserMenuContent :user="user" />
          </slot>
        </DropdownMenuContent>
      </DropdownMenu>
    </SidebarMenuItem>
  </SidebarMenu>
</template>
