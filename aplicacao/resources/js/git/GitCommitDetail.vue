<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { ArrowUp, Star } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { gitQuery, type GitCommit, type GitFiles, type GitTreeEntry } from './gitApi'
import { empty, pair, revision, type GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitFileList from './GitFileList.vue'
import GitLocalRefs from './GitLocalRefs.vue'
import type { GitLayout } from './gitInvestigation'

const props = defineProps<{ commit: GitCommit; repo: GitPanelContext; active: boolean; favorite: boolean; layout: GitLayout }>()
const emit = defineEmits<{ jump: [hash: string]; favorite: [] }>()
type Links = { refs: string[]; children: string[]; truncated: boolean }
const links = shallowRef<Links>()
const relations = useGitRequest()
const Copy = iconFor('copy')
const Folder = iconFor('folder')
const parent = ref(props.commit.parents[0])
const tree = ref(false)
const folder = ref('')
const folders = shallowRef<GitTreeEntry[]>([])
const result = shallowRef<GitFiles>()
const { run, loading, error, cancel } = useGitRequest()
const versions = computed(() => pair(tree.value || !parent.value ? empty : revision(parent.value), revision(props.commit.hash)))
const pathBar = ref<HTMLElement>()
const local = ref<InstanceType<typeof GitLocalRefs>>()
const verification = ref('')
const checking = ref(false)
async function verify() {
  checking.value = true
  try {
    verification.value = (await props.repo.query<{ message: string }>('remote-verify', { hash: props.commit.hash })).message
  } catch (failure) {
    verification.value = failure instanceof Error ? failure.message : 'Não foi possível verificar a assinatura.'
  } finally {
    checking.value = false
  }
}

function load() {
  cancel()
  result.value = undefined
  folders.value = []
  if (!props.active) return
  const { project, status: { root } } = props.repo
  const hash = props.commit.hash
  if (tree.value) {
    void run(signal => gitQuery(project, 'tree', { root, ref: hash, path: folder.value }, signal), page => {
      folders.value = page.entries.filter(entry => entry.type === 'directory')
      const files = page.entries.filter(entry => entry.type === 'file').map(entry => ({ path: entry.path, status: '' }))
      result.value = { files, truncated: page.truncated }
    })
  } else {
    void run(signal => gitQuery(project, 'commit', { root, hash, parent: parent.value }, signal),
      files => { result.value = files })
  }
}

function navigate(path: string) {
  pathBar.value?.focus({ preventScroll: true })
  folder.value = path
  load()
}

function goBack() {
  if (local.value?.goBack()) return true
  if (!tree.value) return false
  if (folder.value) navigate(folder.value.split('/').slice(0, -1).join('/'))
  else {
    tree.value = false
    load()
  }
  return true
}

watch(() => props.active, active => {
  if (!active) cancel()
  else if (!result.value) load()
}, { immediate: true })
watch(() => props.active && props.layout.links, active => {
  if (!active) relations.cancel()
  else if (!links.value) void relations.run(
    signal => props.repo.query<Links>('investigation-links', { hash: props.commit.hash }, signal),
    result => { links.value = result })
}, { immediate: true })
defineExpose({ goBack })
</script>

<template>
  <div class="commit-detail">
    <div class="git-line commands">
      <button type="button" class="git-icon" :aria-pressed="favorite" aria-label="Favoritar commit" @click="emit('favorite')">
        <Star :size="16" :fill="favorite ? 'currentColor' : 'none'" aria-hidden="true" />
      </button>
      <button v-if="layout.copy" type="button" class="git-icon" :aria-label="'Copiar hash · ' + commit.hash.slice(0, 8)"
        @click="repo.copy(commit.hash, 'Hash copiado')"><Copy :size="16" aria-hidden="true" /></button>
      <button v-if="layout.compare" type="button" class="git-action" @click="repo.selectBase(revision(commit.hash))">Comparar com…</button>
    </div>
    <div v-if="layout.links" class="links">
      <button v-for="hash in commit.parents" :key="hash" type="button" @click="emit('jump', hash)">Pai · {{ hash.slice(0,8) }}</button>
      <template v-if="links">
        <button v-for="hash in links.children" :key="hash" type="button" @click="emit('jump', hash)">Filho · {{ hash.slice(0,8) }}</button>
        <small v-if="!links.children.length">Sem filhos</small>
        <small class="refs">Contido em · {{ links.refs.map(name => name.replace('refs/heads/', '').replace('refs/remotes/', '').replace('refs/tags/', 'tag ')).join(' · ') || 'Nenhuma branch ou tag' }}</small>
        <small v-if="links.truncated" class="git-warning">Lista parcial de referências e descendentes.</small>
      </template>
      <small v-else-if="relations.error.value" role="alert">{{ relations.error.value }}</small>
      <small v-else role="status">Localizando referências…</small>
    </div>
    <button v-if="layout.recover && !repo.status.bare" type="button" class="git-action" @click="repo.recover(commit.hash)">Operações neste commit</button>
    <button v-if="layout.verify" type="button" class="git-action" :disabled="checking" @click="verify">Verificar assinatura do commit</button>
    <p v-if="verification" class="git-note" role="status">{{ verification }}</p>
    <GitLocalRefs v-if="layout.branches" ref="local" :repo="repo" :active="active" :commit="commit.hash" />
    <div class="detail-tabs git-line">
      <button type="button" :aria-pressed="!tree" @click="tree = false; load()">Arquivos alterados</button>
      <button type="button" :aria-pressed="tree" @click="tree = true; load()">Árvore nesta revisão</button>
    </div>
    <div v-if="tree" ref="pathBar" class="git-line" tabindex="-1">
      <button v-if="folder" type="button" class="git-icon" aria-label="Subir um nível" @click="goBack">
        <ArrowUp :size="16" aria-hidden="true" />
      </button>
      <small>{{ folder || 'Raiz' }} · {{ commit.hash.slice(0, 8) }}</small>
    </div>
    <select v-else-if="commit.parents.length > 1" v-model="parent" aria-label="Comparar com o pai" @change="load">
      <option v-for="(hash, i) in commit.parents" :key="hash" :value="hash">Pai {{ i + 1 }} · {{ hash.slice(0, 8) }}</option>
    </select>
    <small v-else>{{ parent ? 'Pai · ' + parent.slice(0, 8) : 'Primeiro commit' }}</small>
    <ContentLoading v-if="loading" label="Lendo arquivos…" />
    <div v-else-if="error" class="git-note">
      <p role="alert">{{ error }}</p>
      <button type="button" class="git-action" @click="load">Tentar novamente</button>
    </div>
    <template v-else-if="result">
      <p v-if="result.truncated" class="git-note git-warning">Lista parcial de arquivos.</p>
      <p v-else-if="!folders.length && !result.files.length" class="git-note">Nenhum arquivo nesta seleção.</p>
      <button v-for="item in folders" :key="item.path" type="button" class="folder" @click="navigate(item.path)">
        <Folder :size="16" aria-hidden="true" />{{ item.name }}
      </button>
      <GitFileList :repo="repo" :files="result.files" :versions="versions" :folders="tree" />
    </template>
  </div>
</template>

<style scoped>
.commit-detail { background: var(--surface); border-block: 1px solid var(--line); padding: var(--space-2) }
.links, .commands { flex-wrap: wrap }
.links { display: flex; align-items: center; gap: var(--space-1); padding-block: var(--space-1); font-size: var(--font-size-xs) }
.links button { background: var(--paper); color: var(--blue); font-family: var(--mono); padding-inline: var(--space-1); min-height: var(--git-control) }
.links button:hover { background: var(--hover) }
.refs { flex-basis: 100% }
.detail-tabs { flex-wrap: wrap; margin-block: var(--space-2) }
.detail-tabs button { flex: 1 0 7rem; font-size: var(--font-size-xs); min-height: var(--git-control); padding-inline: var(--space-1) }
.detail-tabs button[aria-pressed=true] { background: var(--wash); color: var(--accent) }
.detail-tabs button:hover, .folder:hover { background: var(--hover) }
select { max-width: 100% }
.folder { display: flex; align-items: center; gap: var(--space-2); min-height: var(--git-control); width: 100%; text-align: start; padding: var(--space-1); color: var(--accent) }
</style>
