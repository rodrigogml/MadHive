<script setup lang="ts">
import labels from '../briefing/pt-BR'
import type { Decision } from '../briefing/types'

defineProps<{ decision: Decision; label: string }>()

function format(value: boolean | string | string[]) {
  if (typeof value === 'boolean') return value ? labels.yes : labels.no
  return Array.isArray(value) ? value.join(', ') : value
}
</script>

<template>
  <div class="decision">
    <span class="label">{{ label }}</span>
    <div>
      <p v-if="decision.status === 'confirmed'">{{ format(decision.value) }}</p>
      <template v-else-if="decision.status === 'pending'">
        <strong class="highlight">{{ labels.pending }}</strong>
        <p>{{ decision.question }}</p>
        <p v-if="decision.hypothesis" class="detail">{{ labels.hypothesis }} · {{ decision.hypothesis }}</p>
      </template>
      <template v-else>
        <strong>{{ labels.not_applicable }}</strong>
        <p>{{ decision.reason }}</p>
      </template>
      <details v-if="'source' in decision && decision.source" class="detail">
        <summary>Fonte</summary>
        <p>{{ decision.source }}</p>
      </details>
    </div>
  </div>
</template>

<style scoped>
.decision {
  display:grid; grid-template-columns:calc(5 * var(--font-size-xs)) minmax(0,1fr);
  gap:var(--space-2); margin-top:var(--space-1-5);
}
.label,.detail {color:var(--muted); font-size:var(--font-size-xs)}
.label {line-height:1.75}
summary {cursor:pointer; width:fit-content}
summary:hover {color:var(--text)}
</style>
