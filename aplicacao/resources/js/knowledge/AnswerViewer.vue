<script setup lang="ts">
import { computed } from 'vue'
import type { AnswerFormat } from './catalog'
import { answerLabel } from './enumerations'
import FormattedText from './FormattedText.vue'
import MatrixAnswer from './MatrixAnswer.vue'

type Row = Record<string, unknown>
const props = defineProps<{ value: unknown; format?: AnswerFormat; quote?: boolean }>()

function isRow(value: unknown): value is Row {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}

// Mantém inclusive campos inesperados em exemplos de respostas insuficientes.
function fields(rows: Row[], format: AnswerFormat) {
  const properties = format.properties ?? {}
  const keys = new Set([...Object.keys(properties), ...rows.flatMap(row => Object.keys(row))])
  return Array.from(keys, key => {
    const schema = Object.hasOwn(properties, key) ? properties[key] : undefined
    return { key, title: schema?.title ?? key, schema }
  })
}

function matches(value: unknown, format: AnswerFormat): boolean {
  if (format.oneOf) return format.oneOf.some(option => matches(value, option))
  if (format.type === 'array') return Array.isArray(value)
  if (format.type === 'object') return isRow(value)
  if (format.type === 'integer') return Number.isInteger(value)
  return typeof value === format.type || answerLabel(value, format) !== undefined
}

// Quando o tipo não distingue as alternativas, preserva a resposta literal.
function resolve(value: unknown, format?: AnswerFormat): AnswerFormat | undefined {
  if (!format?.oneOf) return format
  const options = format.oneOf.filter(option => matches(value, option))
  return options.length === 1 ? resolve(value, options[0]) : undefined
}

const view = computed(() => {
  const value = props.value
  const format = resolve(value, props.format)
  if (isRow(value) && value.type === 'matrix' && (!props.format || format?.type === 'matrix')) {
    return { kind: 'matrix', cell: format?.cell } as const
  }
  if (format?.type === 'array' && Array.isArray(value) && value.length) {
    if (format.items?.type === 'object' && value.every(isRow)) {
      return { kind: 'table', rows: value, fields: fields(value, format.items) } as const
    }
    return { kind: 'list', items: value, schema: format.items } as const
  }
  if (format?.type === 'object' && isRow(value) && Object.keys(value).length) {
    return { kind: 'object', row: value, fields: fields([value], format) } as const
  }
  const text = answerLabel(value, format) ?? value
  if (typeof text === 'string' && text.trim()) {
    const narrative = format?.type === 'string' && !format.enum && !format.openEnum && !format.pattern && !format.format
    return { kind: 'text', text, narrative } as const
  }
  if (format?.type === 'boolean' && typeof value === 'boolean') {
    return { kind: 'scalar', text: value ? 'Sim' : 'Não' } as const
  }
  if ((format?.type === 'integer' || format?.type === 'number') && typeof value === 'number') {
    return { kind: 'scalar', text: String(value) } as const
  }
  return { kind: 'raw' } as const
})
</script>

<template>
  <MatrixAnswer v-if="view.kind === 'matrix'" :value="value" :cell-format="view.cell">
    <template #structured="{ cell, format: cellFormat }">
      <AnswerViewer :value="cell" :format="cellFormat" />
    </template>
  </MatrixAnswer>
  <div v-else-if="view.kind === 'table'" class="scroll" tabindex="0" role="region" :aria-label="format?.title ?? 'Tabela de respostas'">
    <table>
      <thead>
        <tr>
          <th v-for="field in view.fields" :key="field.key" scope="col" :aria-label="field.title">
            <span>{{ field.title }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(row, index) in view.rows" :key="index">
          <td v-for="field in view.fields" :key="field.key">
            <AnswerViewer v-if="Object.hasOwn(row, field.key)" :value="row[field.key]" :format="field.schema" />
            <span v-else class="missing" title="Campo ausente">—</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
  <dl v-else-if="view.kind === 'object'">
    <div v-for="field in view.fields" :key="field.key">
      <dt>
        <span>{{ field.title }}</span>
        <small v-if="field.schema?.description"><FormattedText :text="field.schema.description" /></small>
      </dt>
      <dd>
        <AnswerViewer v-if="Object.hasOwn(view.row, field.key)" :value="view.row[field.key]" :format="field.schema" />
        <span v-else class="missing" title="Campo ausente">—</span>
      </dd>
    </div>
  </dl>
  <ul v-else-if="view.kind === 'list'">
    <li v-for="(item, index) in view.items" :key="index">
      <AnswerViewer :value="item" :format="view.schema" />
    </li>
  </ul>
  <component :is="quote ? 'blockquote' : 'span'" v-else-if="view.kind === 'text'" class="text">
    <template v-if="quote">“</template>
    <FormattedText v-if="view.narrative" :text="view.text" />
    <template v-else>{{ view.text }}</template>
    <template v-if="quote">”</template>
  </component>
  <span v-else-if="view.kind === 'scalar'">{{ view.text }}</span>
  <pre v-else>{{ JSON.stringify(value, null, 2) }}</pre>
</template>

<style scoped>
.scroll { max-width: 100%; overflow-x: auto; border: 1px solid var(--line); border-radius: var(--radius-md); margin-block-end: var(--space-2) }
table { width: 100%; border-spacing: 0; font-size: var(--font-size-sm) }
th, td { vertical-align: top; text-align: start; min-width: 7em; padding: var(--space-2) var(--space-3); overflow-wrap: anywhere }
th, dt { font-weight: 600 }
th { background: var(--surface); overflow-wrap: break-word }
td { border-top: 1px solid var(--line) }
small { display: block; margin-block-start: var(--space-1); color: var(--sub); font-size: var(--font-size-xs); font-weight: 450 }
.missing { color: var(--sub) }
dl, dd, ul, blockquote, pre { margin: 0 }
dl { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) }
dd { margin-block-start: var(--space-1) }
ul { list-style: disc; padding-inline-start: 1.25em }
li + li { margin-block-start: var(--space-1) }
.text, pre { white-space: pre-wrap; color: var(--text); overflow-wrap: anywhere }
blockquote { font-weight: 540 }
pre { font: var(--font-size-xs)/1.6 var(--mono) }
@container (max-width: 28rem) {
  th, td { padding-inline: var(--space-2) }
}
</style>
