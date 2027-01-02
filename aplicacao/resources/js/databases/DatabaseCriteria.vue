<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { iconFor } from '../iconography/symbols'
import type { DbColumn, DbFilter, DbOrder } from './objectTypes'

const props = defineProps<{
  mode: 'filters' | 'orders'; columns: DbColumn[]; available: number
  orders: DbOrder[]; filters: DbFilter[]
}>()
const emit = defineEmits<{ filters: [filters: DbFilter[]]; orders: [orders: DbOrder[]]; cancel: [] }>()
const Remove = iconFor('close')
const list = ref<HTMLElement>()
const operators = { eq: 'Igual a', contains: 'Contém', lt: 'Menor que', gt: 'Maior que', null: 'É nulo', notNull: 'Não é nulo' }
const filters = ref(props.filters.map(filter => ({ ...filter })))
const orders = ref(props.orders.map(order => ({ ...order })))
const validColumns = computed(() => props.columns.filter(c => !c.binary))
const remaining = computed(() => validColumns.value.find(c => !orders.value.some(order => order.sort === c.name)))
const binary = (filter: DbFilter) => props.columns.find(c => c.name === filter.column)?.binary
const takesValue = (filter: DbFilter) => !['null', 'notNull'].includes(filter.operator)

function addFilter() {
  const field = props.columns[0]
  filters.value.push({ column: field.name, operator: field.binary ? 'null' : 'eq', value: '' })
  revealAdded()
}

function changeColumn(filter: DbFilter) {
  if (binary(filter) && takesValue(filter)) filter.operator = 'null'
}

function addOrder() {
  if (remaining.value) orders.value.push({ sort: remaining.value.name, dir: 'asc' })
  revealAdded()
}

function revealAdded() {
  if (!list.value) return
  nextTick(() => list.value?.lastElementChild?.querySelector('select')?.focus())
}

function apply(clear = false) {
  if (props.mode === 'filters') {
    emit('filters', clear ? [] : filters.value.map(filter => ({
      ...filter, value: takesValue(filter) ? filter.value ?? '' : undefined,
    })))
  } else emit('orders', clear ? [] : orders.value.map(order => ({ ...order })))
}

if (props.mode === 'filters' && !filters.value.length) addFilter()
if (props.mode === 'orders' && !orders.value.length) addOrder()
</script>

<template>
  <form autocomplete="off" @submit.prevent="apply()" @keydown.esc.stop.prevent="emit('cancel')">
    <div v-if="mode === 'filters'" ref="list" class="list">
      <div v-for="(item, i) in filters" :key="i" class="criterion">
        <strong v-if="i">E</strong>
        <select v-model="item.column" :aria-label="i ? 'Coluna do filtro ' + (i + 1) : 'Coluna do filtro'" @change="changeColumn(item)">
          <option v-for="column in columns" :key="column.name" :value="column.name">{{ column.name }}</option>
        </select>
        <select v-model="item.operator" :aria-label="i ? 'Condição do filtro ' + (i + 1) : 'Condição do filtro'">
          <option v-for="(label, key) in operators" :key="key" :value="key"
            :disabled="binary(item) && key !== 'null' && key !== 'notNull'">{{ label }}</option>
        </select>
        <input v-if="takesValue(item)" v-model="item.value" type="text"
          :aria-label="i ? 'Valor do filtro ' + (i + 1) : 'Valor do filtro'" placeholder="Valor" maxlength="4096">
        <button type="button" :aria-label="'Remover filtro ' + (i + 1)" @click="filters.splice(i, 1)"><Remove :size="14" /></button>
      </div>
    </div>
    <div v-else ref="list" class="list">
      <div v-for="(item, i) in orders" :key="i" class="criterion">
        <strong>{{ i + 1 }}</strong>
        <select v-model="item.sort" :aria-label="'Coluna de ordenação ' + (i + 1)">
          <option v-for="field in validColumns" :key="field.name" :value="field.name"
            :disabled="orders.some((order, j) => j !== i && order.sort === field.name)">{{ field.name }}</option>
        </select>
        <select v-model="item.dir" :aria-label="'Sentido da ordenação ' + (i + 1)">
          <option value="asc">Crescente</option>
          <option value="desc">Decrescente</option>
        </select>
        <button type="button" :aria-label="'Remover ordenação ' + (i + 1)" @click="orders.splice(i, 1)"><Remove :size="14" /></button>
      </div>
    </div>
    <div class="actions">
      <button v-if="mode === 'filters' && filters.length < available" type="button" @click="addFilter">Adicionar filtro</button>
      <button v-if="mode === 'orders' && orders.length < 8 && remaining" type="button" @click="addOrder">Adicionar ordenação</button>
      <span class="spacer" />
      <button type="button" @click="apply(true)">Limpar</button>
      <button type="submit" class="primary">Aplicar</button>
    </div>
  </form>
</template>

<style scoped>
form { display: flex; flex-direction: column; flex: none; max-height: 55%; border-bottom: 1px solid var(--line) }
.list { overflow: auto; overscroll-behavior: contain }
.criterion, .actions {
  display: flex; gap: var(--space-1); align-items: center; padding: var(--space-1) var(--space-2); flex-wrap: wrap;
}
.criterion + .criterion { border-top: 1px solid var(--line) }
.actions { border-top: 1px solid var(--line) }
input, select, button { min-height: var(--control-md); padding-inline: var(--space-2); border-radius: var(--radius-md) }
input, select { min-width: 0; max-width: 100%; color: var(--text); background: var(--paper); border: 1px solid var(--edge) }
select { flex: 1 1 8em }
input { flex: 2 1 9em }
button { color: var(--sub); font-weight: 550 }
button:hover { color: var(--text); background: var(--hover) }
.primary { color: var(--accent); background: var(--wash) }
@media (pointer: coarse) {
  button, input, select { min-height: 44px }
  button { min-width: 44px }
}
</style>
