<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { ChevronDown, ChevronRight, Database, Eye, RefreshCw, Search, Table2, X, Star, History, Braces, Workflow } from '@lucide/vue'
import { readCatalog, readObject, type DbEntry, type DbObject, type Page, type Profile } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import type { DbStructure } from './objectTypes'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import ContentLoading from '../workspace/ContentLoading.vue'

const props = defineProps<{ profile: Profile; phone: boolean; schema?: string }>()
const { open, openDiagram, openCatalog, scope, selection, checkAccess, recent, favorite, sameObject } = useDatabaseWorkspace()
const connection = { id: props.profile.id, revision: props.profile.revision, projectId: scope(props.profile) }
const column = ref('')
const kind = ref('')
const shortcuts = ref<'favorites' | 'recent'>()
const favorites = computed(() => (props.profile.favorites ?? []).filter(t => t.schema === props.schema))
const history = computed(() => recent.value.filter(t => t.id === connection.id && t.schema === props.schema))
const saved = (item: DbEntry) => favorites.value.some(t => sameObject(t, target(item)))
const marking = ref(false)
const markError = ref('')
const controller = new AbortController()
async function mark(item: DbEntry) {
  marking.value = true
  markError.value = ''
  try {
    await favorite(target(item), !saved(item), controller.signal)
  } catch (reason) {
    if (controller.signal.aborted) return
    markError.value = (reason as Error).message
    checkAccess(connection, reason)
  } finally {
    marking.value = false
  }
}
const schemas = ref<string[]>([])
const objects = ref<DbEntry[]>([])
const expanded = ref(new Set<string>())
let submitted: { search?: string; column?: string; type?: string } = {}
const loading = ref(false)
const error = ref('')
const next = ref<number | null>(null)
const search = ref('')
const internal = ref(false)
const searching = ref(false)
const empty = computed(() => !objects.value.length && !schemas.value.length)
const title = props.schema === undefined ? 'Esquemas' : 'Tabelas e views'
let query: AbortController | undefined

async function list(offset = 0) {
  query?.abort()
  const controller = query = new AbortController()
  const { signal } = controller
  loading.value = true
  error.value = ''
  if (!offset) {
    submitted = { search: search.value.trim() || undefined, column: column.value.trim() || undefined, type: kind.value || undefined }
    objects.value = []
    schemas.value = []
    next.value = null
    closeDetails()
  }
  const input = { offset, ...submitted }
  try {
    if (props.schema === undefined) {
      const page = await readCatalog<Page<string>>(connection, 'schemas', { ...input, internal: internal.value }, signal)
      if (signal.aborted) return
      schemas.value.push(...page.items)
      next.value = page.nextOffset
    } else {
      const page = await readCatalog<Page<DbEntry>>(connection, 'objects', { ...input, schema: props.schema }, signal)
      if (signal.aborted) return
      objects.value.push(...page.items)
      next.value = page.nextOffset
    }
  } catch (reason) {
    if (!signal.aborted) {
      error.value = (reason as Error).message
      checkAccess(connection, reason)
    }
  } finally {
    if (!signal.aborted) loading.value = false
  }
}
function toggleSearch() {
  searching.value = !searching.value
  if (!searching.value) {
    search.value = ''
    column.value = kind.value = ''
    internal.value = false
    void list()
  }
}
function toggle(schema: string) {
  if (expanded.value.has(schema)) expanded.value.delete(schema)
  else expanded.value.add(schema)
}
function target(entry: DbEntry): DbObject {
  return { ...connection, schema: props.schema!, object: entry.name, type: entry.type }
}
function select(entry: DbEntry) {
  selection.value = target(entry)
  if (props.phone) open(target(entry))
}
const picked = computed(() => {
  const t = selection.value
  return t?.id === connection.id && t.schema === props.schema ? t.object : ''
})
const details = shallowRef<DbStructure>()
const inspecting = ref('')
const detailError = ref('')
let description: AbortController | undefined
function closeDetails() {
  description?.abort()
  inspecting.value = ''
  detailError.value = ''
  details.value = undefined
}
async function inspect(entry: DbEntry) {
  const collapse = inspecting.value === entry.name && !detailError.value
  closeDetails()
  if (collapse) return
  inspecting.value = entry.name
  const controller = description = new AbortController()
  try {
    const response = await readObject<DbStructure>(target(entry), 'structure', {}, controller.signal)
    if (!controller.signal.aborted) details.value = response
  } catch (reason) {
    if (!controller.signal.aborted) {
      detailError.value = (reason as Error).message
      checkAccess(connection, reason)
    }
  }
}

onMounted(() => {
  if (!props.schema && props.profile.database) expanded.value.add(props.profile.database)
  void list()
})
onBeforeUnmount(() => {
  controller.abort()
  query?.abort()
  description?.abort()
})
</script>

<template>
  <div class="branch" :class="{ nested: schema !== undefined }">
    <EditorCommandBar class="branch-tools">
      <span>{{ title }}</span>
      <template v-if="schema !== undefined">
        <button v-if="profile.metadata?.store" class="icon" aria-label="Favoritos" :class="{ active: shortcuts === 'favorites' }"
          :aria-expanded="shortcuts === 'favorites'" @click="shortcuts = shortcuts === 'favorites' ? undefined : 'favorites'"><Star :size="14" /></button>
        <button class="icon" aria-label="Recentes" :class="{ active: shortcuts === 'recent' }"
          :aria-expanded="shortcuts === 'recent'" @click="shortcuts = shortcuts === 'recent' ? undefined : 'recent'"><History :size="14" /></button>
        <button class="icon" aria-label="Rotinas e eventos" @click="openCatalog({ ...connection, schema })"><Braces :size="15" /></button>
        <button class="icon" aria-label="Diagrama do esquema" @click="openDiagram({ ...connection, schema })"><Workflow :size="15" /></button>
      </template>
      <button class="icon" :class="{ active: searching }" :aria-label="'Pesquisar ' + title.toLowerCase()" :aria-expanded="searching" @click="toggleSearch">
        <component :is="searching ? X : Search" :size="14" />
      </button>
      <button class="icon" :aria-label="'Atualizar ' + title.toLowerCase()" @click="list()"><RefreshCw :size="14" /></button>
    </EditorCommandBar>
    <div v-if="shortcuts && schema !== undefined" class="shortcuts">
      <strong>{{ shortcuts === 'favorites' ? 'Favoritos' : 'Recentes' }}</strong>
      <div v-for="t in shortcuts === 'favorites' ? favorites : history" :key="t.object" class="leaf">
        <button class="node" @click="open({ ...connection, ...t })">
          <component :is="t.type === 'table' ? Table2 : Eye" :size="14" /><bdi>{{ t.object }}</bdi>
        </button>
        <button v-if="shortcuts === 'favorites'" class="icon" :aria-label="'Remover dos favoritos ' + t.object"
          :disabled="marking" @click="mark({ name: t.object, type: t.type })"><X :size="14" /></button>
      </div>
      <p v-if="!(shortcuts === 'favorites' ? favorites : history).length">Nenhum neste esquema.</p>
    </div>
    <p v-if="markError" role="alert">{{ markError }}</p>
    <form v-if="searching" @submit.prevent="list()">
      <div class="find">
        <input v-model="search" type="search" :aria-label="'Nome em ' + title" placeholder="Nome…" maxlength="128" />
        <button class="icon" aria-label="Buscar por nome"><Search :size="14" /></button>
      </div>
      <div v-if="schema !== undefined" class="find">
        <input v-model="column" type="search" aria-label="Coluna no esquema" placeholder="Coluna…" maxlength="128" />
        <select v-model="kind" aria-label="Tipo de objeto" @change="list()">
          <option value="">Todos</option><option value="table">Tabelas</option><option value="view">Views</option>
        </select>
      </div>
      <label v-if="schema === undefined"><input v-model="internal" type="checkbox" @change="list()" /> Incluir internos</label>
    </form>
    <template v-for="name in schemas" :key="name">
      <button class="node" :aria-expanded="expanded.has(name)" :title="name" @click="toggle(name)">
        <component :is="expanded.has(name) ? ChevronDown : ChevronRight" :size="14" />
        <Database :size="15" /><bdi>{{ name }}</bdi>
      </button>
      <DatabaseTree v-if="expanded.has(name)" :profile="profile" :phone="phone" :schema="name" />
    </template>
    <template v-for="entry in objects" :key="entry.name">
      <div class="leaf" :class="{ picked: picked === entry.name }">
        <button class="icon" :aria-expanded="inspecting === entry.name" :aria-label="'Detalhes de ' + entry.name" @click="inspect(entry)">
          <component :is="inspecting === entry.name ? ChevronDown : ChevronRight" :size="14" />
        </button>
        <button class="node" :title="entry.name" :aria-label="(entry.type === 'table' ? 'Tabela ' : 'View ') + entry.name"
          @click="select(entry)" @dblclick="open(target(entry))" @keydown.enter.prevent="open(target(entry))">
          <component :is="entry.type === 'table' ? Table2 : Eye" :size="15" /><bdi>{{ entry.name }}</bdi>
          <small v-if="entry.type === 'view'">view</small>
        </button>
        <button v-if="profile.metadata?.store" class="icon star" :aria-pressed="saved(entry)"
          :aria-label="(saved(entry) ? 'Desfavoritar ' : 'Favoritar ') + entry.name" :disabled="marking" @click="mark(entry)">
          <Star :size="14" :fill="saved(entry) ? 'currentColor' : 'none'" />
        </button>
      </div>
      <div v-if="inspecting === entry.name" class="detail">
        <div v-if="detailError" role="alert">{{ detailError }} <button @click="inspect(entry)">Tentar novamente</button></div>
        <ContentLoading v-else-if="!details" label="Carregando…" />
        <template v-else>
          <button class="inspect" @click="open(target(entry))">Abrir {{ entry.name }}</button>
          <strong>Colunas</strong>
          <div v-for="col in details.columns" :key="col.name">
            <bdi>{{ col.name }}</bdi> <small>{{ col.type }}</small>
          </div>
          <strong>Índices e chaves</strong>
          <div v-for="idx in details.indexes" :key="idx.name">{{ idx.primary ? 'PK' : idx.name }} ({{ idx.columns.join(', ') }})</div>
          <div v-for="fk in details.foreignKeys" :key="fk.name">FK {{ fk.columns.join(', ') }} → {{ fk.schema }}.{{ fk.table }}</div>
          <span v-if="!details.indexes.length && !details.foreignKeys.length">Nenhum visível</span>
        </template>
      </div>
    </template>
    <ContentLoading v-if="loading" label="Carregando…" />
    <div v-else-if="error" role="alert">{{ error }} <button @click="list(next ?? 0)">Tentar novamente</button></div>
    <p v-else-if="empty">{{ search || column || kind ? 'Nenhum resultado.' : 'Nenhum objeto visível.' }}</p>
    <button v-else-if="next !== null" class="inspect" @click="list(next)">Carregar mais</button>
  </div>
</template>

<style scoped>
.branch { margin-left: var(--space-1); font-size: var(--font-size-xs) }
.nested { margin-left: var(--space-2-5); padding-left: var(--space-1); border-left: 1px solid var(--line) }
.branch-tools, .node, .leaf, .find, label { display: flex; gap: var(--space-1); align-items: center; min-width: 0 }
.branch-tools { color: var(--muted); flex-wrap: wrap; font-size: var(--font-size-2xs); margin-top: var(--space-1) }
.branch-tools span { margin-right: auto; font-weight: 600 }
.node { flex: 1; text-align: left; min-height: var(--control-sm); width: 100%; padding: var(--space-1) }
.node bdi { overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
.node small { color: var(--muted); margin-left: auto }
.leaf { border-radius: var(--radius-sm) }
.leaf.picked { background: var(--wash); color: var(--accent) }
.node:hover { background: var(--hover) }
.shortcuts { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-sm); padding: var(--space-1-5) }
.shortcuts strong { font-size: var(--font-size-2xs); color: var(--sub) }
.star { color: var(--muted); opacity: .55 }
.star[aria-pressed=true], .leaf:hover .star, .star:focus-visible { color: var(--accent); opacity: 1 }
.find { margin-bottom: var(--space-1) }
.find select { max-width: 46%; color: var(--text); background: var(--field); border: 1px solid var(--edge); padding: var(--space-1); border-radius: var(--radius-sm) }
.find input { background: var(--field); padding: var(--space-1-5); border-radius: var(--radius-sm); border: 1px solid var(--edge); min-width: 0; flex: 1 }
label { margin-block: var(--space-1-5) }
label input { width: auto; min-height: auto; accent-color: var(--primary) }
.detail { margin-left: var(--space-3); padding: var(--space-1) var(--space-2); color: var(--sub); border-left: 1px solid var(--line); overflow-wrap: anywhere }
.detail strong { display: block; margin-block: var(--space-1); color: var(--muted); font-size: var(--font-size-2xs) }
.detail small { color: var(--muted); font-size: inherit }
p, [role="alert"] { padding: var(--space-2); color: var(--muted); overflow-wrap: anywhere }
[role="alert"] { color: var(--red) }
[role="alert"] button, .inspect { color: var(--accent); padding-block: var(--space-2); overflow-wrap: anywhere; text-align: left }
@media (pointer: coarse) {
  .node, .icon, .inspect, label { min-height: 44px }
  .icon { min-width: 38px }
}
</style>
