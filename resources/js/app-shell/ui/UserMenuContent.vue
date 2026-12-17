<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Settings } from '@lucide/vue';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { useI18n } from '@/shared/composables/useI18n';
import type { UserIdentity } from '@/shared/types';
import {
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
} from '@/shared/ui/primitives/dropdown-menu';
import UserInfo from './UserInfo.vue';

const { t } = useI18n();

type Props = {
  user: UserIdentity;
  settingsHref?: NonNullable<InertiaLinkProps['href']>;
  settingsLabel?: string;
  logoutHref?: NonNullable<InertiaLinkProps['href']>;
};

const handleLogout = () => {
  router.flushAll();
};

const props = withDefaults(defineProps<Props>(), {
  settingsHref: undefined,
  settingsLabel: undefined,
  logoutHref: undefined,
});
</script>

<template>
  <DropdownMenuLabel class="p-0 font-normal">
    <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
      <UserInfo :user="props.user" :show-email="true" />
    </div>
  </DropdownMenuLabel>
  <DropdownMenuSeparator />
  <DropdownMenuGroup>
    <DropdownMenuItem :as-child="true">
      <Link class="block w-full cursor-pointer" :href="props.settingsHref ?? edit()" prefetch data-user-menu-settings>
        <Settings class="mr-2 h-4 w-4" />
        {{ props.settingsLabel ?? t('i18n.components.user_menu_content.settings') }}
      </Link>
    </DropdownMenuItem>
  </DropdownMenuGroup>
  <slot />
  <DropdownMenuSeparator />
  <DropdownMenuItem :as-child="true">
    <Link
      class="block w-full cursor-pointer"
      :href="props.logoutHref ?? logout()"
      @click="handleLogout"
      as="button"
      data-test="logout-button"
    >
      <LogOut class="mr-2 h-4 w-4" />
      {{ t('i18n.components.user_menu_content.sign_out') }}
    </Link>
  </DropdownMenuItem>
</template>
