<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { Columns3, Table2 } from '@lucide/vue'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { readObject, type DbObject } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import type { DbFilter, DbOrder, DbRows, DbStructure } from './objectTypes'
import DatabaseRows from './DatabaseRows.vue'
import DatabaseStructure from './DatabaseStructure.vue'

const props = defineProps<{ target: DbObject }>()
const { checkAccess } = useDatabaseWorkspace()
const Refresh = iconFor('refresh')
const Search = iconFor('search')
const Back = iconFor('collapse-left')
const Next = iconFor('expand-right')
type Mode = 'structure' | 'rows'
const mode = ref<Mode>('structure')
const loading = ref<Mode>()
const failure = ref('')
const structure = shallowRef<DbStructure>()
const page = shallowRef<DbRows>()
const filtersOpen = ref(false)
const operators = { eq: 'Igual a', contains: 'Contém', lt: 'Menor que', gt: 'Maior que', null: 'É nulo', notNull: 'Não é nulo' }
const draft = ref<DbFilter>({ column: '', operator: 'eq', value: '' })
const binary = computed(() => structure.value?.columns.find(column => column.name === draft.value.column)?.binary)
const takesValue = computed(() => !['null', 'notNull'].includes(draft.value.operator))
const filter = ref<DbFilter>()
const order = ref<DbOrder>()
const limit = ref(100)
const trail = ref<{ cursor: string; offset: number }[]>([])
const position = computed(() => trail.value.at(-1))
const offset = computed(() => position.value?.offset ?? 0)
let controller: AbortController | undefined

function pickColumn() {
  if (binary.value && takesValue.value) draft.value.operator = 'null'
}

// Atualizar a estrutura invalida a página e os cursores gerados com as colunas anteriores.
async function load() {
  const action = mode.value
  controller?.abort()
  controller = new AbortController()
  const { signal } = controller
  loading.value = action
  failure.value = ''
  page.value = undefined
  try {
    if (action === 'structure') {
      structure.value = undefined
      trail.value = []
      filter.value = undefined
      order.value = undefined
      filtersOpen.value = false
      const result = await readObject<DbStructure>(props.target, action, {}, signal)
      if (signal.aborted) return
      structure.value = result
      draft.value = { column: result.columns[0]?.name ?? '', operator: 'eq', value: '' }
      pickColumn()
    } else {
      const result = await readObject<DbRows>(props.target, action, {
        limit: limit.value, filter: filter.value, ...order.value, cursor: position.value?.cursor,
      }, signal)
      if (!signal.aborted) page.value = result
    }
  } catch (error) {
    if (!signal.aborted) {
      failure.value = error instanceof Error ? error.message : 'Não foi possível abrir o objeto.'
      checkAccess(props.target, error)
    }
  } finally {
    if (!signal.aborted) loading.value = undefined
  }
}

function showRows() {
  mode.value = 'rows'
  if (!page.value && !loading.value && !failure.value) void load()
}

function firstPage() {
  trail.value = []
  void load()
}

function move(forward: boolean) {
  if (forward) {
    if (!page.value?.nextCursor) return
    trail.value.push({ cursor: page.value.nextCursor, offset: offset.value + page.value.rows.length })
  } else trail.value.pop()
  void load()
}

function sort(column: string) {
  const descending = order.value?.sort === column && order.value.dir === 'asc'
  order.value = { sort: column, dir: descending ? 'desc' : 'asc' }
  firstPage()
}

function apply(clear = false) {
  filter.value = clear ? undefined : { ...draft.value, value: takesValue.value ? draft.value.value : undefined }
  if (clear) draft.value.value = ''
  filtersOpen.value = false
  firstPage()
}

onMounted(load)
onBeforeUnmount(() => controller?.abort())
</script>

<template>
  <section class="database-object" :aria-label="target.object">
    <EditorCommandBar class="bar" role="group" aria-label="Visualização do objeto">
      <button type="button" :aria-pressed="mode === 'structure'" @click="mode = 'structure'">
        <Columns3 :size="16" aria-hidden="true" />Estrutura
      </button>
      <button type="button" :aria-pressed="mode === 'rows'" :disabled="!structure?.columns.length" @click="showRows">
        <Table2 :size="16" aria-hidden="true" />Dados
      </button>
      <span class="spacer" />
      <button v-if="mode === 'rows'" type="button" aria-label="Filtrar registros" :aria-expanded="filtersOpen"
        :class="{ active: filter || filtersOpen }" @click="filtersOpen = !filtersOpen">
        <Search :size="17" aria-hidden="true" />
      </button>
      <button type="button" :aria-label="mode === 'rows' ? 'Atualizar dados' : 'Atualizar estrutura'"
        :disabled="loading === mode" @click="load">
        <Refresh :size="16" aria-hidden="true" />
      </button>
    </EditorCommandBar>
    <form v-if="mode === 'rows' && filtersOpen" autocomplete="off" @submit.prevent="apply()">
      <select v-model="draft.column" aria-label="Coluna do filtro" @change="pickColumn">
        <option v-for="column in structure?.columns" :key="column.name" :value="column.name">{{ column.name }}</option>
      </select>
      <select v-model="draft.operator" aria-label="Condição do filtro">
        <option v-for="(label, key) in operators" :key="key" :value="key"
          :disabled="binary && key !== 'null' && key !== 'notNull'">{{ label }}</option>
      </select>
      <input v-if="takesValue" v-model="draft.value" type="text" aria-label="Valor do filtro" placeholder="Valor" maxlength="1024">
      <button type="submit" class="primary">Aplicar</button>
      <button type="button" @click="apply(true)">Limpar</button>
    </form>
    <div v-else-if="mode === 'rows' && filter" class="applied">
      <button type="button" @click="filtersOpen = true">
        <span>{{ filter.column }} · {{ operators[filter.operator] }} {{ filter.value === '' ? "''" : filter.value }}</span>
      </button>
      <button type="button" @click="apply(true)">Limpar</button>
    </div>
    <ContentLoading v-if="loading === mode" :label="mode === 'rows' ? 'Carregando dados…' : 'Carregando estrutura…'" />
    <div v-else-if="failure && (mode === 'rows' || !structure)" class="message" role="alert">
      <p>{{ failure }}</p>
      <button type="button" class="primary" @click="load">Tentar novamente</button>
    </div>
    <DatabaseStructure v-if="structure" v-show="mode === 'structure'" :structure="structure" />
    <template v-if="page">
      <DatabaseRows v-if="page.rows.length" v-show="mode === 'rows'" :page="page" :order="order" :offset="offset" @sort="sort" />
      <p v-else-if="mode === 'rows'" class="message" role="status">
        {{ filter ? 'Nenhum registro para este filtro.' : 'Nenhum registro nesta página.' }}
      </p>
      <div v-if="mode === 'rows' && (!page.stable || page.limited)" class="notice" role="status">
        <span v-if="!page.stable">Paginação por posição, até 10.000 registros. A ordem pode variar entre páginas.</span>
        <span v-if="page.limited">{{ page.nextCursor
          ? 'Página reduzida pelo limite de leitura. Continue na próxima página.'
          : 'Limite de leitura atingido. Aplique um filtro para reduzir o resultado.' }}</span>
      </div>
    </template>
    <EditorCommandBar v-if="mode === 'rows'" class="paging" role="group" aria-label="Paginação de dados">
      <label>Linhas
        <select v-model.number="limit" aria-label="Linhas por página" @change="firstPage">
          <option v-for="size in [25, 50, 100, 250, 500]" :key="size" :value="size">{{ size }}</option>
        </select>
      </label>
      <span role="status">{{ page?.rows.length ? (offset + 1) + '–' + (offset + page.rows.length) : '' }}</span>
      <button type="button" aria-label="Página anterior" :disabled="!!loading || !trail.length" @click="move(false)">
        <Back :size="17" aria-hidden="true" />
      </button>
      <button type="button" aria-label="Próxima página" :disabled="!page?.nextCursor" @click="move(true)">
        <Next :size="17" aria-hidden="true" />
      </button>
    </EditorCommandBar>
  </section>
</template>

<style scoped>
.database-object {
  display: flex; flex: 1; flex-direction: column; min-height: 0; min-width: 0; overflow: auto;
  font-size: var(--font-size-sm); background: var(--paper); color: var(--text); container-type: inline-size;
}
.bar, .paging, form, .applied {
  display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); padding: var(--space-1-5) var(--space-2);
  color: var(--sub); border-bottom: 1px solid var(--line);
}
button, label { display: inline-flex; gap: var(--space-1-5); align-items: center }
button, input, select { min-height: var(--control-md); padding-inline: var(--space-2); border-radius: var(--radius-md) }
button { justify-content: center; min-width: var(--control-md); font-weight: 550 }
button:enabled:hover { background: var(--hover); color: var(--text) }
button[aria-pressed=true], .active, .primary { color: var(--accent); background: var(--wash) }
input, select { background: var(--paper); color: var(--text); border: 1px solid var(--edge); max-width: 100%; min-width: 0 }
input { flex: 1 1 10em }
form select { flex: 1 1 8em }
.applied { flex-wrap: nowrap }
.applied button:first-child { min-width: 0; color: var(--accent) }
.applied span { white-space: pre; overflow: hidden; text-overflow: ellipsis }
.message {
  flex: 1; display: grid; place-content: center; justify-items: center; gap: var(--space-2);
  color: var(--sub); padding: var(--space-3); text-align: center; overflow-wrap: anywhere;
}
.message[role="alert"] { color: var(--red) }
.notice, .paging { color: var(--sub); background: var(--surface); font-size: var(--font-size-xs); border-top: 1px solid var(--line) }
.notice { display: flex; flex-direction: column; padding: var(--space-1) var(--space-3) }
.paging { border-bottom: 0; font-variant-numeric: tabular-nums }
.paging label { margin-right: auto }
@container (max-width: 23rem) {
  .bar, .paging { gap: var(--space-half); padding-inline: var(--space-1) }
  button { padding-inline: var(--space-1) }
  button[aria-pressed] svg { display: none }
}
@media (pointer: coarse) {
  button, input, select { min-height: 44px }
  button { min-width: 44px }
}
</style>
