<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { ArrowUp } from '@lucide/vue'
import { iconFor } from '../iconography/symbols'
import ContentLoading from '../workspace/ContentLoading.vue'
import { gitQuery, type GitCommit, type GitFiles, type GitTreeEntry } from './gitApi'
import { empty, pair, revision, type GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitFileList from './GitFileList.vue'
import GitLocalRefs from './GitLocalRefs.vue'

const props = defineProps<{ commit: GitCommit; repo: GitPanelContext; active: boolean }>()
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
defineExpose({ goBack })
</script>

<template>
  <div class="commit-detail">
    <div class="git-line">
      <button type="button" class="git-icon" :aria-label="'Copiar hash · ' + commit.hash.slice(0, 8)"
        @click="repo.copy(commit.hash, 'Hash copiado')"><Copy :size="16" aria-hidden="true" /></button>
      <button type="button" class="git-action" @click="repo.selectBase(revision(commit.hash))">Comparar com…</button>
    </div>
    <button type="button" class="git-action" :disabled="checking" @click="verify">Verificar assinatura do commit</button>
    <p v-if="verification" class="git-note" role="status">{{ verification }}</p>
    <GitLocalRefs ref="local" :repo="repo" :active="active" :commit="commit.hash" />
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
.detail-tabs { flex-wrap: wrap; margin-block: var(--space-2) }
.detail-tabs button { flex: 1 0 7rem; font-size: var(--font-size-xs); min-height: var(--git-control); padding-inline: var(--space-1) }
.detail-tabs button[aria-pressed=true] { background: var(--wash); color: var(--accent) }
.detail-tabs button:hover, .folder:hover { background: var(--hover) }
select { max-width: 100% }
.folder { display: flex; align-items: center; gap: var(--space-2); min-height: var(--git-control); width: 100%; text-align: start; padding: var(--space-1); color: var(--accent) }
</style>
