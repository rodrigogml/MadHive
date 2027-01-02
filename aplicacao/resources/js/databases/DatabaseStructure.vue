<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from 'vue'
import type { DbObject } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import type { DbStructure } from './objectTypes'

const DatabaseExtras = defineAsyncComponent(() => import('./DatabaseExtras.vue'))
const props = defineProps<{ structure: DbStructure; target: DbObject }>()
const { open } = useDatabaseWorkspace()
const expanded = ref(false)
const primary = computed(() => new Set(props.structure.indexes.find(index => index.primary)?.columns))
const foreign = computed(() => new Set(props.structure.foreignKeys.flatMap(key => key.columns)))
const hasAttributes = computed(() => props.structure.columns.some(column => column.extra))
const hasComments = computed(() => props.structure.columns.some(column => column.comment))
const hasCollation = computed(() => props.structure.columns.some(column => column.collation))
const hasGenerated = computed(() => props.structure.columns.some(column => column.generation))
const groups = computed(() => [
  { title: 'Chaves estrangeiras', direction: '→', keys: props.structure.foreignKeys },
  { title: 'Referenciada por', direction: '←', keys: props.structure.referencedBy ?? [] },
])

function fields(index: DbStructure['indexes'][number]) {
  if (!index.parts?.length) return index.columns.join(', ')
  return index.parts.map(part => {
    const source = part.name ?? part.expression ?? 'Indisponível'
    return source + (part.prefix ? '(' + part.prefix + ')' : '') + (part.dir ? ' ' + part.dir.toUpperCase() : '')
  }).join(', ')
}
</script>

<template>
  <div class="schema">
    <header>
      <strong>{{ structure.columns.length === 1 ? '1 coluna' : structure.columns.length + ' colunas' }}</strong>
      <span v-if="structure.type === 'view'">Visão</span>
      <span v-if="structure.engine">{{ structure.engine }}</span>
      <span v-if="structure.comment">{{ structure.comment }}</span>
    </header>
    <p v-for="warning in structure.warnings" :key="warning" role="status">{{ warning }}</p>
    <table v-if="structure.columns.length" aria-label="Colunas">
      <thead>
        <tr>
          <th scope="col">Campo</th><th scope="col">Tipo</th><th scope="col">Aceita nulo</th><th scope="col">Padrão</th>
          <th v-if="hasAttributes" scope="col">Atributos</th><th v-if="hasComments" scope="col">Comentário</th>
          <th v-if="hasGenerated" scope="col">Expressão gerada</th><th v-if="hasCollation" scope="col">Collation</th>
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
          <td v-if="hasGenerated" data-label="Expressão gerada"><code>{{ field.generation || '—' }}</code></td>
          <td v-if="hasCollation" data-label="Collation">{{ field.collation || '—' }}</td>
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
          <span v-if="index.visible === false">Invisível</span>
          <span v-if="index.visible === null">Visibilidade indisponível</span>
          <code>{{ fields(index) }}</code>
        </p>
        <p v-if="!structure.indexes.length">Nenhum índice visível.</p>
      </details>
      <details v-for="group in groups" :key="group.title" open>
        <summary>{{ group.title }} ({{ group.keys.length }})</summary>
        <p v-for="key in group.keys" :key="JSON.stringify([key.schema, key.table, key.name])">
          <strong>{{ key.name }}</strong>
          <code>({{ key.columns.join(', ') }}) {{ group.direction }}
            <button type="button" :aria-label="'Abrir estrutura de ' + key.schema + '.' + key.table + ' por ' + key.name"
              @click="open({ ...target, schema: key.schema, object: key.table, type: 'table' })">{{ key.schema }}.{{ key.table }}</button>
            ({{ key.references.join(', ') }})</code>
          <span>ON UPDATE {{ key.onUpdate }} · ON DELETE {{ key.onDelete }}</span>
        </p>
        <p v-if="!group.keys.length">Nenhuma chave visível neste sentido.</p>
      </details>
    </template>
    <details>
      <summary>Definição SQL</summary>
      <pre v-if="structure.ddl">{{ structure.ddl }}</pre>
      <p v-else>Definição indisponível para esta conta.</p>
    </details>
    <details @toggle="expanded = ($event.target as HTMLDetailsElement).open">
      <summary>{{ structure.type === 'view' ? 'Propriedades e dependências da view' : 'Propriedades, restrições, gatilhos e partições' }}</summary>
      <DatabaseExtras v-if="expanded" :target="target" />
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
button { font: inherit; color: var(--accent); text-decoration: underline; text-underline-offset: 2px; text-align: left }
button:hover { background: var(--hover) }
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
@media (pointer: coarse) { summary, button { min-height: 44px } }
</style>
