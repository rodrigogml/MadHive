<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, ref, shallowRef, watch } from 'vue'
import { ArrowDown, ArrowUp, ChevronDown, Clock3, FileCog, PanelsTopLeft } from '@lucide/vue'
import type { DocumentTarget } from '../documents/documentFormats'
import type { DocumentComparison } from '../documents/useDocumentWindows'
import EditorCommandBar from '../documents/EditorCommandBar.vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import { gitLocal, gitQuery, type GitComparison, type GitFile, type GitStatus, type GitResult } from './gitApi'
import { useGitWorkspace, type FileHistory } from './gitWorkspace'
import GitMaintenance from './GitMaintenance.vue'
import GitCommit from './GitCommit.vue'
import GitConflicts from './GitConflicts.vue'
import GitSync from './GitSync.vue'
import type { GitPanelContext, HistorySelection, Pair, Revision } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitChanges from './GitChanges.vue'
import GitHistory from './GitHistory.vue'
import GitReferences from './GitReferences.vue'
import './gitPanel.css'

const props = defineProps<{
  active: boolean
  projectId?: string
  projectName?: string
  dirtyPaths: readonly string[]
  openComparison: (request: GitComparison, signal: AbortSignal) => Promise<void>
}>()
const emit = defineEmits<{ count: [value?: number]; openDocument: [target: DocumentTarget]; openConflict: [comparison: DocumentComparison] }>()
const Refresh = iconFor('refresh')
const GitRecovery = defineAsyncComponent(() => import('./GitRecovery.vue'))
const GitShelves = defineAsyncComponent(() => import('./GitShelves.vue'))
const GitPortfolio = defineAsyncComponent(() => import('./GitPortfolio.vue'))
const GitTasks = defineAsyncComponent(() => import('./GitTasks.vue'))
const GitLargeFiles = defineAsyncComponent(() => import('./GitLargeFiles.vue'))
const GitWorktrees = defineAsyncComponent(() => import('./GitWorktrees.vue'))
const extra = ref<{
  page: 'recovery' | 'shelves' | 'portfolio' | 'tasks' | 'large' | 'worktrees'
  commit?: string; path?: string; task?: string; branch?: string
}>()
const Branch = iconFor('project-git')
const Folder = iconFor('folder')
const rootInput = ref<HTMLInputElement>()
const enteringRoot = ref(false)
const rootPath = ref('')
const panel = ref<HTMLElement>()
const maintenance = ref<InstanceType<typeof GitMaintenance>>()
const local = useGitWorkspace()
const history = ref<InstanceType<typeof GitHistory>>()
const references = ref<InstanceType<typeof GitReferences>>()
const sync = ref<InstanceType<typeof GitSync>>()
const lastFetch = ref('')
const status = shallowRef<GitStatus>()
const { run, loading, error, cancel } = useGitRequest()
const { run: read, loading: comparing, error: comparisonError, cancel: cancelRead } = useGitRequest()
const notice = ref('')
const ignored = ref(false)
const tree = ref(false)
const tabs = { changes: 'Alterações', history: 'Histórico', refs: 'Referências', sync: 'Remotos' }
type Tab = keyof typeof tabs
const tab = ref<Tab>('changes')
let stale = true
let batchChanged = false
let selectedRoot: string | undefined
const storageKey = computed(() => 'madhive.git.root.' + props.projectId)
const branch = computed(() => status.value?.branch ?? (status.value?.head ? 'HEAD · ' + status.value.head.slice(0, 8) : 'Sem branch'))

const repo = computed<GitPanelContext | undefined>(() => {
  const current = status.value
  if (!props.projectId || !current) return
  const prefix = current.root ? current.root + '/' : ''
  const children = current.roots.filter(root => root && root !== current.root && root.startsWith(prefix))
  const dirty = props.dirtyPaths.filter(path => path.startsWith(prefix) && !children.some(root => path.startsWith(root + '/')))
  return {
    project: props.projectId, status: current, tree: tree.value,
    dirty: new Set(dirty.map(path => path.slice(prefix.length))),
    busy: local.busy.value || loading.value,
    run: (action, data) => change(current, action, data),
    runAt, switchRoot,
    changes: () => choose('changes'),
    tasks: () => showExtra({ page: 'tasks' }),
    largeFiles: () => showExtra({ page: 'large' }),
    worktrees: (task, branch) => showExtra({ page: 'worktrees', task, branch }),
    query: (action, data, signal) => gitLocal(props.projectId!, action, current.root, current.version, data, signal),
    manageFile: (file, action) => maintenance.value?.show(action, file.path),
    compare, copy, inspect, selectBase,
    recover: commit => showExtra({ page: 'recovery', commit }),
    shelves: (path, commit) => showExtra({ page: 'shelves', path, commit }),
    openConflict: comparison => emit('openConflict', comparison),
    open(path) {
      const full = prefix + path
      const start = full.lastIndexOf('/') + 1
      emit('openDocument', { path: start ? full.slice(0, start - 1) : '', name: full.slice(start) })
    },
  }
})

// A lista do lote mantém a posição e o resultado por raiz. O cabeçalho é relido ao sair da lista.
async function runAt<T>(root: string, version: string, action: string, data?: Record<string, unknown>) {
  if (!props.projectId || extra.value?.page !== 'portfolio' || !props.active) {
    throw new Error('Volte à lista de repositórios para retomar este lote.')
  }
  batchChanged = true
  try {
    return await local.execute<T>(props.projectId, root, version, action, data)
  } finally {
    if (extra.value?.page !== 'portfolio') void refresh()
  }
}

async function change<T>(current: GitStatus, action: string, data?: Record<string, unknown>): Promise<T> {
  if (!props.projectId || loading.value || current !== status.value) {
    throw new Error('O repositório mudou. Confira a seleção novamente.')
  }
  const result = await local.execute<T>(props.projectId, current.root, current.version, action, data)
  await refresh(action.startsWith('remote-') || action === 'integrate' && !(result as { conflicts?: boolean }).conflicts
    ? '' : (result as GitResult).message)
  if ((result as { conflicts?: boolean }).conflicts) choose('changes')
  return result
}

async function refresh(feedback = '', target?: FileHistory) {
  const project = props.projectId
  batchChanged = false
  stale = true
  if (!project || !props.active) return
  stale = false
  if (panel.value?.contains(document.activeElement)) panel.value.focus({ preventScroll: true })
  cancelRead()
  notice.value = ''
  const folder = target && (target.folder ? target.path : target.path.split('/').slice(0, -1).join('/'))
  await run(signal => gitQuery(project, 'status', { root: selectedRoot, ignored: ignored.value, folder }, signal), result => {
    selectedRoot = result.root
    try { localStorage.setItem(storageKey.value, result.root) } catch { /* Seleção apenas nesta sessão. */ }
    status.value = result
    notice.value = feedback
    const paths = new Set(result.changes.filter(file => file.x !== '!').map(file => file.path))
    emit('count', result.truncated ? undefined : paths.size)
    if (result.bare && tab.value === 'changes') tab.value = 'history'
    if (target) {
      const { folder, path, ...options } = target
      const relative = result.root ? path.slice(result.root.length + 1) : path
      void nextTick(() => {
        if (status.value !== result || !props.active) return
        inspect({ mode: 'local', path: relative || undefined, follow: !folder, ...options })
      })
    }
  })
}

function switchRoot(root?: string) {
  if (local.busy.value) return
  loadRoot(root)
}

function loadRoot(root?: string) {
  extra.value = undefined
  selectedRoot = root
  lastFetch.value = ''
  enteringRoot.value = false
  ignored.value = false
  tab.value = 'changes'
  emit('count')
  status.value = undefined
  refresh()
}

function toggleRootInput() {
  enteringRoot.value = !enteringRoot.value
  if (!enteringRoot.value) return
  rootPath.value = selectedRoot || ''
  void nextTick(() => { rootInput.value?.focus(); rootInput.value?.select() })
}

function showExtra(view?: typeof extra.value) {
  cancelRead()
  extra.value = view
  if (batchChanged && !local.busy.value) void refresh()
  void nextTick(() => panel.value?.querySelector<HTMLElement>(view ? '.git-extra' : '[data-tab="' + tab.value + '"]')?.focus({ preventScroll: true }))
}

function choose(next: Tab) {
  cancelRead()
  extra.value = undefined
  tab.value = next
  if (batchChanged && !local.busy.value) void refresh()
  panel.value?.querySelector<HTMLButtonElement>('[data-tab="' + next + '"]')?.focus({ preventScroll: true })
}

function inspect(selection: HistorySelection) {
  choose('history')
  history.value?.inspect(selection)
}

function publish(hash: string) {
  choose('sync')
  void nextTick(() => sync.value?.afterCommit(hash))
}

function selectBase(base: Revision, target?: Revision) {
  choose('refs')
  void nextTick(() => references.value?.selectBase(base, target))
}

function compare(file: GitFile, versions: Pair) {
  if (!status.value || comparing.value) return
  const request: GitComparison = { root: status.value.root, path: file.path, oldPath: file.oldPath, ...versions }
  const item = status.value.changes.find(item => item.path === file.path)
  if (item && status.value.version && !item.conflict && !item.mode && !file.oldPath) {
    if (versions.to === 'index' && versions.from === (status.value.head ?? 'empty')) {
      request.preparation = { source: 'staged', version: status.value.version }
    } else if (versions.to === 'disk' && (versions.from === 'index' || (versions.from === 'empty' && item.x === '?'))) {
      request.preparation = { source: 'disk', version: status.value.version }
    }
  }
  void read(signal => props.openComparison(request, signal), () => {})
}

async function copy(value: string, confirmation: string) {
  try {
    if (navigator.clipboard) await navigator.clipboard.writeText(value)
    else {
      const previous = document.activeElement
      const input = document.createElement('textarea')
      input.value = value
      input.style.position = 'fixed'
      input.style.opacity = '0'
      panel.value?.append(input)
      try {
        input.select()
        if (!document.execCommand('copy')) throw new Error()
      } finally {
        if (previous instanceof HTMLElement) previous.focus({ preventScroll: true })
        input.remove()
      }
    }
    notice.value = confirmation
  } catch {
    notice.value = 'Não foi possível copiar automaticamente. Selecione o texto para copiar.'
  }
}

function goBack() {
  if (enteringRoot.value) {
    panel.value?.focus({ preventScroll: true })
    enteringRoot.value = false
    return true
  }
  if (comparing.value || comparisonError.value) {
    cancelRead()
    return true
  }
  if (extra.value) {
    showExtra()
    return true
  }
  if (tab.value === 'refs' && references.value?.goBack()) return true
  if (tab.value === 'sync' && sync.value?.goBack()) return true
  if (tab.value === 'history' && history.value?.goBack()) return true
  if (tab.value === 'changes') return false
  choose('changes')
  return true
}

function escape(event: KeyboardEvent) {
  if (event.defaultPrevented || !goBack()) return
  event.preventDefault()
  event.stopPropagation()
}

watch(() => props.projectId, () => {
  cancel()
  cancelRead()
  selectedRoot = undefined
  try { selectedRoot = localStorage.getItem(storageKey.value) ?? undefined } catch { /* Sem preferência local. */ }
  loadRoot(selectedRoot)
}, { immediate: true })
watch(() => props.active, active => {
  if (!active) {
    if (loading.value || error.value) stale = true
    cancel()
    cancelRead()
    notice.value = ''
  } else if (stale || !status.value) refresh()
})

function investigate(target: FileHistory) {
  if (local.busy.value) return
  enteringRoot.value = false
  selectedRoot = undefined
  extra.value = undefined
  status.value = undefined
  lastFetch.value = ''
  ignored.value = false
  tab.value = 'changes'
  emit('count')
  void refresh('', target)
}
defineExpose({ refresh, goBack, investigate })
</script>

<template>
  <div ref="panel" class="git-panel" tabindex="-1" @keydown.esc="escape">
    <p v-if="!projectId" class="git-note">Selecione um projeto para consultar o Git.</p>
    <EditorCommandBar v-else class="git-body">
      <ContentLoading v-if="loading" label="Consultando o Git…" />
      <div v-else-if="error" class="git-note">
        <p role="alert">{{ error }}</p>
        <button type="button" class="git-action" @click="refresh()">Tentar novamente</button>
        <button v-if="error.includes('Não há repositório')" type="button" class="git-action"
          @click="maintenance?.show('init', selectedRoot ?? '')">Inicializar repositório</button>
        <button type="button" class="git-action" @click="maintenance?.show('clone', selectedRoot ?? '')">Clonar repositório</button>
        <button v-if="selectedRoot !== undefined" type="button" class="git-action" @click="switchRoot()">Localizar repositórios</button>
        <button type="button" class="git-action" :aria-expanded="enteringRoot" @click="toggleRootInput">Informar caminho</button>
      </div>
      <form v-if="enteringRoot && !loading" class="git-root-form" @submit.prevent="switchRoot(rootPath.replaceAll('\\', '/'))">
        <label>Caminho do repositório no projeto
          <input ref="rootInput" v-model="rootPath" type="text" placeholder="pasta/repositório" maxlength="4096" />
        </label>
        <div class="git-line">
          <button type="submit" class="git-action">Abrir</button>
          <button type="button" class="git-action" @click="goBack">Cancelar</button>
        </div>
      </form>
      <template v-if="repo && status">
        <header v-show="!error && !loading" class="git-header">
          <div class="git-line project">
            <button type="button" class="git-icon" aria-label="Repositórios do projeto"
              :aria-pressed="extra?.page === 'portfolio'" @click="showExtra(extra?.page === 'portfolio' ? undefined : { page: 'portfolio' })">
              <PanelsTopLeft :size="16" aria-hidden="true" />
            </button>
            <button type="button" class="git-icon" aria-label="Informar caminho do repositório" :aria-expanded="enteringRoot"
              :disabled="local.busy.value" @click="toggleRootInput"><Folder :size="16" aria-hidden="true" /></button>
            <select v-if="status.roots.length > 1" :value="status.root" aria-label="Repositório" :disabled="local.busy.value"
              @change="switchRoot(($event.target as HTMLSelectElement).value)">
              <option v-for="root in status.roots" :key="root" :value="root">{{ root || projectName || 'Raiz do projeto' }}</option>
            </select>
            <span v-else :title="status.root || projectName">{{ status.root || projectName || 'Raiz do projeto' }}</span>
            <button v-if="!status.bare" type="button" class="git-icon" aria-label="Regras do .gitignore"
              @click="maintenance?.show('ignore', '')"><FileCog :size="16" aria-hidden="true" /></button>
            <button type="button" class="git-icon" aria-label="Atualizar estado local" @click="refresh()">
              <Refresh :size="16" aria-hidden="true" />
            </button>
          </div>
          <div class="git-line branch">
            <button type="button" :aria-label="'Consultar referências · ' + branch" @click="choose('refs')">
              <Branch :size="16" aria-hidden="true" /><span>{{ branch }}</span><ChevronDown :size="14" aria-hidden="true" />
            </button>
            <button v-if="status.ahead !== null" type="button" class="out"
              :aria-label="'A enviar · ' + status.ahead + ' · ' + status.push" @click="inspect({ mode: 'out' })">
              <ArrowUp :size="15" aria-hidden="true" />{{ status.ahead }}
            </button>
            <button v-if="status.behind !== null" type="button" class="in"
              :aria-label="'A receber · ' + status.behind + ' · ' + status.upstream" @click="inspect({ mode: 'in' })">
              <ArrowDown :size="15" aria-hidden="true" />{{ status.behind }}
            </button>
          </div>
          <nav class="git-tabs" aria-label="Consultas Git">
            <button v-for="(label, key) in tabs" :key="key" type="button" :data-tab="key"
              :aria-pressed="!extra && tab === key" @click="choose(key)">{{ label }}</button>
          </nav>
        </header>
        <div v-show="!error && !loading" :key="status.root" class="git-views">
          <div v-if="extra" class="git-extra" tabindex="-1">
            <GitRecovery v-if="extra.page === 'recovery'" :key="extra.commit" :commit="extra.commit"
              :repo="repo" :active="active && !loading && !error" @close="showExtra()" />
            <GitShelves v-else-if="extra.page === 'shelves'" :repo="repo" :active="active && !loading && !error" :path="extra.path"
              :revision="extra.commit" @close="showExtra()" />
            <GitPortfolio v-else-if="extra.page === 'portfolio'" :repo="repo" :active="active && !loading && !error" @close="showExtra()" />
            <GitTasks v-else-if="extra.page === 'tasks'" :repo="repo" :active="active && !loading && !error" @close="showExtra()" />
            <GitLargeFiles v-else-if="extra.page === 'large'" :repo="repo" :active="active && !loading && !error" @close="showExtra()" />
            <GitWorktrees v-else :repo="repo" :active="active && !loading && !error" :task="extra.task" :branch="extra.branch" @close="showExtra()" />
          </div>
          <div v-show="!extra && tab === 'changes'" class="git-working">
            <GitConflicts v-if="!status.bare" :repo="repo" :active="active && !extra && tab === 'changes' && !loading && !error" />
            <GitCommit v-if="!status.bare && !status.operation" :repo="repo" :active="active && !extra && tab === 'changes' && !loading && !error" @publish="publish" />
            <GitChanges v-model:tree="tree" :repo="repo" :ignored="ignored" @ignored="ignored = $event; refresh()" />
          </div>
          <GitHistory v-show="!extra && tab === 'history'" ref="history" :repo="repo"
            :active="active && !extra && tab === 'history' && !loading && !error" />
          <GitReferences v-show="!extra && tab === 'refs'" ref="references" :repo="repo"
            :active="active && !extra && tab === 'refs' && !loading && !error" />
          <GitSync v-show="!extra && tab === 'sync'" ref="sync" :repo="repo" :active="active && !extra && tab === 'sync' && !error"
            @clone="maintenance?.show('clone', '')" @fetched="lastFetch = $event" />
        </div>
        <footer v-show="!error && !loading" class="git-footer">
          <p v-if="status.shallow">Histórico parcial</p>
          <p v-if="!status.head">Sem primeiro commit</p>
          <p v-else-if="!status.branch">HEAD destacado</p>
          <p v-if="!status.remote">Sem remoto</p>
          <template v-else>
            <p v-if="status.branch && status.head && !status.upstream">Sem branch de acompanhamento</p>
            <p v-if="status.branch && status.head && !status.push">Destino de envio indefinido</p>
            <p v-if="status.push && status.push !== status.upstream">↑ {{ status.push }}</p>
            <p v-if="status.upstream">{{ status.push === status.upstream ? '↕' : '↓' }} {{ status.upstream }}</p>
            <p v-if="(status.push && status.ahead === null) || (status.upstream && status.behind === null)">Referência indisponível</p>
            <p><Clock3 :size="13" aria-hidden="true" /> {{ lastFetch || 'Última busca desconhecida' }}</p>
          </template>
        </footer>
      </template>
      <ContentLoading v-if="comparing" label="Abrindo no MadEditor…" overlay />
      <FloatingNotice v-if="active" :message="comparisonError || notice" :error="!!comparisonError"
        @dismiss="comparisonError ? cancelRead() : notice = ''" />
    </EditorCommandBar>
    <GitMaintenance v-if="projectId" ref="maintenance" :repo="repo" :project-id="projectId" @created="switchRoot" />
  </div>
</template>
