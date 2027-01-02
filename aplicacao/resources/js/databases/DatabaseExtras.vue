<script setup lang="ts">
import { shallowRef, watch } from 'vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { readCatalog, type DbConnection } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import type { DbExtras } from './objectTypes'

const props = defineProps<{ target: DbConnection & { schema: string; object?: string } }>()
const { checkAccess } = useDatabaseWorkspace()
const details = shallowRef<DbExtras>()
const failure = shallowRef('')
const refresh = shallowRef(0)

watch([() => JSON.stringify(props.target), refresh], async (_, __, cleanup) => {
  const target = props.target
  const request = new AbortController()
  cleanup(() => request.abort())
  details.value = undefined
  failure.value = ''
  try {
    const result = await readCatalog<DbExtras>(target, 'extras',
      { schema: target.schema, object: target.object }, request.signal)
    if (!request.signal.aborted) details.value = result
  } catch (error) {
    if (!request.signal.aborted) {
      failure.value = (error as Error).message
      checkAccess(target, error)
    }
  }
}, { immediate: true })
</script>

<template>
  <div class="extras">
    <div v-if="failure" role="alert">
      {{ failure }} <button class="action" @click="refresh++">Tentar novamente</button>
    </div>
    <ContentLoading v-else-if="!details" label="Carregando catálogo…" />
    <template v-else>
      <p v-for="warning in details.warnings" :key="warning" role="status">{{ warning }}</p>
      <p v-if="!details.sections.length && !details.warnings.length">Sem informações adicionais visíveis.</p>
      <details v-for="part in details.sections" :key="part.title" :open="!!part.rows.length">
        <summary>{{ part.title }} ({{ part.rows.length }}) <span v-if="part.partial">· Leitura parcial</span></summary>
        <p v-if="!part.rows.length">Nenhum registro visível para esta conta.</p>
        <div v-else class="scroll">
          <table :aria-label="part.title">
            <thead><tr><th v-for="label in part.columns" :key="label" scope="col">{{ label }}</th></tr></thead>
            <tbody>
              <tr v-for="(row, i) in part.rows" :key="i">
                <td v-for="(value, j) in row" :key="j" :data-label="part.columns[j]">
                  <span v-if="value === null">—</span><code v-else>{{ value === '' ? "''" : value }}</code>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </template>
  </div>
</template>

<style scoped>
.extras {
  flex: 1; min-height: 0; overflow: auto; color: var(--text); background: var(--paper);
  font-size: var(--font-size-sm); overflow-wrap: anywhere; user-select: text; container-type: inline-size;
}
.scroll { overflow: auto; overscroll-behavior-x: contain }
p, summary, [role=alert], th, td { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line) }
summary { cursor: pointer; font-weight: 600; background: var(--surface) }
summary:hover { background: var(--hover) }
p, th, span { color: var(--sub) }
span { font-weight: 400 }
[role=alert] { color: var(--red) }
table { width: 100%; border-spacing: 0; text-align: left }
td { min-width: 6em; vertical-align: top }
th { font-weight: 550 }
code { font: var(--font-size-xs)/1.5 var(--mono); white-space: pre-wrap }
@container (max-width: 40rem) {
  table, tbody, tr { display: block }
  thead { display: none }
  td { display: grid; grid-template-columns: minmax(0, 32%) minmax(0, 1fr); gap: var(--space-2); border: 0; padding-block: var(--space-1) }
  td::before { content: attr(data-label); color: var(--sub) }
  tr { border-bottom: 1px solid var(--line) }
}
@media (pointer: coarse) { summary { min-height: 44px } }
</style>
