<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowReactive, shallowRef } from 'vue'
import { Columns3, Table2 } from '@lucide/vue'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { readObject, type DbObject } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import type { DbFilter, DbOrder, DbRows, DbStructure } from './objectTypes'
import type { RowLink } from './rowRelations'
import DatabaseCriteria from './DatabaseCriteria.vue'
import DatabaseRecord from './DatabaseRecord.vue'
import DatabaseRows from './DatabaseRows.vue'
import DatabaseStructure from './DatabaseStructure.vue'

const props = defineProps<{ target: DbObject }>()
const { checkAccess, openDiagram } = useDatabaseWorkspace()
const Refresh = iconFor('refresh')
const Search = iconFor('search')
const Back = iconFor('collapse-left')
const Next = iconFor('expand-right')
const Return = iconFor('back')
const Split = iconFor('split-vertical')
const Close = iconFor('close')
const Sort = iconFor('sort-files')
const Diagram = iconFor('tree-positions')
type Mode = 'structure' | 'rows'
type Level = {
  target: DbObject; relation?: RowLink; mode: Mode; structure?: DbStructure; page?: DbRows
  pinned: string[]; filters: DbFilter[]; orders: DbOrder[]; limit: number
  trail: { cursor: string; offset: number }[]; selected?: number
  position?: { x: number; y: number; detail: number }
}

// Cada nível conserva a página original, inclusive quando a relação volta à mesma tabela.
function level(target: DbObject, relation?: RowLink) {
  return shallowReactive<Level>({
    target, relation, mode: 'structure', filters: [], orders: [], pinned: [], limit: 100, trail: [],
  })
}

const current = shallowRef(level(props.target))
const history = shallowRef<Level[]>([])
const parent = computed(() => history.value.at(-1))
const shortened = ref(false)
const viewId = ref(0)
const split = ref(true)
const rows = ref<InstanceType<typeof DatabaseRows>>()
const backButton = ref<HTMLButtonElement>()
const loading = ref<Mode>()
const failure = ref('')
const options = ref<'filters' | 'orders'>()
const mode = computed(() => current.value.mode)
const structure = computed(() => current.value.structure)
const page = computed(() => current.value.page)
const offset = computed(() => current.value.trail.at(-1)?.offset ?? 0)
const filters = computed(() => [...(current.value.relation?.filters ?? []), ...current.value.filters])
const operators = { eq: '=', contains: 'contém', lt: '<', gt: '>', null: 'é nulo', notNull: 'não é nulo' }
const describe = (values: DbFilter[]) => values.map(({ column, operator, value }) =>
  column + ' ' + operators[operator] + (value == null ? '' : ' ' + (value === '' ? "''" : value))).join(' E ')
const qualified = (item: Level) => item.target.schema + '.' + item.target.object
let controller: AbortController | undefined

async function load(thenRows = false) {
  const item = current.value
  const action = item.mode
  controller?.abort()
  controller = new AbortController()
  const { signal } = controller
  loading.value = action
  failure.value = ''
  item.page = undefined
  item.selected = undefined
  item.position = undefined
  try {
    if (action === 'structure') {
      item.structure = undefined
      item.trail = []
      item.filters = []
      item.orders = []
      item.pinned = []
      options.value = undefined
      const result = await readObject<DbStructure>(item.target, action, {}, signal)
      if (signal.aborted) return
      item.structure = result
      if (thenRows && result.columns.length) {
        item.mode = 'rows'
        await load()
      }
    } else {
      const single = !item.relation && filters.value.length === 1 && (filters.value[0].value?.length ?? 0) <= 1024
      const result = await readObject<DbRows>(item.target, action, {
        limit: item.limit, cursor: item.trail.at(-1)?.cursor,
        ...(single ? { filter: filters.value[0] } : { filters: filters.value.length ? filters.value : undefined }),
        ...(item.orders.length > 1 ? { orders: item.orders } : item.orders[0]),
      }, signal)
      if (!signal.aborted) item.page = result
    }
  } catch (error) {
    if (!signal.aborted) {
      failure.value = error instanceof Error ? error.message : 'Não foi possível abrir o objeto.'
      checkAccess(item.target, error)
    }
  } finally {
    if (!signal.aborted) loading.value = undefined
  }
}

function showRows() {
  current.value.mode = 'rows'
  if (!page.value && !loading.value && !failure.value) void load()
}

function firstPage() {
  options.value = undefined
  current.value.trail = []
  void load()
}

function move(forward: boolean) {
  if (forward) {
    if (!page.value?.nextCursor) return
    current.value.trail = [...current.value.trail, { cursor: page.value.nextCursor, offset: offset.value + page.value.rows.length }]
  } else current.value.trail = current.value.trail.slice(0, -1)
  void load()
}

function sort(column: string, add: boolean) {
  const orders = current.value.orders
  const existing = orders.find(item => item.sort === column)
  const next: DbOrder = { sort: column, dir: existing?.dir === 'asc' ? 'desc' : 'asc' }
  if (!add) current.value.orders = [next]
  else if (existing) current.value.orders = orders.map(order => order === existing ? next : order)
  else if (orders.length < 8) current.value.orders = [...orders, next]
  else {
    options.value = 'orders'
    return
  }
  firstPage()
}

function follow(link: RowLink, fromParent = false) {
  if (link.unavailable || !link.filters.length) return
  if (!fromParent) {
    current.value.position = rows.value?.capture()
    // Limita a retenção de páginas na aba, mas sempre permite voltar à linha de partida.
    if (history.value.length >= 12) {
      shortened.value = true
      history.value = [history.value[0], ...history.value.slice(-10)]
    }
    history.value = [...history.value, current.value]
  }
  viewId.value++
  const target: DbObject = { ...props.target, type: 'table', schema: link.key.schema, object: link.key.table }
  current.value = level(target, link)
  options.value = undefined
  void load(true)
  nextTick(() => backButton.value?.focus({ preventScroll: true }))
}

function back(all = false) {
  if (!parent.value) return
  controller?.abort()
  loading.value = undefined
  failure.value = ''
  options.value = undefined
  current.value = all ? history.value[0] : parent.value
  history.value = all ? [] : history.value.slice(0, -1)
  if (!history.value.length) shortened.value = false
  viewId.value++
}

onMounted(() => load())
onBeforeUnmount(() => controller?.abort())
</script>

<template>
  <section class="database-object" :aria-label="target.object">
    <EditorCommandBar v-if="parent && current.relation" class="bar route" role="group" aria-label="Navegação por relações">
      <button ref="backButton" type="button" :aria-label="'Voltar a ' + qualified(parent)" @click="back()">
        <Return :size="16" aria-hidden="true" />
      </button>
      <div>
        <strong :title="qualified(current)">{{ qualified(current) }}</strong>
        <span :title="describe(current.relation.filters)">{{ current.relation.key.name }} · {{ describe(current.relation.filters) }}</span>
      </div>
      <button type="button" class="split" :aria-pressed="split" aria-label="Mostrar registro de origem" @click="split = !split">
        <Split :size="16" aria-hidden="true" />
      </button>
      <button v-if="history.length > 1" type="button" aria-label="Voltar ao registro inicial" @click="back(true)">
        <Close :size="16" aria-hidden="true" />
      </button>
    </EditorCommandBar>
    <div v-if="shortened" class="notice" role="status">Histórico limitado à origem e aos onze retornos mais recentes.</div>
    <div class="panes">
      <DatabaseRecord v-if="split && parent?.page && parent.structure && parent.selected !== undefined" class="source"
        :page="parent.page" :row="parent.selected" :offset="parent.trail.at(-1)?.offset ?? 0"
        :structure="parent.structure" :origin="qualified(parent)" @follow="follow($event, true)" />
      <div class="pane">
        <EditorCommandBar class="bar" role="group" aria-label="Visualização do objeto">
          <button type="button" :aria-pressed="mode === 'structure'" @click="current.mode = 'structure'">
            <Columns3 :size="16" aria-hidden="true" />Estrutura
          </button>
          <button type="button" :aria-pressed="mode === 'rows'" :disabled="!structure?.columns.length" @click="showRows">
            <Table2 :size="16" aria-hidden="true" />Dados
          </button>
          <span class="spacer" />
          <button v-if="mode === 'rows'" type="button" aria-label="Filtrar registros" :aria-expanded="options === 'filters'"
            :class="{ active: current.filters.length || options === 'filters' }" @click="options = options === 'filters' ? undefined : 'filters'">
            <Search :size="16" aria-hidden="true" />
          </button>
          <button v-if="mode === 'rows' && structure?.columns.some(c => !c.binary)" type="button" aria-label="Ordenar registros"
            :aria-expanded="options === 'orders'" :class="{ active: current.orders.length || options === 'orders' }"
            @click="options = options === 'orders' ? undefined : 'orders'">
            <Sort :size="16" aria-hidden="true" />
          </button>
          <button type="button" aria-label="Abrir diagrama da tabela" @click="openDiagram(current.target)">
            <Diagram :size="16" aria-hidden="true" />
          </button>
          <button type="button" :aria-label="mode === 'rows' ? 'Atualizar dados' : 'Atualizar estrutura'"
            :disabled="loading === mode" @click="load()">
            <Refresh :size="16" aria-hidden="true" />
          </button>
        </EditorCommandBar>
        <DatabaseCriteria v-if="mode === 'rows' && options && structure" :key="options" :mode="options" :columns="structure.columns"
          :available="32 - (current.relation?.filters.length ?? 0)" :filters="current.filters" :orders="current.orders"
          @cancel="options = undefined" @orders="current.orders = $event; firstPage()" @filters="current.filters = $event; firstPage()" />
        <div v-else-if="mode === 'rows' && current.filters.length" class="applied">
          <button type="button" @click="options = 'filters'">
            <span :title="describe(current.filters)">{{ describe(current.filters) }}</span>
          </button>
          <button type="button" @click="current.filters = []; firstPage()">Limpar</button>
        </div>
        <ContentLoading v-if="loading === mode" :label="mode === 'rows' ? 'Carregando dados…' : 'Carregando estrutura…'" />
        <div v-else-if="failure && (mode === 'rows' || !structure)" class="message" role="alert">
          <p>{{ failure }}</p>
          <button type="button" class="primary" @click="load(!!current.relation)">Tentar novamente</button>
        </div>
        <DatabaseStructure v-if="structure" v-show="mode === 'structure'" :key="viewId" :structure="structure" :target="current.target" />
        <template v-if="page">
          <DatabaseRows v-if="page.rows.length && structure" v-show="mode === 'rows'" ref="rows" :key="viewId" :page="page" :structure="structure"
            v-model:selected="current.selected" v-model:pinned="current.pinned" :position="current.position"
            :orders="current.orders" :offset="offset" @sort="sort" @follow="follow" />
          <p v-else-if="mode === 'rows'" class="message" role="status">
            {{ current.filters.length ? 'Nenhum registro para este filtro.' : current.relation
              ? 'Nenhum registro relacionado visível.' : 'Nenhum registro nesta página.' }}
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
            <select v-model.number="current.limit" aria-label="Linhas por página" @change="firstPage">
              <option v-for="size in [25, 50, 100, 250, 500]" :key="size" :value="size">{{ size }}</option>
            </select>
          </label>
          <span role="status">{{ page?.rows.length ? (offset + 1) + '–' + (offset + page.rows.length) : '' }}</span>
          <button type="button" aria-label="Página anterior" :disabled="!!loading || !current.trail.length" @click="move(false)">
            <Back :size="17" aria-hidden="true" />
          </button>
          <button type="button" aria-label="Próxima página" :disabled="!page?.nextCursor" @click="move(true)">
            <Next :size="17" aria-hidden="true" />
          </button>
        </EditorCommandBar>
      </div>
    </div>
  </section>
</template>

<style scoped>
.database-object, .pane {
  display: flex; flex: 1; flex-direction: column; min-height: 0; min-width: 0; overflow: auto;
  font-size: var(--font-size-sm); background: var(--paper); color: var(--text); container-type: inline-size;
}
.panes { display: flex; flex: 1; min-height: 0 }
.source { flex: 0 0 33%; border-right: 1px solid var(--edge) }
.bar, .paging, .applied {
  display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); padding: var(--space-1-5) var(--space-2);
  color: var(--sub); border-bottom: 1px solid var(--line);
}
.route { flex-wrap: nowrap; background: var(--surface) }
.route div { min-width: 0; flex: 1 }
.route strong, .route span { display: block; overflow: hidden; white-space: nowrap; text-overflow: ellipsis }
.route strong { color: var(--text) }
.route span { font-size: var(--font-size-xs) }
button, label { display: inline-flex; gap: var(--space-1-5); align-items: center }
button, select { min-height: var(--control-md); padding-inline: var(--space-2); border-radius: var(--radius-md) }
button { justify-content: center; min-width: var(--control-md); font-weight: 550 }
button:enabled:hover { background: var(--hover); color: var(--text) }
button[aria-pressed=true], .active, .primary { color: var(--accent); background: var(--wash) }
select { background: var(--paper); color: var(--text); border: 1px solid var(--edge); max-width: 100%; min-width: 0 }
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
@container (max-width: 42rem) { .source, .route .split { display: none } }
@container (max-width: 23rem) {
  .bar, .paging { gap: var(--space-half); padding-inline: var(--space-1) }
  button { padding-inline: var(--space-1) }
  button[aria-pressed] svg { display: none }
}
@media (pointer: coarse) {
  button, select { min-height: 44px }
  button { min-width: 44px }
}
</style>
