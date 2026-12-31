<script setup lang="ts">
import { ChevronDown } from '@lucide/vue'

defineProps<{ encoding: string; detected?: string; pending: boolean }>()
defineEmits<{ select: [encoding: string] }>()
const choices = ['UTF-8', 'Windows-1252', 'ISO-8859-1', 'UTF-16LE', 'UTF-16BE']
</script>

<template>
  <label class="encoding" title="Codificação do texto">
    <span>{{ (detected || encoding || 'Automática').toUpperCase() }}</span>
    <ChevronDown :size="14" aria-hidden="true" />
    <select aria-label="Codificação do texto" :value="encoding" :disabled="pending"
      @change="$emit('select', ($event.target as HTMLSelectElement).value)">
      <option value="">Automática</option>
      <option v-for="choice in choices" :key="choice" :value="choice.toLowerCase()">{{ choice }}</option>
    </select>
  </label>
</template>

<style scoped>
.encoding {
  position: relative; display: inline-flex; align-items: center; gap: var(--space-1); min-height: var(--control-md);
  padding-inline: var(--space-2); font-size: var(--font-size-xs); font-weight: 550;
  border-radius: var(--radius-sm); color: var(--sub);
}
.encoding:hover { background: var(--hover) }
.encoding:focus-within { outline: 2px solid var(--accent) }
.encoding select { position: absolute; inset: 0; opacity: 0; height: 100%; cursor: pointer }
@media (pointer: coarse) {
  .encoding { min-height: 44px }
}
</style>
