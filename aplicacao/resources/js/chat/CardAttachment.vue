<script setup lang="ts">
import { iconFor } from '../iconography/symbols'
import type { CardReference } from './store'

defineProps<{ reference: CardReference; removable?: boolean }>()
defineEmits<{ remove: [] }>()
const CardIcon = iconFor('definition-cards')
const RemoveIcon = iconFor('remove-reference')
</script>

<template>
  <div class="card-attachment" role="group" aria-label="Cartão anexado">
    <CardIcon :size="17" aria-hidden="true" />
    <span :title="reference.title + ' · ' + reference.id">{{ reference.title }}</span>
    <button v-if="removable" type="button" class="icon" title="Remover referência" aria-label="Remover referência"
      @click="$emit('remove')"><RemoveIcon :size="16" aria-hidden="true" /></button>
  </div>
</template>

<style scoped>
.card-attachment {
  display: flex; align-items: center; min-width: 0; gap: var(--space-1-5);
  padding: var(--space-1) var(--space-1-5); border-radius: var(--radius-md);
  background: var(--wash); color: var(--accent); font-size: var(--font-size-sm); font-weight: 550;
}
span { flex: 1; min-width: 0; overflow-wrap: anywhere; line-height: 1.35 }
button { color: inherit }
@media (pointer: coarse) {
  button { min-width: 40px; min-height: 40px }
}
</style>
