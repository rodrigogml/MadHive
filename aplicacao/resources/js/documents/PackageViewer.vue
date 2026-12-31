<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { fileSize } from '../workspace/projectFileSelection'
import type { PackageContent } from './packagePreview'

const props = defineProps<{ unavailable: boolean; content: PackageContent; active: boolean }>()
const emit = defineEmits<{ request: [page: { sheet?: number; offset?: number }] }>()
const scroll = ref<HTMLElement>()
const filter = ref('')
const term = computed(() => filter.value.trim().toLocaleLowerCase('pt-BR'))
const matches = (text: string) => text.toLocaleLowerCase('pt-BR').includes(term.value)
const entries = computed(() => props.content.kind === 'archive'
  ? props.content.entries.filter(entry => matches(entry.name)) : [])
const rows = computed(() => props.content.kind === 'spreadsheet'
  ? props.content.rows.filter(row => !term.value || row.cells.some(matches)) : [])
const end = computed(() => Math.min(props.content.total, props.content.offset + props.content.limit))

function page(direction: number) {
  const { content } = props
  const offset = Math.max(0, content.offset + direction * content.limit)
  emit('request', content.kind === 'spreadsheet' ? { sheet: content.sheet, offset } : { offset })
}

function changeSheet(event: Event) {
  if (props.content.kind !== 'spreadsheet') return
  const select = event.target as HTMLSelectElement
  const sheet = Number(select.value)
  // Mantém o nome da aba atual caso a próxima leitura falhe.
  select.value = String(props.content.sheet)
  emit('request', { sheet, offset: 0 })
}

watch(() => props.content, () => {
  filter.value = ''
  scroll.value?.scrollTo(0, 0)
})
</script>

<template>
  <section class="package-viewer" :aria-label="content.kind === 'archive' ? 'Conteúdo do pacote' : 'Valores da planilha'">
    <div class="controls">
      <label v-if="content.kind === 'spreadsheet'">Aba
        <select :disabled="unavailable" :value="content.sheet" aria-label="Aba da planilha" @change="changeSheet">
          <option v-for="(name, index) in content.sheets" :key="index" :value="index">{{ name }}</option>
        </select>
      </label>
      <input v-model="filter" type="search" aria-label="Filtrar nesta página" placeholder="Filtrar nesta página">
      <div class="pages">
        <button v-if="content.total > content.limit" type="button" :disabled="unavailable || !content.offset" @click="page(-1)">Anterior</button>
        <span aria-live="polite">{{ content.total ? (content.offset + 1) + '–' + end : '0' }} de {{ content.total }}</span>
        <button v-if="content.total > content.limit" type="button" :disabled="unavailable || end >= content.total" @click="page(1)">Próxima</button>
      </div>
    </div>
    <div ref="scroll" class="sheet" :tabindex="active ? 0 : -1">
      <p v-if="!content.total" role="status">{{ content.kind === 'archive' ? 'O pacote está vazio.' : 'A aba está vazia.' }}</p>
      <p v-else-if="!entries.length && !rows.length" role="status">Nenhum resultado nesta página.</p>
      <table v-else-if="content.kind === 'archive'" aria-label="Itens do pacote" class="archive">
        <thead><tr><th scope="col">Caminho</th><th scope="col">Tamanho</th><th scope="col">Compactado</th></tr></thead>
        <tbody>
          <tr v-for="(entry, index) in entries" :key="index">
            <th scope="row">
              <bdi>{{ entry.name }}</bdi>
              <small v-if="entry.directory">Pasta</small>
              <small v-if="entry.encrypted">Protegido</small>
            </th>
            <td>{{ entry.directory ? '—' : fileSize(entry.size) }}</td>
            <td>{{ entry.directory ? '—' : fileSize(entry.packed) }}</td>
          </tr>
        </tbody>
      </table>
      <table v-else class="values" :aria-label="'Aba ' + content.sheets[content.sheet]">
        <thead><tr><th scope="col">Linha</th><th v-for="name in content.columns" :key="name" scope="col">{{ name }}</th></tr></thead>
        <tbody>
          <tr v-for="(row, index) in rows" :key="index">
            <th scope="row">{{ row.number }}</th>
            <td v-for="(cell, column) in row.cells" :key="column">{{ cell }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="content.kind === 'spreadsheet'" class="notice">Valores salvos no arquivo. As fórmulas não são recalculadas.</p>
  </section>
</template>

<style scoped>
.package-viewer { display: flex; flex-direction: column; flex: 1; min-height: 0; min-width: 0; font-size: var(--font-size-sm) }
.controls, .pages, label { display: flex; align-items: center; gap: var(--space-2) }
.controls { flex-wrap: wrap; padding: var(--space-2) var(--space-3); background: var(--surface); border-bottom: 1px solid var(--line) }
label, input, select { min-width: 0; max-width: 100% }
select { width: 13rem }
input { flex: 1 1 10rem; max-width: 21rem }
input, select { border: 1px solid var(--line); background: var(--paper); color: var(--text); padding-inline: var(--space-2); border-radius: var(--radius-md) }
input, select, button { min-height: var(--control-md) }
button { padding-inline: var(--space-2); color: var(--accent); font-weight: 550 }
button:hover:enabled { background: var(--hover) }
button:disabled { color: var(--muted) }
.pages { margin-left: auto; font-variant-numeric: tabular-nums }
.sheet { flex: 1; overflow: auto; overscroll-behavior: contain; background: var(--paper) }
table { border-collapse: separate; border-spacing: 0; min-width: 100% }
td, th { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line); text-align: start; vertical-align: top }
thead th, .values tbody th { position: sticky; background: var(--surface); color: var(--sub); font-weight: 550 }
thead th { top: 0; z-index: 1 }
.values th:first-child { left: 0; width: 1%; text-align: end; font-variant-numeric: tabular-nums }
.values thead th:first-child { z-index: 2 }
.values td, .values th { border-right: 1px solid var(--line) }
.values td, .archive tbody th { white-space: pre-wrap; overflow-wrap: anywhere; font-weight: normal }
.values td { min-width: 6rem; max-width: 30rem }
.archive td, .archive thead th:not(:first-child) { text-align: end; white-space: nowrap; width: 1%; font-variant-numeric: tabular-nums }
.archive tbody th { min-width: 10rem }
small { margin-inline-start: var(--space-2); color: var(--muted) }
tr:hover { background: var(--wash) }
p { color: var(--muted); padding: var(--space-2) var(--space-3); margin: 0 }
.notice { border-top: 1px solid var(--line) }
@media (pointer: coarse) { input, select, button { min-height: 40px } }
</style>
