<script setup lang="ts">
import { computed } from 'vue'
import type { DbStructure } from './objectTypes'

const props = defineProps<{ structure: DbStructure }>()
const primary = computed(() => new Set(props.structure.indexes.find(index => index.primary)?.columns))
const foreign = computed(() => new Set(props.structure.foreignKeys.flatMap(key => key.columns)))
const hasAttributes = computed(() => props.structure.columns.some(column => column.extra))
const hasComments = computed(() => props.structure.columns.some(column => column.comment))
</script>

<template>
  <div class="schema">
    <header>
      <strong>{{ structure.columns.length === 1 ? '1 coluna' : structure.columns.length + ' colunas' }}</strong>
      <span v-if="structure.type === 'view'">Visão</span>
      <span v-if="structure.engine">{{ structure.engine }}</span>
      <span v-if="structure.comment">{{ structure.comment }}</span>
    </header>
    <table v-if="structure.columns.length" aria-label="Colunas">
      <thead>
        <tr>
          <th scope="col">Campo</th><th scope="col">Tipo</th><th scope="col">Aceita nulo</th><th scope="col">Padrão</th>
          <th v-if="hasAttributes" scope="col">Atributos</th><th v-if="hasComments" scope="col">Comentário</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="field in structure.columns" :key="field.name">
          <th scope="row">
            <code>{{ field.name }}</code>
            <small v-if="primary.has(field.name)" aria-label="Chave primária">PK</small>
            <small v-if="foreign.has(field.name)" class="foreign" aria-label="Chave estrangeira">FK</small>
          </th>
          <td data-label="Tipo"><code>{{ field.type }}</code></td>
          <td data-label="Aceita nulo">{{ field.nullable ? 'Sim' : 'Não' }}</td>
          <td data-label="Padrão">
            <span v-if="field.default === null" class="muted">—</span>
            <code v-else>{{ field.default === '' ? "''" : field.default }}</code>
          </td>
          <td v-if="hasAttributes" data-label="Atributos">{{ field.extra || '—' }}</td>
          <td v-if="hasComments" data-label="Comentário">{{ field.comment || '—' }}</td>
        </tr>
      </tbody>
    </table>
    <p v-else role="status">Nenhuma coluna visível para esta conta.</p>
    <template v-if="structure.type === 'table'">
      <details open>
        <summary>Índices ({{ structure.indexes.length }})</summary>
        <p v-for="index in structure.indexes" :key="index.name">
          <strong>{{ index.name }}</strong>
          <span>{{ index.primary ? 'Chave primária' : index.unique ? 'Único' : 'Índice' }} · {{ index.type }}</span>
          <code>{{ index.columns.join(', ') }}</code>
        </p>
        <p v-if="!structure.indexes.length">Nenhum índice visível.</p>
      </details>
      <details open>
        <summary>Chaves estrangeiras ({{ structure.foreignKeys.length }})</summary>
        <p v-for="key in structure.foreignKeys" :key="key.name">
          <strong>{{ key.name }}</strong>
          <code>({{ key.columns.join(', ') }}) → {{ key.schema }}.{{ key.table }} ({{ key.references.join(', ') }})</code>
          <span>ON UPDATE {{ key.onUpdate }} · ON DELETE {{ key.onDelete }}</span>
        </p>
        <p v-if="!structure.foreignKeys.length">Nenhuma chave estrangeira visível.</p>
      </details>
    </template>
    <details>
      <summary>Definição SQL</summary>
      <pre v-if="structure.ddl">{{ structure.ddl }}</pre>
      <p v-else>Definição indisponível para esta conta.</p>
    </details>
  </div>
</template>

<style scoped>
.schema {
  flex: 1; min-height: 0; overflow: auto; overscroll-behavior: contain; user-select: text;
  overflow-wrap: anywhere; container-type: inline-size;
}
header, p { display: flex; gap: var(--space-2) var(--space-4); flex-wrap: wrap; align-items: baseline }
header, p, summary, pre { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line) }
span { color: var(--sub) }
table { width: 100%; border-spacing: 0; text-align: left }
th, td { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line); vertical-align: top }
th { font-weight: 550 }
thead th { position: sticky; top: 0; background: var(--surface); color: var(--sub) }
thead th:nth-child(3) { white-space: nowrap }
code, pre { font: var(--font-size-xs)/1.6 var(--mono); white-space: pre-wrap; margin: 0 }
small { color: var(--accent); margin-left: var(--space-1-5); font-weight: 650; font-size: var(--font-size-xs) }
.foreign { color: var(--blue) }
summary { cursor: pointer; background: var(--surface); font-weight: 550 }
summary:hover { background: var(--hover) }
@container (max-width: 36rem) {
  table, tbody, tr, th[scope=row] { display: block }
  thead { display: none }
  th[scope=row] { background: var(--surface) }
  td { display: grid; grid-template-columns: 7em minmax(0, 1fr); border: 0; padding-block: var(--space-1) }
  td::before { content: attr(data-label); color: var(--sub) }
  tr { border-bottom: 1px solid var(--line) }
}
@media (pointer: coarse) { summary { min-height: 44px } }
</style>
