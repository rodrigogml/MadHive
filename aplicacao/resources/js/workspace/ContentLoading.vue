<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue'

defineProps<{ label: string; overlay?: boolean }>()
</script>

<template>
  <div role="status" class="content-loading" :class="{ overlay }">
    <span class="loading-line">
      <LoaderCircle :size="22" aria-hidden="true" />
      <span>{{ label }}</span>
    </span>
  </div>
</template>

<style scoped>
.content-loading {
  flex: 1; min-width: 0; min-height: 0; align-self: stretch;
  display: grid; place-content: center; padding: var(--space-3);
}
.overlay {
  position: absolute; inset: 0; z-index: 1; border-radius: inherit; cursor: progress;
  background: color-mix(in srgb, var(--paper) 92%, transparent); backdrop-filter: blur(2px);
}
</style>
