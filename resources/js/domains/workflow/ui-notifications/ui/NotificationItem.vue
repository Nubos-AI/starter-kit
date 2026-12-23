<script setup lang="ts">
import { Archive, Clock, Mail, MailOpen, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import type { NotificationItem } from '@/domains/workflow/data';
import { useI18n } from '@/shared/composables/useI18n';
import HoldToDeleteButton from '@/shared/ui/HoldToDeleteButton.vue';
import { Badge } from '@/shared/ui/primitives/badge';
import { Button } from '@/shared/ui/primitives/button';

const { t, d } = useI18n();

const props = defineProps<{
  item: NotificationItem;
}>();

const emit = defineEmits<{
  (event: 'read', inbox: string): void;
  (event: 'unread', inbox: string): void;
  (event: 'snooze', inbox: string): void;
  (event: 'archive', inbox: string): void;
  (event: 'delete', inbox: string): void;
}>();

const isRead = computed<boolean>(() => props.item.readAt !== null);

const title = computed<string>(() => {
  const dataTitle = props.item.data?.title;

  if (typeof dataTitle === 'string' && dataTitle.trim().length > 0) {
    return dataTitle;
  }

  const label = props.item.type.replace(/[._]/g, ' ').trim();

  return label.length > 0
    ? label.charAt(0).toUpperCase() + label.slice(1)
    : t('i18n.components.notifications.notification_item.notification');
});

const body = computed<string>(() => {
  const dataBody = props.item.data?.body;

  return typeof dataBody === 'string' ? dataBody : '';
});

const actionUrl = computed<string | null>(() => {
  const dataUrl = props.item.data?.url;

  return typeof dataUrl === 'string' && /^https?:\/\//.test(dataUrl) ? dataUrl : null;
});

const timestamp = computed<string>(() => {
  if (props.item.createdAt === null) {
    return '';
  }

  const date = new Date(props.item.createdAt);

  if (Number.isNaN(date.getTime())) {
    return '';
  }

  return d(date, { dateStyle: 'medium', timeStyle: 'short' });
});

const isHighPriority = computed<boolean>(() => props.item.priority === 'high' || props.item.priority === 'urgent');
</script>

<template>
  <li class="flex items-start gap-3 rounded-md border border-border bg-card p-3" :class="isRead ? 'opacity-70' : ''">
    <span
      class="mt-1.5 size-2 shrink-0 rounded-full"
      :class="isRead ? 'bg-transparent' : 'bg-primary'"
      :aria-hidden="true"
    />

    <div class="flex min-w-0 flex-1 flex-col gap-1">
      <div class="flex items-center gap-2">
        <p class="truncate text-sm font-medium">{{ title }}</p>
        <Badge v-if="isHighPriority" variant="destructive">
          {{ t('i18n.components.notifications.notification_item.important') }}
        </Badge>
        <span v-if="!isRead" class="sr-only">{{ t('i18n.components.notifications.notification_item.unread') }}</span>
      </div>
      <p v-if="body" class="text-sm text-muted-foreground">
        {{ body }}
      </p>
      <p v-if="timestamp" class="text-xs text-muted-foreground">
        {{ timestamp }}
      </p>
      <div v-if="actionUrl !== null">
        <Button as-child variant="outline" size="sm" data-notification-open>
          <a :href="actionUrl">{{ t('i18n.components.notifications.notification_item.open') }}</a>
        </Button>
      </div>
    </div>

    <div class="flex shrink-0 items-center gap-1">
      <Button
        v-if="!isRead"
        variant="ghost"
        size="icon-sm"
        :aria-label="t('i18n.components.notifications.notification_item.mark_as_read')"
        @click="emit('read', item.id)"
      >
        <MailOpen />
      </Button>
      <Button
        v-else
        variant="ghost"
        size="icon-sm"
        :aria-label="t('i18n.components.notifications.notification_item.mark_as_unread')"
        @click="emit('unread', item.id)"
      >
        <Mail />
      </Button>
      <Button
        variant="ghost"
        size="icon-sm"
        :aria-label="t('i18n.components.notifications.notification_item.snooze')"
        @click="emit('snooze', item.id)"
      >
        <Clock />
      </Button>
      <Button
        variant="ghost"
        size="icon-sm"
        :aria-label="t('i18n.components.notifications.notification_item.archive')"
        @click="emit('archive', item.id)"
      >
        <Archive />
      </Button>
      <HoldToDeleteButton
        variant="plain"
        size="icon-sm"
        class="icon-danger hover:icon-danger-hovered"
        :aria-label="t('i18n.components.notifications.notification_item.delete')"
        @confirm="emit('delete', item.id)"
      >
        <Trash2 />
      </HoldToDeleteButton>
    </div>
  </li>
</template>
