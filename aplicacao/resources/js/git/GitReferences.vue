<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { Archive, ChevronDown, Ellipsis, Folders, GitBranch, HardDrive, History, Layers, List, Pin, PinOff, Tag } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { gitQuery, type GitFiles } from './gitApi'
import { disk, head, pair, revision, type GitPanelContext, type Pair, type Revision } from './gitPanel'
import { fixed, progress, reviewKey, savedPair, saveReview } from './gitReview'
import { useGitRequest } from './useGitRequest'
import GitFileList from './GitFileList.vue'
import GitLocalRefs from './GitLocalRefs.vue'

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const Copy = iconFor('copy')
const Compare = iconFor('compare-changes')
const Tree = iconFor('tree-view')
const { loading, error, run, cancel } = useGitRequest()
const result = shallowRef<GitFiles>()
const chooser = ref<HTMLDetailsElement>()
const local = ref<InstanceType<typeof GitLocalRefs>>()
const query = ref('')
const types = { local: 'Branches locais', remote: 'Branches remotas', tag: 'Tags' }
const groups = computed(() => Object.entries(types).map(([type, title]) => ({
  type, title, refs: props.repo.status.refs.filter(item => item.type === type
    && item.name.toLowerCase().includes(query.value.toLowerCase())),
})))
const sides = { from: 'De', to: 'Para' }
const choice = ref({ from: 'head', to: props.repo.status.bare ? 'head' : 'disk' })
const custom = ref({ from: '', to: '' })
const ancestor = ref(false)
const trees = ref<Revision[]>([])
const { loading: finding, run: find, error: treeError, cancel: stopFinding } = useGitRequest()
function worktrees() {
  void find(signal => props.repo.query<{ items: Revision[] }>('review-worktrees', {}, signal),
    result => { trees.value = result.items; searched.value = true })
}
const searched = ref(false)
const pinKey = reviewKey(props.repo.project, props.repo.status.root)
const pinned = ref(savedPair(pinKey))
const resolved = ref<Pair>()
const reading = ref({ reviewed: new Set<string>(), last: '', tree: false })
const temporary = ref(false)
const pendingOnly = ref(false)
const visibleFiles = computed(() => result.value?.files.filter(file => !pendingOnly.value || !reading.value.reviewed.has(file.path)) ?? [])
const last = computed(() => result.value?.files.find(file => file.path === reading.value.last))
const persistent = computed(() => !!resolved.value && fixed(resolved.value.from) && fixed(resolved.value.to))
const samePin = computed(() => pinned.value && pinned.value.from === resolved.value?.from && pinned.value.to === resolved.value?.to)
const progressKey = computed(() => reviewKey(props.repo.project, props.repo.status.root, resolved.value))
const totals = computed(() => {
  const items = result.value?.files ?? []
  const added = items.filter(file => ['A', 'C'].includes(file.status)).length
  const removed = items.filter(file => file.status === 'D').length
  const unknown = items.filter(file => file.status === 'unknown').length
  const amount = (n: number, word: string) => n + ' ' + word + (n === 1 ? '' : 's')
  return [amount(items.length, 'arquivo'), amount(added, 'novo'),
    amount(items.length - added - removed - unknown, 'alterado'), amount(removed, 'excluído'),
    ...(unknown ? [amount(unknown, 'indeterminado')] : [])].join(' · ')
})
function pin() {
  pinned.value = samePin.value ? undefined : resolved.value
  temporary.value = !saveReview(pinKey, pinned.value)
}
function resume() {
  if (!pinned.value) return
  const { from, to } = pinned.value
  selectBase(revision(from), revision(to))
}
function remember(path?: string, toggle = false) {
  const state = reading.value
  if (path) {
    state.last = path
    if (toggle && !state.reviewed.delete(path)) state.reviewed.add(path)
  }
  if (persistent.value) temporary.value = !saveReview(progressKey.value, { ...state, reviewed: [...state.reviewed] })
}
const revisions = computed(() => {
  const values = new Map<string, Revision>()
  if (props.repo.status.head) values.set('head', head(props.repo.status))
  if (!props.repo.status.bare) values.set('disk', disk)
  for (const item of trees.value) values.set(item.id, item)
  for (const item of props.repo.status.refs) values.set(item.type + ':' + item.name, { id: item.hash, label: item.name })
  return values
})
function selected(side: keyof typeof sides) {
  return revisions.value.get(choice.value[side]) ?? revision(custom.value[side])
}
const versions = computed(() => pair(selected('from'), selected('to')))
const sameRevision = computed(() => versions.value.from === versions.value.to)
const commits = computed(() => fixed(versions.value.from) && fixed(versions.value.to))

function changes() {
  if (sameRevision.value) return
  const selection = versions.value
  const { from, to } = selection
  const root = props.repo.status.root
  result.value = undefined
  const common = commits.value && ancestor.value
  const range = common || from.startsWith('worktree:') || to.startsWith('worktree:')
  void run<GitFiles & { base?: string }>(signal => range
    ? props.repo.query('review-range', { from, to, ancestor: common }, signal)
    : gitQuery(props.repo.project, 'changes', { root, from, to }, signal), files => {
    resolved.value = files.base ? { ...selection, from: files.base, fromLabel: 'Base · ' + files.base.slice(0, 8) } : selection
    reading.value = persistent.value ? progress(progressKey.value, new Set(files.files.map(file => file.path)))
      : { reviewed: new Set(), last: '', tree: false }
    pendingOnly.value = false
    result.value = files
  })
}

function selectBase(base: Revision, target?: Revision) {
  ancestor.value = false
  const set = (side: keyof typeof sides, version: Revision) => {
    const match = [...revisions.value].find(([, entry]) => entry.id === version.id && entry.label === version.label)
    choice.value[side] = match?.[0] ?? 'custom'
    custom.value[side] = match ? '' : version.id
  }
  set('from', base)
  set('to', target || (props.repo.status.bare ? head(props.repo.status) : disk))
  if (!chooser.value) return
  chooser.value.open = true
  chooser.value.parentElement?.scrollTo(0, 0)
  if (target) void nextTick(changes)
  else chooser.value.querySelector('select')?.focus({ preventScroll: true })
}

function clear() {
  cancel()
  result.value = undefined
  resolved.value = undefined
}

// Abrir uma aba muda o conjunto de rascunhos do contexto, sem mudar os lados da revisão.
watch([() => versions.value.from, () => versions.value.to, () => versions.value.fromLabel, () => versions.value.toLabel, ancestor],
  clear, { flush: 'sync' })
watch(() => props.repo.status, () => {
  clear()
  const first = revisions.value.keys().next().value ?? 'custom'
  choice.value = { from: first, to: props.repo.status.bare ? first : 'disk' }
  custom.value = { from: '', to: '' }
}, { immediate: true })
watch(() => props.active, active => {
  if (!active) {
    stopFinding()
    if (loading.value) clear()
  }
})
defineExpose({ selectBase, goBack: () => local.value?.goBack() })
</script>

<template>
  <div class="git-refs">
    <div class="extras">
      <button type="button" class="git-action" aria-label="Cópias de trabalho" @click="repo.worktrees()">
        <Folders :size="16" aria-hidden="true" />Cópias de trabalho
      </button>
      <button v-if="!repo.status.bare" type="button" class="git-action" aria-label="Tarefas e pilhas" @click="repo.tasks()">
        <Layers :size="16" aria-hidden="true" />Tarefas e pilhas
      </button>
      <button v-if="!repo.status.bare" type="button" class="git-action" aria-label="Prateleiras e patches" @click="repo.shelves()">
        <Archive :size="16" aria-hidden="true" />Prateleiras e patches
      </button>
      <button v-if="!repo.status.bare" type="button" class="git-action" aria-label="Operações e recuperação" @click="repo.recover()">
        <History :size="16" aria-hidden="true" />Operações e recuperação
      </button>
      <button v-if="!repo.status.bare" type="button" class="git-action" aria-label="Arquivos grandes e SVN" @click="repo.largeFiles()">
        <HardDrive :size="16" aria-hidden="true" />Arquivos grandes e SVN
      </button>
    </div>
    <GitLocalRefs ref="local" :repo="repo" :active="active" />
    <details v-if="repo.status.head || repo.status.refs.length" ref="chooser" open class="git-group">
      <summary><ChevronDown :size="15" aria-hidden="true" />Comparar versões</summary>
      <button v-if="pinned && !samePin" type="button" class="git-action" aria-label="Retomar revisão fixada" @click="resume">
        <Pin :size="15" aria-hidden="true" />Retomar {{ pinned.from.slice(0, 8) }} → {{ pinned.to.slice(0, 8) }}
      </button>
      <form @submit.prevent="changes">
        <label v-for="(label, side) in sides" :key="side">
          <span>{{ label }}</span>
          <select v-model="choice[side]" :aria-label="side === 'to' ? 'Versão atual' : 'Versão base'">
            <option v-if="!repo.status.bare" value="disk">Disco</option>
            <option v-if="repo.status.head" value="head">{{ head(repo.status).label }}</option>
            <option v-for="item in trees" :key="item.id" :value="item.id">{{ item.label }}</option>
            <optgroup v-for="(title, type) in types" :key="type" :label="title">
              <option v-for="item in repo.status.refs.filter(item => item.type === type)" :key="item.name"
                :value="item.type + ':' + item.name">{{ item.name }}</option>
            </optgroup>
            <option value="custom">Outro commit…</option>
          </select>
          <input v-if="choice[side] === 'custom'" v-model.trim="custom[side]"
            type="text" placeholder="Hash completo" required pattern="[0-9A-Fa-f]{40}|[0-9A-Fa-f]{64}"
            :aria-label="'Hash completo · ' + label" />
        </label>
        <label v-if="commits" class="check"><input v-model="ancestor" type="checkbox" />Usar ancestral comum</label>
        <div class="range-tools git-line">
          <button type="button" class="git-icon" aria-label="Localizar outras pastas de trabalho" :disabled="finding" @click="worktrees">
            <GitBranch :size="16" aria-hidden="true" />
          </button>
          <button type="submit" class="git-action" :disabled="loading || sameRevision">
          <Compare :size="16" aria-hidden="true" /> Listar diferenças
          </button>
        </div>
        <small v-if="treeError" role="alert">{{ treeError }}</small>
        <small v-else-if="finding || searched" role="status">{{ finding ? 'Localizando pastas…' : trees.length
          ? 'Outras pastas disponíveis nos seletores.' : 'Nenhuma outra pasta vinculada neste projeto.' }}</small>
      </form>
      <p v-if="sameRevision && versions.from" class="git-note">A base e o destino são iguais. Selecione outra versão.</p>
      <ContentLoading v-if="loading" label="Lendo diferenças…" />
      <p v-else-if="error" role="alert" class="git-note">{{ error }}</p>
      <template v-else-if="result && resolved">
        <div class="range-summary">
          <small>{{ resolved.fromLabel }} → {{ resolved.toLabel }}</small>
          <small>{{ totals }}</small>
          <div class="git-line">
            <button type="button" class="git-icon" aria-label="Lista de diferenças" :aria-pressed="!reading.tree"
              @click="reading.tree = false; remember()"><List :size="16" /></button>
            <button type="button" class="git-icon" aria-label="Árvore de diferenças" :aria-pressed="reading.tree"
              @click="reading.tree = true; remember()"><Tree :size="16" /></button>
            <button v-if="persistent" type="button" class="git-icon" :aria-label="samePin ? 'Desafixar revisão' : 'Fixar revisão'"
              :aria-pressed="!!samePin" @click="pin"><component :is="samePin ? PinOff : Pin" :size="16" /></button>
            <small v-if="persistent">{{ reading.reviewed.size }}/{{ result.files.length }} revisados</small>
          </div>
          <label v-if="persistent && result.files.length" class="check"><input v-model="pendingOnly" type="checkbox" />Só pendentes</label>
          <button v-if="last" class="git-action" type="button" @click="repo.compare(last, resolved)">Continuar em {{ last.path }}</button>
          <small v-if="temporary">O navegador não permitiu guardar a revisão.</small>
          <small v-if="pendingOnly && !visibleFiles.length">Todos os arquivos desta lista foram revisados.</small>
        </div>
        <p v-if="result.truncated" class="git-note git-warning">Lista parcial de arquivos.</p>
        <p v-else-if="!result.files.length" class="git-note">Nenhuma diferença entre essas versões.</p>
        <GitFileList v-if="visibleFiles.length" :repo="{ ...repo, tree: reading.tree }" :files="visibleFiles" :versions="resolved"
          :reviewed="persistent ? reading.reviewed : undefined" @visit="remember($event)" @review="remember($event, true)" />
      </template>
    </details>
    <input v-model.trim="query" type="search" class="find" placeholder="Filtrar referências" aria-label="Filtrar referências" />
    <p v-if="!groups.some(group => group.refs.length)" class="git-note">Nenhuma referência encontrada.</p>
    <template v-for="group in groups" :key="group.type">
      <details v-if="group.refs.length" open class="git-group">
        <summary><ChevronDown :size="15" aria-hidden="true" />{{ group.title }}
          <span class="git-count">{{ group.refs.length }}</span>
        </summary>
        <div v-for="item in group.refs" :key="item.name" class="git-line reference">
          <button type="button" class="reference-name"
            :aria-current="item.type === 'local' && item.name === repo.status.branch ? 'true' : undefined"
            :aria-label="'Histórico de ' + item.name" @click="repo.inspect({ mode: 'local', ref: { id: item.hash, label: item.name } })">
            <component :is="item.type === 'tag' ? Tag : GitBranch" :size="16" aria-hidden="true" />
            <span>{{ item.name }}<small>{{ item.hash.slice(0, 8) }}
              {{ item.type === 'local' && item.name === repo.status.branch ? ' · atual' : '' }}</small></span>
          </button>
          <button type="button" class="git-icon" :aria-label="'Usar como base · ' + item.name"
            @click="selectBase({ id: item.hash, label: item.name })"><Compare :size="16" aria-hidden="true" /></button>
          <button type="button" class="git-icon" :aria-label="'Copiar nome · ' + item.name"
            @click="repo.copy(item.name, 'Nome copiado')"><Copy :size="16" aria-hidden="true" /></button>
          <button v-if="!repo.status.bare" type="button" class="git-icon" :aria-label="'Ações de ' + item.name"
            @click="local?.manage(item)"><Ellipsis :size="16" aria-hidden="true" /></button>
        </div>
      </details>
    </template>
  </div>
</template>

<style scoped>
.extras { display: flex; flex-wrap: wrap; border-bottom: 1px solid var(--line); font-size: var(--font-size-xs); padding-block: var(--space-1) }
.extras button { flex: 1 0 10rem; gap: var(--space-1); max-width: 100% }
.extras svg { flex: none }
.range-tools { justify-content: center }
.range-tools .git-action { margin: 0 }
.range-summary { padding: var(--space-2) var(--space-3); margin-block: var(--space-1); background: var(--surface); display: grid; gap: var(--space-1) }
.range-summary .git-line { flex-wrap: wrap }
.check { display: flex; font-size: var(--font-size-xs); gap: var(--space-2); cursor: pointer; min-height: var(--git-control) }
.check input[type=checkbox] { width: 1rem; accent-color: var(--primary); margin: 0 }
form { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); margin-inline: var(--space-3); padding-bottom: var(--space-1) }
form :is(input, select) { width: 100%; min-width: 0 }
label { display: grid; align-items: center; grid-template-columns: 2rem minmax(0, 1fr); gap: var(--space-1); color: var(--sub) }
label input { grid-column: 1 / -1 }
.find { margin: var(--space-3); width: calc(100% - 2 * var(--space-3)) }
.reference { padding-inline: var(--space-2); gap: 0 }
.reference-name { display: flex; align-items: center; gap: var(--space-2); padding: var(--space-1); flex: 1; min-width: 0; text-align: start }
.reference-name:hover { background: var(--hover) }
.reference-name[aria-current] { color: var(--accent) }
.reference-name small { display: block }
@container (max-width: 15rem) {
  .reference { padding-inline: var(--space-1) }
  .reference-name svg { display: none }
  label { display: block }
  label span { display: block; margin-bottom: var(--space-half) }
}
</style>
