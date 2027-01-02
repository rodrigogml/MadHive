<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { Bookmark, Check, Download, FolderOpen, ListChecks, RefreshCw, Search, Trash2, X, GitCompareArrows } from '@lucide/vue'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { readCatalog, type DbEntry, type DbSchema, type Page, type Profile } from './databaseApi'
import { useDatabaseWorkspace } from './databaseWorkspace'
import RelationDiagram from './diagram/RelationDiagram.vue'
import { diagramKey, qualified, type DiagramTable, type DiagramLayout } from './diagram/model'
import { exportMermaid } from './diagram/mermaid'
import {
  inspect, identity, neighbors, differences, metadata, type Observation, type DiagramView,
  type Scope, type Identity, type Snapshot, type Restore,
} from './diagramData'

const props = defineProps<{ target: DbSchema & { focus?: string }; permissions?: Profile['metadata'] }>()
const { open, checkAccess } = useDatabaseWorkspace()
const target = props.target
const schema = target.schema
const tables = shallowRef<DiagramTable[]>([])
const layout = ref<DiagramLayout>({})
const version = ref('')
const warnings = ref<string[]>([])
const message = ref('')
const failure = ref('')
const busy = ref('')
const scope = ref<Scope>('selection')
const scopeNames = { selection: 'Seleção', neighbors: 'Entorno', schema: 'Esquema' }
const section = ref<'select' | 'save' | 'views' | 'compare' | 'export'>()
const viewName = ref('')
const views = ref<DiagramView[]>([])
const removing = ref('')
const baseline = shallowRef<Snapshot>()
const changes = computed(() => baseline.value ? differences(baseline.value, tables.value) : [])
const search = ref('')
const entries = shallowRef<DbEntry[]>([])
const next = ref<number | null>(null)
const chosen = ref(new Map<string, Identity>())
const selection = computed(() => tables.value.map(identity))
const isSelected = (name: string) => chosen.value.has(diagramKey({ schema, name }))

let request: AbortController | undefined
async function run(label: string, task: (signal: AbortSignal) => Promise<void>) {
  if (busy.value) return
  request = new AbortController()
  const { signal } = request
  busy.value = label
  message.value = failure.value = ''
  try {
    await task(signal)
  } catch (error) {
    if (signal.aborted) return
    failure.value = (error as Error).message
    checkAccess(target, error)
  } finally {
    busy.value = ''
  }
}
onBeforeUnmount(() => request?.abort())

function render(data: Observation, mode: Scope, arrangement = layout.value) {
  const visible = new Set(data.items.map(diagramKey))
  layout.value = { ...arrangement, positions: arrangement.positions?.filter(p => visible.has(diagramKey(p))) }
  tables.value = data.items
  scope.value = mode
  warnings.value = [...new Set(data.warnings)]
  version.value = data.version
  section.value = undefined
}

async function extend(table: DiagramTable, data: Observation, signal: AbortSignal, initial = false) {
  const more = neighbors(table, data.items)
  const limit = Math.min(initial ? 24 : 100, 1000 - data.items.length)
  const batch = more.slice(0, limit)
  if (!batch.length) {
    if (!initial) message.value = more.length ? 'Limite de 1.000 objetos. Reduza a seleção.' : 'Todos os vizinhos visíveis já estão no diagrama.'
    return data
  }
  const added = await inspect(target, batch, signal)
  if (more.length > batch.length) message.value = 'Há outros vizinhos. Expanda a tabela novamente para incluí-los.'
  return { ...data, items: [...data.items, ...added.items], warnings: [...data.warnings, ...added.warnings] }
}

function expand(table: DiagramTable) {
  void run('Buscando vizinhos…', async signal => {
    const data = await extend(table, { items: tables.value, version: version.value, warnings: warnings.value }, signal)
    render(data, 'selection')
  })
}

function hide(table: DiagramTable) {
  render({ items: tables.value.filter(t => diagramKey(table) !== diagramKey(t)), warnings: warnings.value, version: version.value }, 'selection')
  if (!tables.value.length) choose()
}

function draw(mode: Scope) {
  void run('Lendo estrutura…', async signal => {
    const selected = mode === 'schema' ? undefined : mode === 'neighbors' ? [{ schema, name: target.focus! }] : [...chosen.value.values()]
    let data = await inspect(target, selected, signal)
    if (mode === 'neighbors' && data.items[0]) data = await extend(data.items[0], data, signal, true)
    render(data, mode)
  })
}
function refresh() {
  void run('Conferindo estrutura…', async signal => {
    const data = await inspect(target, scope.value === 'schema' ? undefined : selection.value, signal)
    render(data, scope.value)
    if (baseline.value) section.value = 'compare'
  })
}

let term = ''
function list(offset = 0) {
  if (!offset) term = search.value.trim()
  void run('Listando objetos…', async signal => {
    const page = await readCatalog<Page<DbEntry>>(target, 'objects', { schema, search: term || undefined, offset }, signal)
    entries.value = offset ? [...entries.value, ...page.items] : page.items
    next.value = page.nextOffset
  })
}

function toggle(name: string) {
  const key = diagramKey({ schema, name })
  if (chosen.value.has(key)) chosen.value.delete(key)
  else chosen.value.set(key, { schema, name })
}
function choose() {
  chosen.value = new Map(selection.value.map(t => [diagramKey(t), t]))
  section.value = 'select'
  search.value = ''
  entries.value = []
  list()
}

function save() {
  void run('Guardando retrato…', async signal => {
    const { snapshot } = await metadata<{ snapshot: Snapshot }>(target, 'snapshot', {
      name: viewName.value.trim(), layout: layout.value, scope: scope.value, selection: selection.value,
    }, signal)
    baseline.value = snapshot
    render(snapshot, scope.value)
    message.value = 'Vista salva · ' + snapshot.name
    viewName.value = ''
  })
}
function library() {
  removing.value = ''
  section.value = 'views'
  views.value = []
  void run('Buscando vistas…', async signal => {
    views.value = (await metadata<{ views: DiagramView[] }>(target, 'views', {}, signal)).views
  })
}
function forget(id: string) {
  void run('Excluindo vista…', async signal => {
    await metadata(target, 'forget', { id }, signal)
    views.value = views.value.filter(v => v.id !== id)
    removing.value = ''
  })
}
function restore(id: string) {
  void run('Reabrindo e comparando…', async signal => {
    const saved = await metadata<Restore>(target, 'restore', { id }, signal)
    const data = saved.snapshot.scope === 'schema' ? await inspect(target, undefined, signal) : saved.current
    baseline.value = saved.snapshot
    render(data, saved.snapshot.scope, saved.layout)
    section.value = 'compare'
  })
}
function download() {
  void run('Preparando Mermaid…', async signal => {
    const current = await metadata<Observation>(target, 'export', { selection: selection.value }, signal)
    signal.throwIfAborted()
    const file = new Blob([exportMermaid(current.items)], { type: 'text/plain;charset=utf-8' })
    const a = document.createElement('a')
    a.download = schema.replace(/[^a-zA-Z0-9_-]/g, '_') + '.mmd'
    a.href = URL.createObjectURL(file)
    a.click()
    setTimeout(() => URL.revokeObjectURL(a.href), 30000)
    warnings.value = current.warnings
    section.value = undefined
  })
}
function openTable(table: DiagramTable) {
  open({ id: target.id, projectId: target.projectId, revision: target.revision, schema: table.schema, type: table.type, object: table.name })
}
function closeSection() {
  section.value = undefined
  failure.value = ''
}
onMounted(() => target.focus ? draw('neighbors') : choose())
</script>

<template>
  <div class="diagram">
    <EditorCommandBar class="toolbar">
      <button class="pick" :disabled="!!busy" aria-label="Escolher objetos" @click="choose">
        <ListChecks :size="16" /> {{ tables.length }} {{ tables.length === 1 ? 'objeto' : 'objetos' }}
      </button>
      <span class="context">{{ scopeNames[scope] }} <template v-if="version">· MySQL {{ version }}</template></span>
      <button class="icon" :disabled="!!busy || !tables.length" aria-label="Atualizar diagrama" @click="refresh"><RefreshCw :size="16" /></button>
      <button v-if="permissions?.store" class="icon" :disabled="!!busy" aria-label="Vistas salvas" @click="library"><FolderOpen :size="16" /></button>
      <button class="icon" :disabled="!!busy || !tables.length || !permissions?.store" aria-label="Salvar vista" @click="section = 'save'"><Bookmark :size="16" /></button>
      <button v-if="baseline" class="icon" :disabled="!!busy" aria-label="Comparar com retrato" @click="section = 'compare'"><GitCompareArrows :size="16" /></button>
      <button class="icon" :disabled="!!busy || !tables.length || !permissions?.export" aria-label="Exportar Mermaid" @click="section = 'export'"><Download :size="16" /></button>
    </EditorCommandBar>
    <div v-if="failure" class="notice error" role="alert">{{ failure }} <button @click="failure = ''">Dispensar</button></div>
    <div v-if="message" class="notice" role="status">{{ message }} <button @click="message = ''">Dispensar</button></div>
    <div v-if="warnings.length" class="notice" role="status">{{ warnings.join(' ') }}</div>
    <ContentLoading v-if="busy" :label="busy" />
    <section v-if="section && !busy" class="drawer" :class="{ full: !tables.length }">
      <button v-if="tables.length" class="icon close" aria-label="Fechar painel do diagrama" @click="closeSection"><X :size="16" /></button>
      <template v-if="section === 'select'">
        <h3>Objetos de <bdi>{{ schema }}</bdi></h3>
        <div class="controls">
          <button v-if="target.focus" class="action" @click="draw('neighbors')">Entorno de {{ target.focus }}</button>
          <button class="action" @click="draw('schema')">Esquema inteiro</button>
          <button class="action" :disabled="!chosen.size || chosen.size > 1000" @click="draw('selection')">Exibir seleção ({{ chosen.size }})</button>
          <button v-if="chosen.size" class="link" @click="chosen.clear()">Limpar</button>
        </div>
        <form class="controls" @submit.prevent="list()">
          <input v-model="search" type="search" aria-label="Objeto para o diagrama" maxlength="128" placeholder="Pesquisar tabela ou view…" />
          <button class="icon" aria-label="Pesquisar objetos"><Search :size="16" /></button>
        </form>
        <div class="choices">
          <label v-for="entry in entries" :key="entry.name">
            <input type="checkbox" :checked="isSelected(entry.name)" @change="toggle(entry.name)" />
            <bdi>{{ entry.name }}</bdi> <small v-if="entry.type === 'view'">view</small>
          </label>
          <template v-for="item in chosen.values()" :key="diagramKey(item)">
            <label v-if="item.schema !== schema"><input type="checkbox" checked @change="chosen.delete(diagramKey(item))" />{{ qualified(item) }}</label>
          </template>
        </div>
        <button v-if="next !== null" class="link" @click="list(next)">Carregar mais</button>
        <p v-if="!entries.length">Nenhum objeto visível.</p>
        <p>Para esquemas grandes, comece pela seleção ou pelo entorno de uma tabela. A leitura completa inclui até 1.000 objetos.</p>
      </template>
      <template v-if="section === 'save'">
        <h3>Salvar vista e retrato</h3>
        <p>Guarda uma nova leitura dos metadados e a disposição atual na sua conta. As linhas das tabelas ficam fora do retrato.</p>
        <form class="controls" @submit.prevent="save">
          <input v-model="viewName" aria-label="Nome da vista" maxlength="80" placeholder="Nome da vista" required />
          <button class="action" :disabled="!viewName.trim()"><Check :size="15" /> Salvar</button>
        </form>
      </template>
      <template v-if="section === 'views'">
        <h3>Vistas de {{ schema }}</h3>
        <p v-if="!views.length">Nenhuma vista salva neste esquema.</p>
        <div v-for="view in views" :key="view.id" class="view">
          <button class="link" @click="restore(view.id)">{{ view.name }}</button>
          <small>{{ view.created_at }}</small>
          <template v-if="removing === view.id">
            <button class="link error" @click="forget(view.id)">Excluir definitivamente</button>
            <button @click="removing = ''">Cancelar</button>
          </template>
          <button v-else class="icon" :aria-label="'Excluir vista ' + view.name" @click="removing = view.id"><Trash2 :size="15" /></button>
        </div>
      </template>
      <template v-if="section === 'compare' && baseline">
        <h3>{{ baseline.name }} · {{ changes.length }} {{ changes.length === 1 ? 'diferença' : 'diferenças' }}</h3>
        <p>{{ baseline.origin.name }} · {{ baseline.origin.host }}:{{ baseline.origin.port }} · MySQL {{ baseline.version }}
          · {{ new Date(baseline.observedAt).toLocaleString('pt-BR') }} · {{ scopeNames[baseline.scope] }} ({{ baseline.selection.length }})</p>
        <p v-if="baseline.warnings.length">Avisos do retrato · {{ baseline.warnings.join(' ') }}</p>
        <p v-if="!changes.length">Sem diferenças nos metadados visíveis.</p>
        <ul><li v-for="(change, i) in changes" :key="i">{{ change }}</li></ul>
        <button class="link" @click="closeSection">Ver diagrama atual</button>
      </template>
      <template v-if="section === 'export'">
        <h3>Exportar o recorte em Mermaid</h3>
        <p>O arquivo inclui as colunas dos objetos, mesmo as ocultas na tela. Usa tipos simplificados, normaliza nomes e omite posições e ações de integridade. Relações sem cardinalidade comprovada ficam em comentários.</p>
        <button class="action" @click="download">Baixar .mmd</button>
      </template>
    </section>
    <RelationDiagram v-if="tables.length" v-show="!busy && section !== 'select'" v-model:layout="layout"
      :tables="tables" @expand="expand" @open="openTable" @hide="hide" />
    <div v-else-if="!busy && !section" class="empty">Sem objetos visíveis. <button class="link" @click="choose">Escolher objetos</button></div>
  </div>
</template>

<style scoped>
.diagram { display: flex; min-width: 0; min-height: 0; flex: 1; flex-direction: column; font-size: var(--font-size-xs) }
.toolbar, .controls, .view, label, .pick { display: flex; align-items: center; gap: var(--space-1-5); flex-wrap: wrap }
.toolbar { padding: var(--space-1) var(--space-2); border-bottom: 1px solid var(--line); flex: none }
.pick { color: var(--accent); font-weight: 600; padding-inline: var(--space-1); min-height: var(--control-sm) }
.context { color: var(--muted); font-size: var(--font-size-2xs); margin-right: auto }
.drawer, .empty { padding: var(--space-3); background: var(--surface); overflow: auto; overflow-wrap: anywhere; border-bottom: 1px solid var(--line) }
.drawer:not(.full):not(:has(.choices)) { max-height: 48% }
.close { float: right }
.controls, .choices { margin-block: var(--space-2) }
.choices { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 13rem), 1fr)) }
label { padding: var(--space-1-5); flex-wrap: nowrap }
label:hover, .view:hover { background: var(--hover) }
.view .link:first-child { margin-right: auto }
input:not([type=checkbox]) { min-width: 6rem; flex: 1; padding: var(--space-2); color: var(--text); border: 1px solid var(--edge); background: var(--field); border-radius: var(--radius-sm) }
input[type=checkbox] { min-height: auto; accent-color: var(--primary); width: auto }
h3 { font-size: var(--font-size-sm); margin-bottom: var(--space-2) }
p, small { color: var(--sub); margin-bottom: var(--space-2) }
.link, .notice button { padding: var(--space-1-5); color: var(--accent); text-align: left; overflow-wrap: anywhere }
.notice { padding-inline: var(--space-3); color: var(--sub); max-height: 4rem; overflow: auto; background: var(--wash) }
.error { color: var(--red) }
button:disabled { opacity: .48 }
@container (width < 550px) { .context { display: none } .pick { margin-right: auto } }
@media (pointer: coarse) { button, label { min-height: 40px } .icon { width: 36px } }
</style>
