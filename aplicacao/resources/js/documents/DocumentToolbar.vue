<script setup lang="ts">
import { iconFor } from '../iconography/symbols'
import { documentFormats, type DocumentFormat } from './documentFormats'

defineProps<{ format: DocumentFormat; pending: boolean }>()
defineEmits<{ refresh: []; download: [] }>()
const raw = defineModel<boolean>('raw', { required: true })
const wrap = defineModel<boolean>('wrap', { required: true })
const numbers = defineModel<boolean>('numbers', { required: true })
const Refresh = iconFor('refresh')
const Download = iconFor('download')
const Numbers = iconFor('line-numbers')
const Wrap = iconFor('wrap-lines')
</script>

<template>
  <div class="document-tools" role="group" aria-label="Leitura do documento">
    <div v-if="format === 'markdown'" class="modes" role="group" aria-label="Modo de leitura">
      <button type="button" :aria-pressed="!raw" @click="raw = false">Visualização</button>
      <button type="button" :aria-pressed="raw" @click="raw = true">Raw</button>
    </div>
    <strong v-else>{{ documentFormats[format].label }}</strong>
    <div class="commands">
      <template v-if="format === 'text' || raw">
        <button type="button" title="Números de linha" aria-label="Números de linha" :aria-pressed="numbers" @click="numbers = !numbers">
          <Numbers :size="17" aria-hidden="true" />
        </button>
        <button type="button" title="Quebrar linhas" aria-label="Quebrar linhas" :aria-pressed="wrap" @click="wrap = !wrap">
          <Wrap :size="17" aria-hidden="true" />
        </button>
      </template>
      <button type="button" title="Atualizar" aria-label="Atualizar" :disabled="pending" @click="$emit('refresh')">
        <Refresh :size="17" aria-hidden="true" /><span>Atualizar</span>
      </button>
      <button type="button" title="Baixar" aria-label="Baixar" @click="$emit('download')">
        <Download :size="17" aria-hidden="true" /><span>Baixar</span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.document-tools, .modes, .commands, button { display: flex; align-items: center }
.document-tools {
  flex-wrap: wrap; gap: var(--space-1); padding: var(--space-1-5) var(--space-3);
  color: var(--sub); background: var(--surface); border-bottom: 1px solid var(--line);
}
strong { padding-inline: var(--space-1); color: var(--muted) }
.modes { padding: var(--space-half); border: 1px solid var(--line); background: var(--bg); border-radius: var(--radius-md) }
button {
  min-height: var(--control-md); min-width: var(--control-md); padding: 0 var(--space-2);
  justify-content: center; gap: var(--space-1-5); font-weight: 550;
}
.modes button { min-height: var(--control-sm); padding-inline: var(--space-3) }
.commands { margin-left: auto; gap: var(--space-1) }
button:hover { background: var(--hover); color: var(--text) }
button[aria-pressed="true"] { color: var(--accent); background: var(--wash) }
.modes button[aria-pressed="true"] { background: var(--primary); color: var(--on-primary) }
@media (pointer: coarse) {
  button { min-width: max(40px, var(--control-md)); min-height: 40px }
  .modes button { min-height: 36px }
}
@container (max-width: 36rem) {
  .commands span { display: none }
  .document-tools { padding-inline: var(--space-2) }
  .modes button { padding-inline: var(--space-2) }
  .commands { gap: 0 }
}
</style>
