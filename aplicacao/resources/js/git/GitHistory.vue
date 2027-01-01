<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { ChevronDown, ListFilter } from '@lucide/vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import { gitQuery, type GitCommit, type GitHistoryMode } from './gitApi'
import { head, type GitPanelContext, type HistorySelection } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitCommitDetail from './GitCommitDetail.vue'

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const container = ref<HTMLElement>()
const detail = ref<InstanceType<typeof GitCommitDetail>[]>()
const { run, error, loading, cancel } = useGitRequest()
const commits = shallowRef<GitCommit[]>([])
const more = ref(false)
const selection = ref<HistorySelection>({ mode: 'local' })
const opened = ref('')
const filtering = ref(false)
const filters = ref({ q: '', author: '', path: '' })
const applied = shallowRef(filters.value)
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
  const visible = new Set(commits.value.map(item => item.hash))
  let pending: string[] = []
  const position = (index: number) => 7 + Math.min(index, 3) * 9
  return commits.value.map(commit => {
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
    return { commit, edges, x: position(lane), color: colors[lane % colors.length] }
  })
})

function fetchPage(append = false) {
  if (!append) {
    stale = !props.active
    opened.value = ''
    commits.value = []
    more.value = false
    container.value?.scrollTo(0, 0)
  }
  if (!props.active) return
  const { q, author, path } = applied.value
  const input = {
    root: props.repo.status.root, mode: selection.value.mode, ref: selection.value.ref?.id, offset: commits.value.length,
    q: q || undefined, author: author || undefined, path: path || undefined,
  }
  void run(signal => gitQuery(props.repo.project, 'history', input, signal), page => {
    commits.value = [...commits.value, ...page.commits]
    more.value = page.more
  })
}

function apply() {
  applied.value = { ...filters.value }
  fetchPage()
}

function inspect(next: HistorySelection) {
  selection.value = next
  filtering.value = !!next.path
  filters.value = { q: '', author: '', path: next.path || '' }
  apply()
}

function collapse() {
  const hash = opened.value
  opened.value = ''
  container.value?.querySelector<HTMLButtonElement>('[data-hash="' + hash + '"]')?.focus()
}

function goBack() {
  if (opened.value) {
    if (!detail.value?.[0]?.goBack()) collapse()
  } else if (selection.value.mode !== 'local' || selection.value.ref || filtering.value) inspect({ mode: 'local' })
  else return false
  return true
}

watch(() => props.repo.status, () => {
  cancel()
  stale = true
  if (!modes.value.some(item => item.mode === selection.value.mode)) selection.value = { mode: 'local' }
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
      <button type="button" class="git-icon" aria-label="Filtrar histórico" :aria-expanded="filtering" @click="filtering = !filtering">
        <ListFilter :size="16" aria-hidden="true" />
      </button>
    </div>
    <p v-if="selection.ref" class="git-note">{{ selection.ref.label }} · {{ selection.ref.id.slice(0, 8) }}</p>
    <div v-if="direction" class="git-note range">
      <strong>{{ selection.mode === 'out' ? 'Envio' : 'Recebimento' }} · {{ direction.flow }}</strong>
      <small>Base da comparação · {{ direction.base.label }}</small>
      <button type="button" class="git-action" @click="repo.selectBase(direction.base, direction.target)">Diferença entre as pontas</button>
    </div>
    <p v-if="repo.status.upstream && repo.status.upstream === repo.status.push && repo.status.ahead && repo.status.behind"
      class="git-note git-warning">As branches divergiram. Há commits exclusivos dos dois lados.</p>
    <form v-if="filtering" @submit.prevent="apply">
      <input v-model.trim="filters.q" type="search" aria-label="Mensagem do commit" placeholder="Mensagem do commit" />
      <input v-model.trim="filters.author" type="search" aria-label="Autor" placeholder="Autor" />
      <input v-model="filters.path" type="search" aria-label="Caminho do arquivo ou pasta" placeholder="Caminho do arquivo ou pasta" />
      <div class="git-line">
        <button type="submit" class="git-action">Buscar</button>
        <button type="button" class="git-action" @click="inspect({ mode: selection.mode, ref: selection.ref })">Limpar</button>
      </div>
    </form>
    <p v-else-if="applied.path || applied.q || applied.author" class="git-note">Filtros · {{ [applied.path, applied.q, applied.author].filter(Boolean).join(' · ') }}</p>
    <div v-for="{ commit, edges, x, color } in graph" :key="commit.hash" class="commit">
      <button type="button" :data-hash="commit.hash" :aria-expanded="opened === commit.hash"
        @click="opened = opened === commit.hash ? '' : commit.hash">
        <span class="rail" aria-hidden="true">
          <svg preserveAspectRatio="none" viewBox="0 0 42 100">
            <line v-for="(line, i) in edges" :key="i" :x1="line.x" :x2="line.end" :y1="line.y" :y2="line.depth"
              vector-effect="non-scaling-stroke" stroke="currentColor" stroke-width="1.5" />
          </svg>
          <span :style="{ left: x + 'px', color }"></span>
        </span>
        <span class="info">
          <strong>{{ commit.subject || 'Sem mensagem' }}</strong>
          <small><code>{{ commit.hash.slice(0, 8) }}</code> · {{ commit.author }}</small>
          <small>{{ Number.isNaN(Date.parse(commit.date)) ? commit.date : dates.format(new Date(commit.date)) }}</small>
        </span>
        <ChevronDown :size="15" aria-hidden="true" />
      </button>
      <GitCommitDetail v-if="opened === commit.hash" ref="detail" :commit="commit" :repo="repo" :active="active" />
    </div>
    <ContentLoading v-if="loading" label="Lendo histórico…" />
    <div v-else-if="error" class="git-note">
      <p role="alert">{{ error }}</p>
      <button type="button" class="git-action" @click="fetchPage(!!commits.length)">Tentar novamente</button>
    </div>
    <p v-else-if="!commits.length" class="git-note" role="status">Nenhum commit encontrado.</p>
    <button v-else-if="more" type="button" class="git-action" @click="fetchPage(true)">Mais commits</button>
  </div>
</template>

<style scoped>
.mode { margin: var(--space-2); flex-wrap: wrap; padding: var(--space-half); background: var(--surface); border-radius: var(--radius-md) }
.mode button:not(.git-icon) { flex: 1 0 auto; font-size: var(--font-size-xs); min-height: var(--git-control); padding-inline: var(--space-1) }
.mode button:hover, .commit > button:hover { background: var(--hover) }
.mode button[aria-pressed=true] { color: var(--accent); background: var(--wash) }
.range { text-align: center; font-size: var(--font-size-xs) }
.range small { display: block }
form { display: grid; grid-template-columns: minmax(0,1fr); padding: var(--space-2); gap: var(--space-1) }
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
