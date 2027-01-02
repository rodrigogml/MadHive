<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { iconFor } from '../iconography/symbols'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import type { DbOrder, DbRows, DbValue } from './objectTypes'

const props = defineProps<{ page: DbRows; offset: number; order?: DbOrder }>()
defineEmits<{ sort: [name: string] }>()
const Eye = iconFor('open-document')
const Close = iconFor('close')
const Ascending = iconFor('collapse-up')
const Descending = iconFor('expand-down')
const selected = ref<number>()
const body = ref<HTMLTableSectionElement>()
const close = ref<HTMLButtonElement>()
const numeric = computed(() => props.page.columns.map(column =>
  /^(?:(?:tiny|small|medium|big)?int|decimal|numeric|float|double|real|year)\b/i.test(column.type)))

function text(cell: DbValue) {
  if (cell === null) return 'NULL'
  if (cell === '') return 'Vazio'
  if (typeof cell === 'string') return cell
  return cell.binary ? 'Binário · ' + cell.bytes + ' bytes' : (cell.value ?? '') + '…'
}

function special(cell: DbValue) {
  return cell === null || cell === '' || (typeof cell === 'object' && cell.binary)
}

async function inspect(row: number) {
  selected.value = row
  await nextTick()
  close.value?.focus({ preventScroll: true })
}

async function dismiss(event: Event) {
  if (selected.value === undefined) return
  event.stopPropagation()
  const row = selected.value
  selected.value = undefined
  await nextTick()
  body.value?.rows[row]?.querySelector('button')?.focus()
}
</script>

<template>
  <div class="result" @keydown.esc="dismiss">
    <div class="grid">
      <table aria-label="Registros">
        <thead>
          <tr>
            <th scope="col">#</th>
            <th v-for="(field, index) in page.columns" :key="field.name" scope="col" :class="{ numeric: numeric[index] }"
              :aria-sort="order?.sort === field.name ? order.dir === 'asc' ? 'ascending' : 'descending' : undefined">
              <span v-if="field.binary">{{ field.name }}</span>
              <button v-else type="button" :aria-label="'Ordenar por ' + field.name" @click="$emit('sort', field.name)">
                {{ field.name }}
                <component v-if="order?.sort === field.name" :is="order.dir === 'asc' ? Ascending : Descending"
                  :size="16" aria-hidden="true" />
              </button>
            </th>
          </tr>
        </thead>
        <tbody ref="body">
          <tr v-for="(row, index) in page.rows" :key="index" :class="{ selected: selected === index }" @click="inspect(index)">
            <th scope="row">
              <button type="button" :aria-label="'Inspecionar registro ' + (offset + index + 1)" :aria-pressed="selected === index">
                <Eye :size="15" aria-hidden="true" />{{ offset + index + 1 }}
              </button>
            </th>
            <td v-for="(cell, col) in row" :key="col" :class="{ special: special(cell), numeric: numeric[col] }">
              <span>{{ text(cell) }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <aside v-if="selected !== undefined" aria-label="Ficha do registro">
      <EditorCommandBar class="heading">
        <strong>Registro {{ offset + selected + 1 }}</strong>
        <button ref="close" type="button" class="icon" aria-label="Fechar registro" @click="dismiss">
          <Close :size="17" aria-hidden="true" />
        </button>
      </EditorCommandBar>
      <dl :key="selected">
        <div v-for="(cell, index) in page.rows[selected]" :key="index">
          <dt><strong>{{ page.columns[index].name }}</strong> {{ page.columns[index].type }}</dt>
          <dd :class="{ special: special(cell) }">{{ text(cell) }}</dd>
          <dd v-if="cell && typeof cell === 'object' && !cell.binary" class="muted">Prévia parcial · {{ cell.bytes }} bytes no total</dd>
        </div>
      </dl>
    </aside>
  </div>
</template>

<style scoped>
.result { display: flex; flex: 1; position: relative; min-width: 0; min-height: 6rem; container-type: inline-size }
.grid, dl { flex: 1; overflow: auto; overscroll-behavior: contain }
table { border-spacing: 0; width: 100%; text-align: left; font-variant-numeric: tabular-nums }
th, td { border-bottom: 1px solid var(--line); padding: 0; height: var(--control-md) }
th { font-weight: 550; color: var(--sub); background: var(--surface) }
thead th { position: sticky; top: 0; z-index: 1 }
th:first-child { position: sticky; left: 0; border-right: 1px solid var(--line); text-align: center; width: 1% }
thead th:first-child { z-index: 2 }
th button, th span, td { padding-inline: var(--space-3) }
th button { display: inline-flex; align-items: center; gap: var(--space-1-5); min-height: inherit; height: 100%; border-radius: 0 }
th button:hover { color: var(--accent); background: var(--hover) }
th button:focus-visible { outline-offset: -2px }
th[aria-sort] { color: var(--accent) }
th span, thead button { white-space: pre; font: 550 var(--font-size-xs)/1.6 var(--mono) }
tbody tr { cursor: pointer }
tbody tr:hover { background: var(--hover) }
.selected, .selected th { background: var(--selection) }
.numeric { text-align: right }
td span { display: block; white-space: pre; overflow: hidden; text-overflow: ellipsis; max-width: 30ch; max-height: 1lh }
.special { color: var(--muted); font-style: italic }
aside {
  flex: 0 0 38%; min-width: 0; display: flex; flex-direction: column; background: var(--paper);
  border-left: 1px solid var(--edge);
}
.heading { display: flex; align-items: center; justify-content: space-between; padding-inline: var(--space-3) var(--space-1); background: var(--surface) }
dl { margin: 0; user-select: text; overflow-wrap: anywhere }
dl div { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--line) }
dt { font-size: var(--font-size-xs); color: var(--sub) }
dt strong { color: var(--accent); margin-right: var(--space-1) }
dd { white-space: pre-wrap; margin: var(--space-1) 0 0; font: var(--font-size-xs)/1.5 var(--mono) }
@container (max-width: 42rem) {
  aside { position: absolute; inset: 0; z-index: 3; border: 0 }
  .grid:has(+ aside) { visibility: hidden }
}
@media (pointer: coarse) {
  th, td { height: 44px }
  .icon { min-width: 44px; min-height: 44px }
}
</style>
