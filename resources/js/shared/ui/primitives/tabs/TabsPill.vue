<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { useMutationObserver, useResizeObserver } from "@vueuse/core"
import { computed, onMounted, ref, useTemplateRef } from "vue"
import { cn } from "@/shared/lib/utils"

interface PillBox {
  left: number
  top: number
  width: number
  height: number
}

const props = defineProps<{ class?: HTMLAttributes["class"] }>()

const pill = useTemplateRef<HTMLElement>("pill")
const list = computed<HTMLElement | null>(() => pill.value?.parentElement ?? null)
const box = ref<PillBox | null>(null)
const isGliding = ref(false)

function activeBox(): PillBox | null {
  const tab = list.value?.querySelector<HTMLElement>("[role=tab][aria-selected=true]")

  if (!tab || tab.offsetWidth === 0) {
    return null
  }

  return { left: tab.offsetLeft, top: tab.offsetTop, width: tab.offsetWidth, height: tab.offsetHeight }
}

function place(): void {
  box.value = activeBox()
}

function glide(): void {
  const next = activeBox()

  isGliding.value = box.value !== null && next !== null
  box.value = next
}

useMutationObserver(list, (records) => {
  if (records.some((record) => record.attributeName === "aria-selected")) {
    glide()

    return
  }

  place()
}, { attributeFilter: ["aria-selected", "hidden"], characterData: true, childList: true, subtree: true })

useResizeObserver(list, place)

onMounted(place)
</script>

<template>
  <div
    ref="pill"
    aria-hidden="true"
    data-slot="tabs-pill"
    :data-ready="box ? '' : undefined"
    :class="cn(
      'peer/pill pointer-events-none absolute top-0 left-0 -z-1 not-data-ready:invisible',
      isGliding && 'transition-[translate,width,height] duration-350 ease-[cubic-bezier(0.22,1,0.36,1)]',
      props.class,
    )"
    :style="box ? { width: `${box.width}px`, height: `${box.height}px`, translate: `${box.left}px ${box.top}px` } : undefined"
    @transitionend.self="isGliding = false"
  />
</template>
