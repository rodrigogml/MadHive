<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, watch } from 'vue'
import { ChevronDown, Ellipsis, GitBranch, Tag } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { gitQuery, type GitFiles } from './gitApi'
import { disk, head, pair, revision, type GitPanelContext, type Revision } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitFileList from './GitFileList.vue'
import GitLocalRefs from './GitLocalRefs.vue'

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const Copy = iconFor('copy')
const Compare = iconFor('compare-changes')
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
const revisions = computed(() => {
  const values = new Map<string, Revision>()
  if (props.repo.status.head) values.set('head', head(props.repo.status))
  if (!props.repo.status.bare) values.set('disk', disk)
  for (const item of props.repo.status.refs) values.set(item.type + ':' + item.name, { id: item.hash, label: item.name })
  return values
})
function selected(side: keyof typeof sides) {
  return revisions.value.get(choice.value[side]) ?? revision(custom.value[side])
}
const versions = computed(() => pair(selected('from'), selected('to')))
const sameRevision = computed(() => versions.value.from === versions.value.to)

function changes() {
  if (sameRevision.value) return
  const { from, to } = versions.value
  const root = props.repo.status.root
  result.value = undefined
  void run(signal => gitQuery(props.repo.project, 'changes', { root, from, to }, signal),
    files => { result.value = files })
}

function selectBase(base: Revision, target?: Revision) {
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
}

watch([() => versions.value.from, () => versions.value.to], clear, { flush: 'sync' })
watch(() => props.repo.status, () => {
  clear()
  const first = revisions.value.keys().next().value ?? 'custom'
  choice.value = { from: first, to: props.repo.status.bare ? first : 'disk' }
  custom.value = { from: '', to: '' }
}, { immediate: true })
watch(() => props.active, active => { if (!active && loading.value) clear() })
defineExpose({ selectBase, goBack: () => local.value?.goBack() })
</script>

<template>
  <div class="git-refs">
    <GitLocalRefs ref="local" :repo="repo" :active="active" />
    <details v-if="repo.status.head || repo.status.refs.length" ref="chooser" open class="git-group">
      <summary><ChevronDown :size="15" aria-hidden="true" />Comparar versões</summary>
      <form @submit.prevent="changes">
        <label v-for="(label, side) in sides" :key="side">
          <span>{{ label }}</span>
          <select v-model="choice[side]" :aria-label="side === 'to' ? 'Versão atual' : 'Versão base'">
            <option v-if="!repo.status.bare" value="disk">Disco</option>
            <option v-if="repo.status.head" value="head">{{ head(repo.status).label }}</option>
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
        <button type="submit" class="git-action" :disabled="loading || sameRevision">
          <Compare :size="16" aria-hidden="true" /> Listar diferenças
        </button>
      </form>
      <p v-if="sameRevision && versions.from" class="git-note">A base e o destino são iguais. Selecione outra versão.</p>
      <ContentLoading v-if="loading" label="Lendo diferenças…" />
      <p v-else-if="error" role="alert" class="git-note">{{ error }}</p>
      <template v-else-if="result">
        <p v-if="result.truncated" class="git-note git-warning">Lista parcial de arquivos.</p>
        <p v-else-if="!result.files.length" class="git-note">Nenhuma diferença entre essas versões.</p>
        <GitFileList v-if="result.files.length" :repo="repo" :files="result.files" :versions="versions" />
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
