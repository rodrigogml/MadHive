<script setup lang="ts">
import { ref } from 'vue'

defineProps<{ rows: string[][]; name: string }>()
const area = ref<HTMLElement>()
const selected = ref<number>()
function goTo(index: number) {
  const row = area.value?.querySelectorAll('tr')[index]
  if (!row) return
  selected.value = index
  row.focus({ preventScroll: true })
  row.scrollIntoView({ block: 'center' })
}
function visibleRow() {
  const { top, bottom } = area.value!.getBoundingClientRect()
  const current = area.value!.querySelector('tr.selected')?.getBoundingClientRect()
  if (current && current.bottom > top && current.top < bottom) return selected.value!
  return Array.from(area.value!.querySelectorAll('tr')).findIndex(row => row.getBoundingClientRect().bottom > top)
}
defineExpose({ goTo, visibleRow })
</script>

<template>
  <div ref="area" class="table-preview" tabindex="0">
    <table :aria-label="name">
      <tbody>
        <tr v-for="(row, i) in rows" :key="i" tabindex="-1" :class="{ selected: i === selected }">
          <th scope="row">{{ i + 1 }}</th>
          <td v-for="(cell, j) in row" :key="j">{{ cell }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.table-preview { flex: 1; min-width: 0; overflow: auto; background: var(--paper); overscroll-behavior: contain }
table { border-collapse: collapse; min-width: 100%; font-size: var(--font-size-sm) }
th, td { padding: var(--space-2) var(--space-3); border: 1px solid var(--line); white-space: pre-wrap; overflow-wrap: anywhere }
th { width: 3ch; font-variant-numeric: tabular-nums; color: var(--muted); text-align: end; background: var(--surface) }
tr:nth-child(even) { background: var(--surface) }
tr.selected, tr:hover { background: var(--wash) }
tr:focus { outline-offset: -2px; outline: 2px solid var(--accent) }
</style>
