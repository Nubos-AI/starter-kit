<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { useTemplateRef } from "vue"
import { useSkeletonHandoff } from "@/shared/composables/useSkeletonHandoff"
import { cn } from "@/shared/lib/utils"

interface SkeletonProps {
  class?: HTMLAttributes["class"]
}

const props = defineProps<SkeletonProps>()

useSkeletonHandoff(useTemplateRef<HTMLElement>("skeleton"))
</script>

<template>
  <div
    ref="skeleton"
    data-slot="skeleton"
    :class="cn('animate-pulse rounded-md bg-primary/10', props.class)"
  />
</template>
