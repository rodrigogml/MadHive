<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { Catalog } from './binaryPreview'

const props = defineProps<{ unavailable: boolean; content: Catalog }>()
defineEmits<{ request: [page: { offset: number }] }>()
const types = { index: 'Índice', trigger: 'Gatilho', table: 'Tabela', view: 'Visão' }
const filter = ref('')
const scroll = ref<HTMLElement>()
const entries = computed(() => {
  const term = filter.value.trim().toLocaleLowerCase('pt-BR')
  return props.content.entries.filter(item => [item.name, item.owner, types[item.type]]
    .some(value => value.toLocaleLowerCase('pt-BR').includes(term)))
})
const end = computed(() => props.content.offset + props.content.entries.length)
watch(() => props.content, () => {
  filter.value = ''
  scroll.value?.scrollTo(0, 0)
})
</script>

<template>
  <section class="catalog" aria-label="Catálogo SQLite">
    <div class="controls">
      <input v-model="filter" type="search" aria-label="Filtrar nesta página" placeholder="Filtrar nesta página">
      <span role="status">{{ content.total ? content.offset + 1 : 0 }}–{{ end }} de {{ content.total }}</span>
      <button type="button" :disabled="unavailable || !content.offset"
        @click="$emit('request', { offset: Math.max(0, content.offset - content.limit) })">Anterior</button>
      <button type="button" :disabled="unavailable || end >= content.total" @click="$emit('request', { offset: end })">Próxima</button>
    </div>
    <div ref="scroll" class="objects">
      <p v-if="!entries.length" role="status">{{ content.total ? 'Nenhum resultado nesta página.' : 'O catálogo está vazio.' }}</p>
      <details v-for="item in entries" :key="item.type + ':' + item.name">
        <summary>
          <span>{{ types[item.type] }}</span> <strong>{{ item.name }}</strong>
          <small v-if="item.owner !== item.name">em {{ item.owner }}</small>
        </summary>
        <pre v-if="item.definition">{{ item.definition }}</pre>
        <p v-else>Objeto interno sem definição SQL.</p>
        <p v-if="item.truncated">Definição limitada aos primeiros 4.096 caracteres.</p>
      </details>
    </div>
    <footer>Somente o esquema do banco. Os dados das tabelas ficam fora da prévia.</footer>
  </section>
</template>

<style scoped>
.catalog { display: flex; flex-direction: column; flex: 1; min-height: 0; font-size: var(--font-size-sm); overflow-wrap: anywhere }
.controls { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; background: var(--surface); padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line); color: var(--sub) }
input, button { padding-inline: var(--space-2); min-height: var(--control-md) }
input { margin-right: auto; min-width: 0; max-width: 100%; background: var(--paper); border: 1px solid var(--line); border-radius: var(--radius-md); color: var(--text) }
button { color: var(--accent); font-weight: 550 }
button:disabled, p, small, footer { color: var(--muted) }
button:hover:enabled, summary:hover { background: var(--hover) }
.objects { flex: 1; overflow: auto; overscroll-behavior: contain; background: var(--paper) }
details { border-bottom: 1px solid var(--line) }
summary, pre, p, footer { padding: var(--space-3); margin: 0 }
summary { cursor: pointer }
summary span { display: inline-block; min-width: 5em; color: var(--accent) }
small { margin-left: var(--space-2) }
pre { user-select: text; white-space: pre-wrap; background: var(--surface); line-height: 1.6 }
footer { border-top: 1px solid var(--line) }
@media (pointer: coarse) { button, input { min-height: 40px } }
</style>
