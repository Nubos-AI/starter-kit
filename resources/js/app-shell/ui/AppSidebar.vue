<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { home } from '@/routes';
import type { NavNode, NavSection } from '@/shared/types';
import UiExtensionPoint from '@/shared/ui/UiExtensionPoint.vue';
import AppLogo from './AppLogo.vue';
import AppSidebarFrame from './AppSidebarFrame.vue';
import NavUser from './NavUser.vue';

const page = usePage();

const mainSections = computed<NavSection[]>(() => page.props.navigation?.main ?? []);

const configurationNodes = computed<NavNode[]>(() => page.props.navigation?.configuration ?? []);
</script>

<template>
  <AppSidebarFrame :home-href="home()" :main-sections="mainSections" :configuration="configurationNodes">
    <template #header>
      <UiExtensionPoint name="sidebar.header" />
    </template>
    <template #logo>
      <AppLogo />
    </template>
    <template #before>
      <UiExtensionPoint name="sidebar.before" />
    </template>
    <template #after>
      <UiExtensionPoint name="sidebar.after" />
    </template>
    <template #footer>
      <UiExtensionPoint name="sidebar.footer" />
      <NavUser />
    </template>
  </AppSidebarFrame>
  <slot />
</template>
