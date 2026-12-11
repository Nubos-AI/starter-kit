<script setup lang="ts">
import type { TenantSite } from '@/domains/workspace-access/data';
import { useI18n } from '@/shared/composables/useI18n';
import { DOMAIN_VERIFICATION } from '@/shared/lib/statusMaps';
import CardSection from '@/shared/ui/CardSection.vue';
import DetailItem from '@/shared/ui/DetailItem.vue';
import DetailList from '@/shared/ui/DetailList.vue';
import { StatusBadge } from '@/shared/ui/primitives/status-badge';
import TextLink from '@/shared/ui/TextLink.vue';

const props = defineProps<{
  sites: TenantSite[];
}>();

const { t } = useI18n();
</script>

<template>
  <div class="flex flex-col gap-6" data-tenant-sites>
    <CardSection
      v-for="site in props.sites"
      :key="site.key"
      :title="site.label"
      :description="t('i18n.pages.organisation.welcome_page.site_description')"
      :data-tenant-site="site.key"
    >
      <template v-if="site.editUrl !== null" #actions>
        <TextLink :href="site.editUrl" data-tenant-site-edit>{{
          t('i18n.pages.organisation.welcome_page.manage_site')
        }}</TextLink>
      </template>

      <DetailList>
        <DetailItem variant="inline" :label="t('i18n.pages.organisation.welcome_page.address')">
          <span class="break-all" data-tenant-site-address>{{ site.defaultUrl }}</span>
        </DetailItem>
        <DetailItem variant="inline" :label="t('i18n.components.tenancy.own_domain_cards.domain')">
          <span v-if="site.domain === null" class="text-muted-foreground">
            {{ t('i18n.components.tenancy.own_domain_cards.no_domain') }}
          </span>
          <span v-else class="flex flex-wrap items-center gap-3">
            <span class="break-all" data-tenant-site-domain>{{ site.domain }}</span>
            <StatusBadge :map="DOMAIN_VERIFICATION" :status="site.isVerified ? 'verified' : 'pending'" />
          </span>
        </DetailItem>
      </DetailList>
    </CardSection>
  </div>
</template>
