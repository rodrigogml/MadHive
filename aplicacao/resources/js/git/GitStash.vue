<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { ChevronDown } from '@lucide/vue'
import { stashLayers, type GitStashContents } from './gitStash'
import type { GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitFileList from './GitFileList.vue'

type Entry = { index: number; hash: string; date: string; subject: string }
const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const { run, loading, error, cancel } = useGitRequest()
const entries = shallowRef<Entry[]>([])
const selected = shallowRef<Entry>()
const content = shallowRef<GitStashContents>()
const untracked = ref(false)
const restoreIndex = ref(true)
const branch = ref('')
const message = ref('')
const failed = ref('')
const pending = ref(false)
const changes = computed(() => props.repo.status.changes.filter(file => file.x !== '!'))
const tracked = computed(() => changes.value.filter(file => file.x !== '?').length)
const newFiles = computed(() => changes.value.length - tracked.value)
const disabled = computed(() => pending.value || props.repo.busy)
const choices = {
  'stash-apply': 'Aplicar e manter', 'stash-pop': 'Aplicar e remover',
  'stash-branch': 'Criar branch do stash', 'stash-drop': 'Excluir stash',
}
const operation = ref<keyof typeof choices>()
const groups = computed(() => content.value && selected.value ? stashLayers(content.value, selected.value) : [])

function list() {
  failed.value = ''
  selected.value = operation.value = content.value = undefined
  entries.value = []
  void run(signal => props.repo.query<{ entries: Entry[] }>('stash-list', {}, signal), data => { entries.value = data.entries })
}
function expand(entry: Entry) {
  cancel()
  failed.value = ''
  content.value = operation.value = undefined
  if (entry === selected.value) {
    selected.value = undefined
    return
  }
  selected.value = entry
  branch.value = ''
  restoreIndex.value = true
  const { index, hash } = entry
  void run(signal => props.repo.query<GitStashContents>('stash-files', { index, hash }, signal), data => { content.value = data })
}

async function submit(action: 'stash-push' | keyof typeof choices) {
  if (disabled.value) return
  pending.value = true
  failed.value = ''
  try {
    if (action === 'stash-push') {
      await props.repo.run(action, { message: message.value, untracked: untracked.value })
      untracked.value = false
      message.value = ''
    } else if (selected.value && content.value) {
      const { index, hash } = selected.value
      await props.repo.run(action, action === 'stash-branch'
        ? { index, hash, name: branch.value, confirmed: true }
        : { index, hash, restoreIndex: restoreIndex.value })
    }
  } catch (failure) {
    failed.value = failure instanceof Error ? failure.message : 'O Git recusou a alteração no stash.'
  } finally {
    pending.value = false
  }
}

watch([() => props.repo.status, () => props.active], ([next, active], [previous]) => {
  if (!active) {
    if (loading.value || next !== previous) entries.value = []
    cancel()
  } else if (next !== previous || !entries.value.length) list()
}, { immediate: true })
</script>

<template>
  <div class="stash">
    <form v-if="repo.status.head && changes.length" @submit.prevent="submit('stash-push')">
      <label>Mensagem do stash
        <input v-model.trim="message" maxlength="4000" placeholder="Opcional" />
      </label>
      <label v-if="newFiles" class="check"><input v-model="untracked" type="checkbox" />Incluir arquivos não rastreados</label>
      <small>Guardar e retirar do disco · {{ tracked }} {{ tracked === 1 ? 'rastreado' : 'rastreados' }}
        <template v-if="untracked && newFiles"> e {{ newFiles }} {{ newFiles === 1 ? 'novo' : 'novos' }}</template>
      </small>
      <button type="submit" class="git-action" :disabled="disabled || (!tracked && !untracked)">Guardar alterações</button>
    </form>
    <small v-else>{{ repo.status.head ? 'Nada para guardar no momento.' : 'O stash requer o primeiro commit.' }}</small>
    <p v-if="failed" role="alert">{{ failed }}</p>
    <div class="git-line heading">
      <strong>Entradas guardadas</strong>
      <button type="button" class="git-action" :disabled="disabled" @click="list">Atualizar</button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading" role="status">Consultando stash…</p>
    <p v-else-if="!error && !entries.length">Nenhum stash local.</p>
    <div v-for="entry in entries" :key="entry.index" class="entry">
      <button type="button" class="name" :aria-expanded="selected === entry" :disabled="disabled" @click="expand(entry)">
        <ChevronDown :size="14" aria-hidden="true" />
        <span><b>stash@{{ '{' + entry.index + '}' }}</b> · {{ entry.subject }}
          <small>{{ entry.hash.slice(0, 8) }} · {{ new Date(entry.date).toLocaleString('pt-BR') }}</small>
        </span>
      </button>
      <template v-if="entry === selected && content">
        <div v-for="group in groups" :key="group.name" class="group">
          <strong>{{ group.name }}</strong>
          <p v-if="group.layer.truncated" class="git-warning">Lista parcial de arquivos.</p>
          <GitFileList :repo="repo" :files="group.layer.files" :versions="group.versions" />
        </div>
        <p v-if="!groups.length">Nenhuma diferença nesta entrada.</p>
        <div v-if="!operation" class="options">
          <button v-for="(label, action) in choices" :key="action" type="button" class="git-action"
            :class="{ remove: action === 'stash-drop' }" :disabled="disabled" @click="operation = action">{{ label }}…</button>
        </div>
        <div v-else class="confirm">
          <p v-if="operation === 'stash-drop'" class="git-warning">Excluir esta entrada da pilha sem recuperar seus arquivos?</p>
          <template v-else-if="operation === 'stash-branch'">
            <p>Criar e abrir uma branch na base original, aplicar os arquivos e restaurar o preparo. O stash será mantido.</p>
            <label>Nome da nova branch<input v-model.trim="branch" maxlength="240" /></label>
            <p v-if="changes.length" class="git-warning">Guarde as alterações locais antes de mudar de branch.</p>
          </template>
          <template v-else>
            <p>Aplicar em {{ repo.status.branch || 'HEAD destacado' }}? A entrada
              {{ operation === 'stash-pop' ? 'só será removida em caso de sucesso' : 'será mantida' }}.</p>
            <label class="check"><input v-model="restoreIndex" type="checkbox" />Restaurar também a preparação</label>
          </template>
          <div class="options">
            <button type="button" :disabled="disabled" @click="operation = undefined">Cancelar</button>
            <button type="button" class="git-action" :class="{ remove: operation === 'stash-drop' }"
              :disabled="disabled || (operation === 'stash-branch' && (!branch || !!changes.length))"
              @click="submit(operation)">{{ choices[operation] }}</button>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.stash, form, label, .confirm { display: grid; min-width: 0; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
.heading { justify-content: space-between; flex-wrap: wrap }
.heading .git-action { margin: 0 }
form { padding-bottom: var(--space-2); border-bottom: 1px solid var(--line) }
form .git-action { background: var(--wash); width: 100% }
.check { display: flex; align-items: center; gap: var(--space-2); min-height: var(--git-control) }
.check input[type=checkbox] { flex: none; width: 1rem; height: 1rem; min-height: 0; min-width: 0; accent-color: var(--primary) }
.name { display: flex; gap: var(--space-1); align-items: center; text-align: start; min-height: var(--git-control);
  width: 100%; padding-block: var(--space-1); border-top: 1px solid var(--line) }
.name[aria-expanded=false] svg { transform: rotate(-90deg) }
.name:hover { background: var(--hover) }
.name svg { flex: none }
.name small { display: block }
.group { margin-block: var(--space-2) }
.options { display: flex; flex-wrap: wrap; gap: var(--space-half); justify-content: space-between }
.options .git-action { margin: 0; text-align: start }
.options .remove, [role=alert] { color: var(--red) }
</style>
