<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useI18n } from '@/shared/composables/useI18n';
import { cn } from '@/shared/lib/utils';
import { Button } from '@/shared/ui/primitives/button';
import type { ButtonVariants } from '@/shared/ui/primitives/button';

const holdDuration = 2000;

const props = withDefaults(
  defineProps<{
    variant?: ButtonVariants['variant'];
    size?: ButtonVariants['size'];
    disabled?: boolean;
  }>(),
  { variant: 'destructive', size: 'default', disabled: false },
);

const emit = defineEmits<{
  confirm: [];
}>();

const { t } = useI18n();

const isHolding = ref(false);
const hint = computed<string>(() => t('i18n.components.hold_to_delete_button.hold_to_delete'));

let holdTimer: ReturnType<typeof setTimeout> | undefined;

function release(): void {
  clearTimeout(holdTimer);
  isHolding.value = false;
}

function hold(): void {
  if (props.disabled || isHolding.value) {
    return;
  }

  isHolding.value = true;
  holdTimer = setTimeout(() => {
    release();
    emit('confirm');
  }, holdDuration);
}

function pressKey(event: KeyboardEvent): void {
  if (!event.repeat) {
    hold();
  }
}

function press(event: PointerEvent): void {
  if (event.button === 0) {
    hold();
  }
}

function confirmFromAssistiveTechnology(event: MouseEvent): void {
  if (event.detail === 0 && !props.disabled) {
    release();
    emit('confirm');
  }
}

watch(
  () => props.disabled,
  (isDisabled) => {
    if (isDisabled) {
      release();
    }
  },
);

onUnmounted(release);
</script>

<template>
  <Button
    type="button"
    :variant="variant"
    :size="size"
    :disabled="disabled"
    :title="hint"
    :class="
      cn(
        'relative isolate touch-none overflow-hidden transition-[color,background-color,scale] select-none',
        isHolding && 'scale-97',
      )
    "
    :data-holding="isHolding ? '' : undefined"
    data-hold-to-delete
    @pointerdown="press"
    @pointerup="release"
    @pointerleave="release"
    @pointercancel="release"
    @keydown.enter.prevent="pressKey"
    @keydown.space.prevent="pressKey"
    @keyup.enter.prevent="release"
    @keyup.space.prevent="release"
    @blur="release"
    @contextmenu.prevent
    @click.prevent="confirmFromAssistiveTechnology"
  >
    <span
      aria-hidden="true"
      class="absolute inset-0 -z-1 origin-left bg-black/35 transition-[scale]"
      :class="isHolding ? 'scale-x-100 duration-2000 ease-linear' : 'scale-x-0 duration-200 ease-out'"
    />
    <slot>{{ hint }}</slot>
  </Button>
</template>
