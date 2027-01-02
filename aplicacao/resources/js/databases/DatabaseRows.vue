<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { iconFor } from '../iconography/symbols'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import DatabaseRecord from './DatabaseRecord.vue'
import { rowLink, specialValue, valueText, type RowLink } from './rowRelations'
import type { DbOrder, DbRows, DbStructure } from './objectTypes'

const props = defineProps<{
  page: DbRows; offset: number; orders: DbOrder[]; structure: DbStructure
  position?: { x: number; y: number; detail: number }
}>()
const emit = defineEmits<{ sort: [name: string, add: boolean]; follow: [link: RowLink] }>()
const selected = defineModel<number>('selected')
const pinned = defineModel<string[]>('pinned', { required: true })
const Eye = iconFor('open-document')
const Ascending = iconFor('collapse-up')
const Descending = iconFor('expand-down')
const Pin = iconFor('pin-tools')
const Unpin = iconFor('unpin-tools')
const body = ref<HTMLTableSectionElement>()
const head = ref<HTMLTableRowElement>()
const grid = ref<HTMLElement>()
const record = ref<InstanceType<typeof DatabaseRecord>>()

const columns = computed(() => props.page.columns.map((field, index) => {
  const keys = props.structure.foreignKeys.filter(key => key.columns.includes(field.name))
  const pin = pinned.value.indexOf(field.name)
  const priority = props.orders.findIndex(order => order.sort === field.name)
  return {
    field, index, pin, priority, order: props.orders[priority], keys,
    numeric: /^(?:(?:tiny|small|medium|big)?int|decimal|numeric|float|double|real|year)\b/i.test(field.type),
    style: pin < 0 ? undefined : { left: 'var(--pin-' + pin + ')' },
  }
}).sort((a, b) => (a.pin < 0 ? pinned.value.length : a.pin) - (b.pin < 0 ? pinned.value.length : b.pin)))

// A largura real varia com o valor, a fonte e o zoom. Reserve espaço para rolar a última coluna no celular.
watch([head, pinned], ([header], _, cleanup) => {
  if (!header || !grid.value || !pinned.value.length) return
  const viewport = grid.value
  const headers = [...header.cells].slice(0, pinned.value.length + 1)
  const observe = new ResizeObserver(() => {
    let left = headers[0].getBoundingClientRect().width
    for (const [i, th] of headers.slice(1).entries()) {
      const width = th.getBoundingClientRect().width
      viewport.style.setProperty('--pin-' + i, left + width + 70 < viewport.clientWidth ? left + 'px' : 'auto')
      left += width
    }
  })
  for (const element of [viewport, ...headers]) observe.observe(element)
  cleanup(() => observe.disconnect())
}, { flush: 'post' })

function pin(name: string) {
  pinned.value = pinned.value.includes(name) ? pinned.value.filter(n => n !== name) : [...pinned.value, name]
  if (grid.value) grid.value.scrollLeft = 0
}

async function inspect(row: number) {
  selected.value = row
  await nextTick()
  record.value?.focus()
}

function follow(row: number, column: typeof columns.value[number]) {
  const link = column.keys.length === 1 && rowLink(props.page, row, column.keys[0])
  if (!link || link.unavailable) return inspect(row)
  selected.value = row
  emit('follow', link)
}

async function dismiss(event?: Event) {
  if (selected.value === undefined) return
  event?.stopPropagation()
  const row = selected.value
  selected.value = undefined
  await nextTick()
  body.value?.rows[row]?.querySelector('button')?.focus()
}

onMounted(() => {
  if (!props.position) return
  grid.value?.scrollTo(props.position.x, props.position.y)
  record.value?.content?.scrollTo(0, props.position.detail)
  record.value?.focus()
})

defineExpose({
  capture: () => ({ x: grid.value?.scrollLeft ?? 0, y: grid.value?.scrollTop ?? 0, detail: record.value?.content?.scrollTop ?? 0 }),
})
</script>

<template>
  <div class="result" @keydown.esc="dismiss">
    <div ref="grid" class="grid">
      <EditorCommandBar>
        <table aria-label="Registros">
          <thead>
            <tr ref="head">
              <th scope="col">#</th>
              <th v-for="col in columns" :key="col.field.name" scope="col" :class="{ pinned: col.pin >= 0 }" :style="col.style"
                :aria-sort="col.priority === 0 ? col.order.dir === 'asc' ? 'ascending' : 'descending' : undefined">
                <div class="column">
                  <span v-if="col.field.binary">{{ col.field.name }}</span>
                  <button v-else type="button" :aria-label="'Ordenar por ' + col.field.name" :class="{ active: col.order }"
                    :data-hint="'Ordenar por ' + col.field.name + ' · Shift para combinar'"
                    @click="emit('sort', col.field.name, $event.shiftKey)">
                    {{ col.field.name }}
                    <component v-if="col.order" :is="col.order.dir === 'asc' ? Ascending : Descending" :size="16" aria-hidden="true" />
                    <small v-if="col.order && orders.length > 1">{{ col.priority + 1 }}</small>
                  </button>
                  <button type="button" class="pin" :aria-pressed="col.pin >= 0"
                    :aria-label="(col.pin >= 0 ? 'Desafixar ' : 'Fixar ') + col.field.name" @click="pin(col.field.name)">
                    <component :is="col.pin < 0 ? Pin : Unpin" :size="13" aria-hidden="true" />
                  </button>
                </div>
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
              <td v-for="col in columns" :key="col.field.name" :style="col.style"
                :class="{ special: specialValue(row[col.index]), numeric: col.numeric, pinned: col.pin >= 0 }">
                <button v-if="col.keys.length && typeof row[col.index] === 'string'" class="relation" type="button"
                  :aria-label="'Seguir ' + col.field.name + ' do registro ' + (offset + index + 1)"
                  @click.stop="follow(index, col)">{{ valueText(row[col.index]) }}</button>
                <span v-else>{{ valueText(row[col.index]) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </EditorCommandBar>
    </div>
    <DatabaseRecord v-if="selected !== undefined" ref="record" :key="selected" :row="selected"
      :structure="structure" :page="page" :offset="offset" @dismiss="dismiss()" @follow="emit('follow', $event)" />
  </div>
</template>

<style scoped>
.result { display: flex; flex: 1; position: relative; min-width: 0; min-height: 6rem; container-type: inline-size }
.grid { flex: 1; min-width: 0; overflow: auto; overscroll-behavior: contain }
.grid > .command-bar { width: max-content; min-width: 100% }
table { border-spacing: 0; width: 100%; text-align: left; font-variant-numeric: tabular-nums }
th, td { border-bottom: 1px solid var(--line); padding: 0; height: var(--control-md) }
th { font-weight: 550; color: var(--sub); background: var(--surface) }
thead th { position: sticky; top: 0; z-index: 2 }
th:first-child { position: sticky; left: 0; z-index: 1; border-right: 1px solid var(--line); text-align: center; width: 1% }
thead th.pinned { z-index: 3 }
thead th:first-child { z-index: 4 }
.pinned { position: sticky; border-right: 1px solid var(--line) }
td.pinned { background: var(--paper); z-index: 1 }
.column { display: flex; align-items: center; justify-content: space-between; height: 100% }
th button, th span, td { padding-inline: var(--space-3) }
th button { display: inline-flex; align-items: center; gap: var(--space-1-5); min-height: inherit; height: 100%; border-radius: 0 }
th button:hover { color: var(--accent); background: var(--hover) }
th button:focus-visible { outline-offset: -2px }
.pin { padding-inline: var(--space-1-5); color: var(--muted) }
.active, .pin[aria-pressed=true], .relation { color: var(--accent) }
th span, thead button { white-space: pre; font: 550 var(--font-size-xs)/1.6 var(--mono) }
tbody tr { cursor: pointer }
tbody tr:hover, tbody tr:hover td.pinned { background: var(--hover) }
.selected, .selected th, .selected td.pinned { background: var(--selection) }
.numeric { text-align: right }
td span, .relation { white-space: pre; overflow: hidden; text-overflow: ellipsis; max-width: 30ch }
td span { display: block; max-height: 1lh }
.relation { height: 100%; min-width: var(--control-md); text-decoration: underline; text-underline-offset: 2px; text-align: inherit }
.special { color: var(--muted); font-style: italic }
aside { flex: 0 0 38%; border-left: 1px solid var(--edge) }
@container (max-width: 42rem) {
  aside { position: absolute; inset: 0; z-index: 5; border: 0 }
  .grid:has(+ aside) { visibility: hidden }
}
@media (pointer: coarse) {
  th, td { height: 44px }
  .pin { min-width: 38px; justify-content: center }
}
</style>
