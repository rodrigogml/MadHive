<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { ChevronDown, Star } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { gitQuery, type GitCommit, type GitCommitPage, type GitHistoryMode, type GitHistorySearch } from './gitApi'
import { head, type GitPanelContext, type HistorySelection } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitCommitDetail from './GitCommitDetail.vue'
import GitActivityView from './GitActivity.vue'
import GitAuthorship from './GitAuthorship.vue'
import GitHistoryStash from './GitHistoryStash.vue'
import GitHistoryTools from './GitHistoryTools.vue'
import { historySettings, type GitActivity, type GitLines, type GitSearch } from './gitInvestigation'
import { saveReview } from './gitReview'

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const container = ref<HTMLElement>()
const detail = ref<InstanceType<typeof GitCommitDetail>[]>()
const tools = ref<InstanceType<typeof GitHistoryTools>>()
const { run, error, loading, cancel } = useGitRequest()
const commits = shallowRef<GitCommit[]>([])
const stashes = shallowRef<GitCommitPage>()
const activity = shallowRef<GitActivity>()
const lines = shallowRef<GitLines>()
const more = ref(false)
const selection = ref<GitSearch>({ mode: 'local', view: 'history' })
const hash = computed(() => selection.value.ref?.id || props.repo.status.head)
const key = 'madhive.git.history.' + JSON.stringify([props.repo.project, props.repo.status.root])
const settings = ref(historySettings(key))
const temporary = ref(false)
const favorites = computed(() => new Set(settings.value.favorites.map(item => item.hash)))
const trail = ref<GitSearch[]>([])
const opened = ref('')
const summary = computed(() => {
  const { path, follow, pattern, hash, q, author, changed, since, until, line, endLine, view } = selection.value
  return [
    view === 'selection' ? 'Histórico da seleção' : view === 'blame' ? 'Autoria' : view === 'activity' ? 'Atividade' : '',
    path, follow && 'Seguindo renomeações', pattern, hash, q, author, changed && '± ' + changed,
    since && 'Desde ' + since, until && 'Até ' + until,
    line && (endLine && line !== endLine ? 'Linhas ' + line + '–' + endLine : 'Linha ' + line),
  ].filter(Boolean).join(' · ')
})
const showStashes = computed(() => settings.value.layout.stashes && !props.repo.status.bare
  && selection.value.mode === 'local' && !selection.value.ref && !summary.value)
const refs = computed(() => {
  const groups = new Map<string, string[]>()
  if (props.repo.status.head) groups.set(props.repo.status.head, ['HEAD'])
  for (const item of props.repo.status.refs) {
    const names = groups.get(item.hash) ?? []
    names.push((item.type === 'tag' ? 'tag ' : '') + item.name)
    groups.set(item.hash, names)
  }
  return groups
})
const dates = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' })
const modes = computed(() => {
  const { ahead, behind } = props.repo.status
  const items: { mode: GitHistoryMode; label: string }[] = [{ mode: 'local', label: 'Locais' }]
  if (ahead !== null) items.push({ mode: 'out', label: 'A enviar ↑' + ahead })
  if (behind !== null) items.push({ mode: 'in', label: 'A receber ↓' + behind })
  return items
})
const direction = computed(() => {
  const status = props.repo.status
  if (selection.value.mode === 'local' || !status.head) return
  const outgoing = selection.value.mode === 'out'
  const other = outgoing ? status.push : status.upstream
  const hash = status.refs.find(item => item.type === 'remote' && item.name === other)?.hash
  if (!other || !hash) return
  const branch = { id: hash, label: other }
  const local = head(status)
  const flow = outgoing ? local.label + ' → ' + branch.label : branch.label + ' → ' + local.label
  return outgoing ? { base: branch, target: local, flow } : { base: local, target: branch, flow }
})
let stale = true

// O trilho de cada revisão continua nos respectivos pais, mesmo entre páginas do histórico.
const graph = computed(() => {
  const colors = ['var(--green)', 'var(--blue)', 'var(--purple)', 'var(--accent)']
  const nodes: (GitCommit & { stash?: number })[] = [...commits.value]
  // A pilha tem sua própria ordem. Cada entrada se liga só à base, sem expor commits internos do Git.
  stashes.value?.commits.forEach((item, stash) => {
    const base = nodes.findIndex(commit => commit.hash === item.parents[0])
    nodes.splice(Math.max(0, base), 0, { ...item, stash, parents: item.parents.slice(0, 1) })
  })
  const visible = new Set(commits.value.map(item => item.hash))
  let pending: string[] = []
  const position = (index: number) => 7 + Math.min(index, 3) * 9
  return nodes.map(commit => {
    const current = pending.indexOf(commit.hash)
    const lane = current < 0 ? pending.length : current
    const following = pending.filter(id => id !== commit.hash)
    const parents = commit.parents.filter(parent => visible.has(parent))
    following.splice(lane, 0, ...parents.filter(parent => !following.includes(parent)))
    const edges = pending.flatMap((hash, index) => hash === commit.hash
      ? [{ x: position(index), y: 0, end: position(index), depth: 50 }]
      : [{ x: position(index), y: 0, end: position(following.indexOf(hash)), depth: 100 }])
    for (const hash of parents) {
      edges.push({ x: position(lane), y: 50, end: position(following.indexOf(hash)), depth: 100 })
    }
    pending = following
    const id = commit.stash === undefined ? commit.hash : 'stash-' + commit.stash
    return { commit, id, edges, x: position(lane), color: colors[lane % colors.length] }
  })
})

function fetchPage(append = false, expand = false) {
  cancel()
  if (!append) {
    stale = !props.active
    opened.value = ''
    commits.value = []
    activity.value = undefined
    lines.value = undefined
    stashes.value = undefined
    more.value = false
    container.value?.scrollTo(0, 0)
  }
  if (!props.active) return
  const { view, path, line, endLine, mode, ref, author, q, follow, pattern, since, until, changed } = selection.value
  const filters: GitHistorySearch = { mode, ref: ref?.id, hash: selection.value.hash, q, author, path, follow, changed, pattern, since, until }
  if (view === 'activity') {
    void run(signal => props.repo.query<GitActivity>('investigation-activity', filters, signal), result => { activity.value = result })
    return
  }
  const offset = commits.value.length
  const target = { hash: hash.value, path, line, endLine, view }
  if (view === 'blame') {
    const previous = lines.value?.lines ?? []
    void run(signal => props.repo.query<GitLines>('investigation-lines', { ...target, offset: previous.length }, signal), result => {
      lines.value = { ...result, lines: [...previous, ...result.lines] }
      more.value = result.more
    })
    return
  }
  const input = { ...filters, root: props.repo.status.root, offset, stashes: showStashes.value || undefined }
  void run<GitCommitPage & { stashes?: GitCommitPage }>(signal => view === 'selection'
    ? props.repo.query<GitCommitPage>('investigation-lines', { ...target, offset }, signal)
    : gitQuery(props.repo.project, 'history', input, signal), page => {
    if (!append) stashes.value = page.stashes
    commits.value = [...commits.value, ...page.commits]
    more.value = page.more
    if (expand && commits.value[0]) openNode(commits.value[0].hash)
  })
}

function choose(next: GitSearch, remember = false, expand = false) {
  if (remember) trail.value = [...trail.value.slice(-9), selection.value]
  else trail.value = []
  selection.value = { ...next }
  fetchPage(false, expand)
}

function inspect(next: HistorySelection) {
  choose({ ...next, endLine: next.endLine ?? next.line, view: next.blame ? 'blame' : next.line ? 'selection' : 'history' })
}

function restore() {
  const previous = trail.value.pop()
  if (!previous) return
  selection.value = previous
  fetchPage()
}

function openNode(id: string) {
  opened.value = id
  void nextTick(() => focusNode(id))
}

function focusNode(id: string) {
  const node = container.value?.querySelector<HTMLButtonElement>('[data-hash="' + id + '"]')
  node?.scrollIntoView({ block: 'nearest' })
  node?.focus({ preventScroll: true })
}

function navigate(event: KeyboardEvent, id: string) {
  if (event.ctrlKey || event.shiftKey || event.altKey || event.metaKey) return
  const index = graph.value.findIndex(item => item.id === id)
  switch (event.key) {
    case 'ArrowUp': focusNode(graph.value[Math.max(0, index - 1)].id); break
    case 'ArrowDown': focusNode(graph.value[Math.min(index + 1, graph.value.length - 1)].id); break
    case 'Home': focusNode(graph.value[0].id); break
    case 'End': focusNode(graph.value.at(-1)!.id); break
    case 'ArrowRight': openNode(id); break
    case 'ArrowLeft': opened.value = ''; break
    default: return
  }
  event.preventDefault()
}

function jump(id: string) {
  if (commits.value.some(item => item.hash === id)) openNode(id)
  else choose({ mode: 'local', view: 'history', ref: { id, label: 'Commit' } }, true, true)
}

function toggleFavorite({ hash, subject }: GitCommit) {
  const list = settings.value.favorites
  const index = list.findIndex(item => item.hash === hash)
  if (index === -1) list.unshift({ hash, subject })
  else list.splice(index, 1)
}

function collapse() {
  const hash = opened.value
  opened.value = ''
  container.value?.querySelector<HTMLButtonElement>('[data-hash="' + hash + '"]')?.focus()
}

function goBack() {
  if (tools.value?.goBack()) return true
  if (opened.value) {
    if (!detail.value?.[0]?.goBack()) collapse()
  } else if (trail.value.length) restore()
  else if (selection.value.mode !== 'local' || selection.value.ref || summary.value) inspect({ mode: 'local' })
  else return false
  return true
}

watch(settings, value => {
  temporary.value = !saveReview(key, value)
}, { deep: true })
watch(() => settings.value.layout.stashes, () => fetchPage())
watch(() => props.repo.status, () => {
  cancel()
  stale = true
  if (!modes.value.some(item => item.mode === selection.value.mode)) selection.value = { mode: 'local', view: 'history' }
  if (props.active) fetchPage()
})
watch(() => props.active, active => {
  if (!active && loading.value) {
    stale = !commits.value.length
    cancel()
  } else if (active && stale) fetchPage()
}, { immediate: true })
defineExpose({ inspect, goBack })
</script>

<template>
  <div ref="container" class="git-history">
    <div class="git-line mode" role="group" aria-label="Lista de commits">
      <button v-for="entry in modes" :key="entry.mode" type="button"
        :aria-pressed="selection.mode === entry.mode && !selection.ref" @click="inspect({ mode: entry.mode })">{{ entry.label }}</button>
    </div>
    <GitHistoryTools ref="tools" :repo="repo" :settings="settings" :back="!!trail.length"
      :search="selection" @choose="choose" @restore="restore" @jump="jump" @head="choose({ mode: 'local', view: 'history' }, false, true)" />
    <p v-if="temporary" class="git-note git-warning">Preferências disponíveis apenas nesta sessão.</p>
    <p v-if="selection.ref" class="git-note">{{ selection.ref.label }} · {{ selection.ref.id.slice(0, 8) }}</p>
    <div v-if="direction" class="git-note range">
      <strong>{{ selection.mode === 'out' ? 'Envio' : 'Recebimento' }} · {{ direction.flow }}</strong>
      <small>Base da comparação · {{ direction.base.label }}</small>
      <button type="button" class="git-action" @click="repo.selectBase(direction.base, direction.target)">Diferença entre as pontas</button>
    </div>
    <p v-if="repo.status.upstream && repo.status.upstream === repo.status.push && repo.status.ahead && repo.status.behind"
      class="git-note git-warning">As branches divergiram. Há commits exclusivos dos dois lados.</p>
    <p v-if="summary" class="git-note summary">{{ summary }}</p>
    <p v-if="selection.view === 'selection' || selection.view === 'blame'" class="git-note summary">
      Linhas de {{ hash?.slice(0, 8) || 'HEAD' }}. Mudanças no disco ou no editor podem deslocar a numeração.
    </p>
    <GitActivityView v-if="activity" :data="activity"
      @author="choose({ ...selection, author: $event, view: 'history' }, true)"
      @day="choose({ ...selection, since: $event, until: $event, view: 'history' }, true)"
      @file="choose({ ...selection, path: $event, pattern: undefined, view: 'history' }, true)" />
    <GitAuthorship v-if="lines && selection.path && hash" :repo="repo" :data="lines" :path="selection.path" :hash="hash"
      @jump="jump" @selection="choose({ ...selection, view: 'selection', line: $event, endLine: $event }, true)" />
    <p v-if="stashes?.more" class="git-note git-warning">Exibindo os 50 stashes mais recentes.</p>
    <div v-for="{ commit, id, edges, x, color } in graph" :key="id" class="commit">
      <button type="button" :data-hash="id" :aria-expanded="opened === id"
        @keydown="navigate($event, id)" @click="opened = opened === id ? '' : id">
        <span v-if="settings.layout.graph" class="rail" aria-hidden="true">
          <svg preserveAspectRatio="none" viewBox="0 0 42 100">
            <line v-for="(line, i) in edges" :key="i" :x1="line.x" :x2="line.end" :y1="line.y" :y2="line.depth"
              vector-effect="non-scaling-stroke" stroke="currentColor" stroke-width="1.5" />
          </svg>
          <span :style="{ left: x + 'px', color }"></span>
        </span>
        <span class="info">
          <small v-if="commit.stash !== undefined" class="ref">stash@{{ '{' + commit.stash + '}' }}</small>
          <small v-else-if="settings.layout.refs && refs.has(commit.hash)" class="ref">{{ refs.get(commit.hash)?.join(' · ') }}</small>
          <Star v-if="favorites.has(commit.hash)" :size="12" fill="currentColor" aria-hidden="true" />
          <strong>{{ commit.subject || 'Sem mensagem' }}</strong>
          <small v-if="settings.layout.hash || settings.layout.author">
            <code v-if="settings.layout.hash">{{ commit.hash.slice(0, 8) }}</code>
            <template v-if="settings.layout.hash && settings.layout.author"> · </template>
            <template v-if="settings.layout.author">{{ commit.author }}</template>
          </small>
          <small v-if="settings.layout.date">{{ Number.isNaN(Date.parse(commit.date)) ? commit.date : dates.format(new Date(commit.date)) }}</small>
        </span>
        <ChevronDown :size="15" aria-hidden="true" />
      </button>
      <template v-if="opened === id">
        <GitHistoryStash v-if="commit.stash !== undefined" :index="commit.stash" :hash="commit.hash" :repo="repo" :active="active" />
        <GitCommitDetail v-else ref="detail" :commit="commit" :repo="repo" :active="active" :layout="settings.layout"
          :favorite="favorites.has(commit.hash)" @favorite="toggleFavorite(commit)" @jump="jump" />
      </template>
    </div>
    <ContentLoading v-if="loading" label="Lendo histórico…" />
    <div v-else-if="error" class="git-note">
      <p role="alert">{{ error }}</p>
      <button type="button" class="git-action" @click="fetchPage(!!commits.length || !!lines)">Tentar novamente</button>
    </div>
    <p v-else-if="!graph.length && !activity && !lines" class="git-note" role="status">Nenhum commit encontrado.</p>
    <button v-else-if="more" type="button" class="git-action" @click="fetchPage(true)">{{ lines ? 'Mais linhas' : 'Mais commits' }}</button>
  </div>
</template>

<style scoped>
.mode { margin: var(--space-2); flex-wrap: wrap; padding: var(--space-half); background: var(--surface); border-radius: var(--radius-md) }
.mode button:not(.git-icon) { flex: 1 0 auto; font-size: var(--font-size-xs); min-height: var(--git-control); padding-inline: var(--space-1) }
.mode button:hover, .commit > button:hover { background: var(--hover) }
.mode button[aria-pressed=true] { color: var(--accent); background: var(--wash) }
.range { text-align: center; font-size: var(--font-size-xs) }
.range small { display: block }
.summary { font-size: var(--font-size-xs) }
.info small.ref { color: var(--accent); font-weight: 550; margin-bottom: var(--space-1) }
.info svg { vertical-align: baseline; color: var(--accent); margin-inline-end: var(--space-1) }
.commit > button { width: 100%; display: flex; align-items: center; text-align: start; padding-inline: var(--space-2); gap: var(--space-2) }
.commit > button[aria-expanded=false] > svg { transform: rotate(-90deg) }
.info { padding-block: var(--space-2); flex: 1; min-width: 0 }
.info small { display: block; margin-top: var(--space-half) }
code { font-family: var(--mono); color: var(--blue) }
.rail { display: block; flex: none; width: 42px; align-self: stretch; position: relative; color: var(--field-edge) }
.rail svg { position: absolute; inset: 0; height: 100%; width: 42px }
.rail span {
  position: absolute; transform: translate(-50%, -50%); top: 50%; width: 11px; height: 11px;
  border: 2px solid currentColor; border-radius: 50%; background: var(--paper);
}
@container (max-width: 18rem) {
  .commit > button { padding-inline: var(--space-1); gap: var(--space-1) }
  .rail { zoom: 0.75 }
}
</style>
