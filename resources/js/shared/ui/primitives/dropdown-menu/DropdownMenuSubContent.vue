<script setup lang="ts">
import UiExtensionPoint from "@/shared/ui/UiExtensionPoint.vue"
import type { DropdownMenuSubContentEmits, DropdownMenuSubContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import {
  DropdownMenuSubContent,
  useForwardPropsEmits,
} from "reka-ui"
import { cn } from "@/shared/lib/utils"

const props = defineProps<DropdownMenuSubContentProps & { class?: HTMLAttributes["class"]; extensionPoint?: string; extensionContext?: object }>()
const emits = defineEmits<DropdownMenuSubContentEmits>()

const delegatedProps = reactiveOmit(props, "class", "extensionPoint", "extensionContext")

const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <DropdownMenuSubContent
    data-slot="dropdown-menu-sub-content"
    v-bind="forwarded"
    :class="cn('bg-popover text-popover-foreground data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-75 data-[state=open]:zoom-in-50 z-50 min-w-[8rem] origin-(--reka-dropdown-menu-content-transform-origin) overflow-hidden rounded-lg border p-1 shadow-none motion-menu', props.class)"
  >
    <UiExtensionPoint v-if="extensionPoint" :name="`${extensionPoint}.before`" :context="extensionContext" />
    <slot />
    <UiExtensionPoint v-if="extensionPoint" :name="extensionPoint" :context="extensionContext" />
  </DropdownMenuSubContent>
</template>
