<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from '@/shared/composables/useI18n';
import AlertError from '@/shared/ui/AlertError.vue';
import ConfirmDialog from '@/shared/ui/ConfirmDialog.vue';
import FormField from '@/shared/ui/FormField.vue';
import { Textarea } from '@/shared/ui/primitives/textarea';

const { t } = useI18n();

const props = withDefaults(
  defineProps<{
    open: boolean;
    description: string;
    pending?: boolean;
    requiresReason?: boolean;
    error?: string | null;
    deleteError?: string | null;
  }>(),
  { pending: false, requiresReason: false, error: null, deleteError: null },
);

const alertMessage = computed<string | null>(() => props.deleteError ?? (props.requiresReason ? null : props.error));

const reason = defineModel<string>('reason', { required: true });

const emit = defineEmits<{
  confirm: [];
  cancel: [];
}>();
</script>

<template>
  <ConfirmDialog
    :open="props.open"
    :title="t('i18n.components.engine.records.record_delete_dialog.delete_record')"
    :description="props.description"
    :confirm-label="t('i18n.components.engine.records.record_delete_dialog.delete')"
    variant="destructive"
    :pending="props.pending"
    @confirm="emit('confirm')"
    @cancel="emit('cancel')"
  >
    <FormField
      v-if="props.requiresReason"
      for="deletion_reason"
      :label="t('i18n.components.engine.records.record_delete_dialog.reason_for_deletion')"
      :error="props.error ?? undefined"
    >
      <Textarea
        id="deletion_reason"
        v-model="reason"
        name="deletion_reason"
        rows="3"
        data-testid="deletion-reason"
        :placeholder="t('i18n.components.engine.records.record_delete_dialog.why_is_this_record_being_deleted')"
      />
    </FormField>
    <AlertError v-if="alertMessage !== null" :message="alertMessage" data-record-delete-error />
  </ConfirmDialog>
</template>
