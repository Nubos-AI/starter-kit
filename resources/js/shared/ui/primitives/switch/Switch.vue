<script setup lang="ts">
import type { SwitchRootEmits, SwitchRootProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { ref } from "vue"
import { SwitchRoot, SwitchThumb, useForwardPropsEmits } from "reka-ui"
import { cn } from "@/shared/lib/utils"

const props = defineProps<SwitchRootProps & { class?: HTMLAttributes["class"] }>()
const emits = defineEmits<SwitchRootEmits>()

const delegatedProps = reactiveOmit(props, "class")

const forwarded = useForwardPropsEmits(delegatedProps, emits)
const isToggled = ref(false)
</script>

<template>
  <SwitchRoot
    data-slot="switch"
    v-bind="forwarded"
    :data-toggled="isToggled ? '' : undefined"
    :class="
      cn('group/switch peer data-[state=checked]:bg-success-bold data-[state=unchecked]:bg-input focus-visible:border-ring focus-visible:ring-ring dark:data-[state=unchecked]:bg-input/80 inline-flex h-[1.15rem] w-8 shrink-0 items-center rounded-full border border-transparent shadow-xs transition-all outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-50',
         props.class)"
    @update:model-value="isToggled = true"
  >
    <SwitchThumb
      data-slot="switch-thumb"
      class="bg-background dark:data-[state=unchecked]:bg-foreground dark:data-[state=checked]:bg-white pointer-events-none block h-4 w-4 rounded-full ring-0 transition-[translate,width] duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)] group-active/switch:w-5 group-disabled/switch:w-4 data-[state=checked]:translate-x-3.5 data-[state=unchecked]:translate-x-0 group-active/switch:data-[state=checked]:translate-x-2.5 group-data-toggled/switch:data-[state=checked]:animate-switch-squash-on group-data-toggled/switch:data-[state=unchecked]:animate-switch-squash-off"
    >
      <slot name="thumb" />
    </SwitchThumb>
  </SwitchRoot>
</template>
