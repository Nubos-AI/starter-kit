<script setup lang="ts">
import { computed } from 'vue';
import type { DomainProofRecord } from '@/domains/workspace-access/data';
import { useI18n } from '@/shared/composables/useI18n';
import { formatDateTime } from '@/shared/lib/formatDate';
import { DOMAIN_VERIFICATION } from '@/shared/lib/statusMaps';
import DetailItem from '@/shared/ui/DetailItem.vue';
import DetailList from '@/shared/ui/DetailList.vue';
import InputError from '@/shared/ui/InputError.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/shared/ui/primitives/card';
import { StatusBadge } from '@/shared/ui/primitives/status-badge';

const props = defineProps<{
  storedDomain: string | null;
  domainVerifiedAt: string | null;
  domainProof: DomainProofRecord | null;
  canUpdate: boolean;
  verificationError?: string;
  proofHint?: string;
  isVerifying: boolean;
}>();

const emit = defineEmits<{ verify: [] }>();

const { t } = useI18n();

const verificationState = computed<string>(() => (props.domainVerifiedAt === null ? 'pending' : 'verified'));
</script>

<template>
  <Card>
    <CardHeader>
      <CardTitle>{{ t('i18n.components.tenancy.own_domain_cards.verification') }}</CardTitle>
      <CardDescription>{{ t('i18n.components.tenancy.own_domain_cards.verification_description') }}</CardDescription>
    </CardHeader>
    <CardContent class="grid gap-3">
      <p v-if="props.storedDomain === null" class="text-sm text-muted-foreground">
        {{ t('i18n.components.tenancy.own_domain_cards.no_domain') }}
      </p>
      <div v-else class="flex flex-wrap items-center gap-3" :data-welcome-verification="verificationState">
        <StatusBadge :map="DOMAIN_VERIFICATION" :status="verificationState" />
        <span class="text-sm text-muted-foreground">{{
          props.domainVerifiedAt === null
            ? t('i18n.components.tenancy.own_domain_cards.pending')
            : t('i18n.components.tenancy.own_domain_cards.verified_at', {
                value1: formatDateTime(props.domainVerifiedAt),
              })
        }}</span>
      </div>
      <div
        v-if="
          props.storedDomain !== null &&
          props.domainVerifiedAt === null &&
          props.domainProof !== null &&
          props.proofHint !== undefined
        "
        class="grid gap-1"
        data-domain-proof
      >
        <p class="text-xs text-muted-foreground">
          {{ props.proofHint }}
        </p>
        <DetailList compact>
          <DetailItem :label="t('i18n.components.tenancy.own_domain_cards.proof_record_name')">
            <span class="font-mono break-all" data-domain-proof-name>{{ props.domainProof.recordName }}</span>
          </DetailItem>
          <DetailItem :label="t('i18n.components.tenancy.own_domain_cards.proof_record_value')">
            <span class="font-mono break-all" data-domain-proof-value>{{ props.domainProof.recordValue }}</span>
          </DetailItem>
        </DetailList>
      </div>
      <InputError :message="props.verificationError" />
      <div v-if="props.canUpdate && props.storedDomain !== null">
        <Button
          type="button"
          variant="outline"
          :disabled="props.isVerifying"
          data-welcome-verify
          @click="emit('verify')"
        >
          {{ t('i18n.components.tenancy.own_domain_cards.verify') }}
        </Button>
      </div>
    </CardContent>
  </Card>
</template>
