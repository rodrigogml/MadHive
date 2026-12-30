<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import type { AnswerFormat } from './catalog'
import { answerLabel, enumLabel } from './enumerations'

type Dimension = {
  id: string
  title: string
  values: (string | number | boolean | { other: string })[]
  labels?: Record<string, string>
}
type Matrix = { type: 'matrix'; dimensions: Dimension[]; cells: unknown[] }

const props = defineProps<{ value: unknown; cellFormat?: AnswerFormat }>()

// Exemplos insuficientes também podem trazer uma resposta parcial. Preserve o JSON nesses casos.
function canRender(value: unknown): value is Matrix {
  if (!value || typeof value !== 'object' || 'default' in value) return false
  const { type, dimensions, cells } = value as Matrix
  if (type !== 'matrix' || !Array.isArray(dimensions) || dimensions.length < 2) return false
  const ids = new Set<string>()
  for (const axis of dimensions) {
    if (typeof axis?.id !== 'string' || !axis.id.trim() || ids.has(axis.id)
      || typeof axis.title !== 'string' || !axis.title.trim()
      || !Array.isArray(axis.values) || !axis.values.length
      || new Set(axis.values.map(item => JSON.stringify(item))).size !== axis.values.length) return false
    if (axis.labels !== undefined) {
      if (!axis.labels || typeof axis.labels !== 'object' || Array.isArray(axis.labels)
        || axis.values.some(item => !enumLabel(item, axis.labels))) return false
    } else if (axis.values.some(item => !['string', 'number', 'boolean'].includes(typeof item))) return false
    ids.add(axis.id)
  }
  function dense(items: unknown, depth: number): boolean {
    return Array.isArray(items) && items.length === dimensions[depth].values.length
      && (depth + 1 === dimensions.length || items.every(child => dense(child, depth + 1)))
  }
  return dense(cells, 0)
}

const matrix = computed(() => canRender(props.value) ? props.value : null)
const axes = ref<number[]>([])
const fixed = ref<number[]>([])
watch(matrix, value => {
  const count = value?.dimensions.length ?? 0
  axes.value = [count - 2, count - 1]
  fixed.value = Array(count).fill(0)
}, { immediate: true })

function chooseAxis(position: number, event: Event) {
  const index = (event.target as HTMLSelectElement).selectedIndex
  if (axes.value[1 - position] === index) axes.value[1 - position] = axes.value[position]
  axes.value[position] = index
}

const rows = computed(() => {
  const value = matrix.value
  if (!value) return []
  const [r, c] = axes.value
  return value.dimensions[r].values.map((label, row) => ({
    label: display(label, value.dimensions[r].labels),
    cells: value.dimensions[c].values.map((_, column) => {
      let cell: unknown = value.cells
      for (const [axis, index] of fixed.value.entries()) {
        cell = (cell as unknown[])[axis === r ? row : axis === c ? column : index]
      }
      return cell
    }),
  }))
})

function display(value: unknown, labels?: Record<string, string>) {
  if (labels) return enumLabel(value, labels)
  if (value === null) return 'Indefinido'
  if (typeof value === 'boolean') return value ? 'Sim' : 'Não'
  return typeof value === 'string' && value.trim() ? value : JSON.stringify(value)
}
</script>

<template>
  <div v-if="matrix" class="matrix">
    <div class="controls">
      <label v-for="(label, position) in ['Linhas', 'Colunas']" :key="label">
        {{ label }}
        <select :value="axes[position]" @change="chooseAxis(position, $event)">
          <option v-for="(axis, index) in matrix.dimensions" :key="axis.id" :value="index">{{ axis.title }}</option>
        </select>
      </label>
      <template v-for="(axis, index) in matrix.dimensions" :key="axis.id">
        <label v-if="!axes.includes(index)">
          {{ axis.title }}
          <select v-model="fixed[index]" :title="display(axis.values[fixed[index]], axis.labels)">
            <option v-for="(item, i) in axis.values" :key="i" :value="i">{{ display(item, axis.labels) }}</option>
          </select>
        </label>
      </template>
    </div>
    <div class="scroll" tabindex="0" role="region" aria-label="Matriz de respostas">
      <table>
        <thead>
          <tr>
            <th>{{ matrix.dimensions[axes[0]].title }} / {{ matrix.dimensions[axes[1]].title }}</th>
            <th v-for="(column, i) in matrix.dimensions[axes[1]].values" :key="i" scope="col">{{ display(column, matrix.dimensions[axes[1]].labels) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, i) in rows" :key="i">
            <th scope="row">{{ row.label }}</th>
            <td v-for="(cell, j) in row.cells" :key="j" :class="{ yes: cell === true, pending: cell === null }">
              <slot v-if="cell !== null && typeof cell === 'object' && $slots.structured" name="structured" :cell="cell" :format="cellFormat" />
              <template v-else>{{ answerLabel(cell, cellFormat) ?? display(cell) }}</template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
  <pre v-else>{{ JSON.stringify(value, null, 2) }}</pre>
</template>

<style scoped>
.controls { display: flex; flex-wrap: wrap; gap: var(--space-2) }
label { flex: 1 1 9.5rem; min-width: 0; color: var(--sub); font-size: var(--font-size-xs); font-weight: 600 }
select { width: 100%; min-height: var(--control-md); margin-top: var(--space-1); padding-inline: var(--space-2); background: var(--field); color: var(--text); border: 1px solid var(--field-edge); border-radius: var(--radius-sm); font-size: var(--font-size-sm); font-weight: 450; text-overflow: ellipsis }
.scroll { margin-block: var(--space-3); overflow-x: auto; border: 1px solid var(--line); border-radius: var(--radius-md) }
table { border-spacing: 0; width: 100%; text-align: center; font-size: var(--font-size-sm) }
th, td { min-width: 6em; padding: var(--space-2); overflow-wrap: anywhere }
th { font-weight: 600; background: var(--surface) }
th:first-child { position: sticky; inset-inline-start: 0; text-align: start; min-width: 8em; max-width: 12em }
tbody :is(th, td) { border-top: 1px solid var(--line) }
.yes { color: var(--green); font-weight: 620 }
.pending { color: var(--accent) }
pre { margin: 0; white-space: pre-wrap; font: var(--font-size-xs)/1.6 var(--mono) }
@media (pointer: coarse) { select { min-height: var(--control-lg) } }
</style>
