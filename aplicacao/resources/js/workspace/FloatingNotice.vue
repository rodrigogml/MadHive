<script setup lang="ts">
import { watch } from 'vue'
import { CircleAlert, CircleCheck, TriangleAlert, X } from '@lucide/vue'

const props = defineProps<{ message: string; error?: boolean; warning?: boolean }>()
const emit = defineEmits<{ dismiss: [] }>()

watch(() => [props.message, props.error, props.warning], (_, __, onCleanup) => {
  if (props.error || !props.message) return
  const timer = window.setTimeout(() => emit('dismiss'), 4500)
  onCleanup(() => window.clearTimeout(timer))
}, { immediate: true })
</script>

<template>
  <div v-if="message" class="floating-notice" :class="{ failure: error, warning: warning && !error }"
    :role="error ? 'alert' : 'status'">
    <component :is="error ? CircleAlert : warning ? TriangleAlert : CircleCheck" class="mark" :size="18" aria-hidden="true" />
    <span>{{ message }}</span>
    <slot />
    <button type="button" class="icon" aria-label="Fechar aviso" @click="emit('dismiss')"><X :size="16" /></button>
  </div>
</template>

<style scoped>
.floating-notice {
  max-width: min(30rem, 100% - 2 * var(--space-3)); max-height: calc(100% - 2 * var(--space-3)); overflow: auto;
  display: flex; gap: var(--space-2); align-items: center;
  padding: var(--space-2) var(--space-2) var(--space-2) var(--space-3);
  background: var(--raised); border: 1px solid var(--edge); border-radius: var(--radius-md);
  box-shadow: var(--shadow-float); color: var(--text); font-size: var(--font-size-sm);
}
.floating-notice:not(.failure) {
  position: fixed; z-index: 5; top: max(var(--space-3), env(safe-area-inset-top, 0px));
  inset-inline: 0; margin-inline: auto; width: max-content;
}
.failure { position: absolute; z-index: 2; inset-inline-end: var(--space-3); bottom: var(--space-3) }
span { overflow-wrap: anywhere; min-width: 0 }
.mark { color: var(--green) }
.warning .mark { color: var(--accent) }
.failure .mark { color: var(--red) }
.icon { margin-inline-start: auto }
@media (pointer: coarse) {
  .icon { width: 40px; height: 40px }
}
</style>
