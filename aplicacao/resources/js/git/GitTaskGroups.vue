<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { FileDiff, FolderGit2, ListChecks, Trash2 } from '@lucide/vue'
import type { GitPanelContext } from './gitPanel'
import { hunkSides } from './gitPatch'
import { useGitRequest } from './useGitRequest'

type Hunk = {
  id: string; path: string; body: string; task: string; before: number; after: number; added: number; removed: number
}
type Board = {
  revision: string; tasks: { id: string; name: string }[]; hunks: Hunk[]; blocked: string[]; truncated: boolean
  restore: { task: string; previous: string[]; token: string } | null
}
type Preview = {
  task: string; review: string; previous: string[]
  files: { path: string; change: 'create' | 'modify' | 'delete'; added: number; removed: number }[]
}

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const { loading, error, run, cancel } = useGitRequest()
const board = ref<Board>()
const selected = ref<string[]>([])
const name = ref('')
const destination = ref('')
const removing = ref('')
const restoring = ref(false)
const preview = ref<Preview & { id: string }>()
const busy = computed(() => props.repo.busy || loading.value)
const groups = computed(() => {
  if (!board.value) return []
  const { tasks, hunks } = board.value
  return [{ id: '', name: 'Sem tarefa' }, ...tasks].map(task => ({
    ...task, hunks: hunks.filter(hunk => hunk.task === task.id),
  }))
})

watch([() => props.active, () => props.repo.status], ([active, status], [, previous]) => {
  if (status !== previous) {
    board.value = undefined
    preview.value = undefined
    selected.value = []
    removing.value = ''
    restoring.value = false
  }
  if (!active) cancel()
  else if (!board.value) {
    void run(signal => props.repo.query<Board>('task-list', {}, signal), result => {
      board.value = result
      if (!result.tasks.some(task => task.id === destination.value)) destination.value = result.tasks[0]?.id ?? ''
    })
  }
}, { immediate: true })

async function change(action: string, data: Record<string, unknown>) {
  if (!board.value || busy.value) return
  error.value = ''
  try {
    const result = await props.repo.run<{ id?: string }>(action, { revision: board.value.revision, ...data })
    if (action === 'task-create') {
      name.value = ''
      destination.value = result.id ?? ''
    }
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : 'Não foi possível atualizar as tarefas.'
  }
}

function review(id: string) {
  const data = { revision: board.value!.revision, task: id }
  void run(signal => props.repo.query<Preview>('task-preview', data, signal),
    result => { preview.value = { id, ...result } })
}

function compare(hunk: Hunk) {
  const root = props.repo.status.root
  const path = root ? root + '/' + hunk.path : hunk.path
  const sides = hunkSides({ id: 1, title: '', body: hunk.body })
  props.repo.openConflict({
    projectId: props.repo.project, key: JSON.stringify(['task', path, hunk.id]),
    before: { name: path, label: 'HEAD · L' + hunk.before, text: sides.before },
    after: { name: path, label: 'Disco · L' + hunk.after, text: sides.after },
  })
}
</script>

<template>
  <div class="block">
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading" role="status">Conferindo os trechos…</p>
    <template v-if="board">
      <section v-if="preview" class="block box">
        <strong>Prévia do índice · {{ preview.task }}</strong>
        <small>Preparo atual · {{ preview.previous.length }}</small>
        <div v-for="path in preview.previous" :key="path">{{ path }}</div>
        <small>Após preparar · {{ preview.files.length }}</small>
        <div v-for="file in preview.files" :key="file.path">
          {{ file.path }} · {{ { create: 'novo', modify: 'alterado', delete: 'excluído' }[file.change] }}
          <span class="added">+{{ file.added }}</span> <span class="removed">−{{ file.removed }}</span>
        </div>
        <p class="git-warning">Só a tarefa ficará preparada. O disco será preservado. Você poderá restaurar o preparo anterior até mudar o índice ou o commit atual.</p>
        <div class="buttons">
          <button type="button" :disabled="busy" @click="preview = undefined">Cancelar</button>
          <button type="button" class="primary" :disabled="busy"
            @click="change('task-prepare', { task: preview.id, review: preview.review, confirmed: true })">
            Preparar só esta tarefa
          </button>
        </div>
      </section>
      <template v-else>
        <section v-if="board.restore" class="block box">
          <strong>Preparada · {{ board.restore.task }}</strong>
          <template v-if="restoring">
            <p>Restaurar o índice anterior e manter os arquivos no disco?</p>
            <small v-if="!board.restore.previous.length">O preparo ficará vazio.</small>
            <small v-for="path in board.restore.previous" :key="path">{{ path }}</small>
            <div class="buttons">
              <button type="button" :disabled="busy" @click="restoring = false">Cancelar</button>
              <button type="button" class="primary" :disabled="busy"
                @click="change('task-restore', { review: board.restore.token, confirmed: true })">Restaurar índice</button>
            </div>
          </template>
          <div v-else class="buttons">
            <button type="button" :disabled="busy" @click="restoring = true">Desfazer preparo</button>
            <button type="button" class="primary" :disabled="busy" @click="repo.changes()">Revisar e criar commit</button>
          </div>
        </section>
        <small>Organize por assunto os trechos entre HEAD e o disco. O índice só muda ao confirmar o preparo.</small>
        <form class="buttons create" @submit.prevent="change('task-create', { name: name.trim() })">
          <input v-model="name" type="text" maxlength="100" placeholder="Nome da tarefa" aria-label="Nome da tarefa" :disabled="busy">
          <button type="submit" class="primary" :disabled="busy || !name.trim()">Criar tarefa</button>
        </form>
        <p v-if="board.truncated" class="git-warning">Lista parcial. Reduza o conjunto de alterações para conferir todos os trechos.</p>
        <details v-if="board.blocked.length">
          <summary>Fora da seleção por trecho · {{ board.blocked.length }}</summary>
          <small>Confira arquivos binários, protegidos ou incompatíveis em Alterações.</small>
          <div v-for="path in board.blocked" :key="path">{{ path }}</div>
        </details>
        <div v-if="selected.length" class="box buttons move">
          <select v-model="destination" aria-label="Tarefa de destino" :disabled="busy">
            <option value="">Sem tarefa</option>
            <option v-for="task in board.tasks" :key="task.id" :value="task.id">{{ task.name }}</option>
          </select>
          <button type="button" class="primary" :disabled="busy" @click="change('task-assign', { task: destination, ids: selected })">
            Mover trechos ({{ selected.length }})
          </button>
        </div>
      </template>
      <template v-for="group in groups" :key="group.id">
        <section v-if="!preview || preview.id === group.id" class="box" :aria-label="group.name">
          <div class="git-line group-name">
            <ListChecks :size="16" aria-hidden="true" />
            <strong>{{ group.name }}</strong>
            <span class="git-count">{{ group.hunks.length }}</span>
            <template v-if="group.id && !preview">
              <button type="button" class="git-icon" :disabled="busy" :aria-label="'Pasta de trabalho · ' + group.name"
                @click="repo.worktrees(group.name)"><FolderGit2 :size="16" aria-hidden="true" /></button>
              <button type="button" class="git-icon" :disabled="busy" :aria-label="'Remover tarefa · ' + group.name"
                @click="removing = group.id"><Trash2 :size="15" aria-hidden="true" /></button>
            </template>
          </div>
          <div v-if="group.id && removing === group.id && !preview" class="git-warning">
            <p>Remover a tarefa e liberar os trechos? O índice e os arquivos serão preservados.</p>
            <div class="buttons">
              <button type="button" :disabled="busy" @click="removing = ''">Cancelar</button>
              <button type="button" class="danger" :disabled="busy"
                @click="change('task-delete', { task: group.id, confirmed: true })">Remover tarefa</button>
            </div>
          </div>
          <small v-if="!group.hunks.length">{{ group.id ? 'Selecione trechos e mova para esta tarefa.' : 'Nenhum trecho livre.' }}</small>
          <div v-for="hunk in group.hunks" :key="hunk.id" class="git-line hunk">
            <label class="git-line">
              <input v-if="!preview" v-model="selected" type="checkbox" :value="hunk.id" :disabled="busy || !board.tasks.length">
              <span>{{ hunk.path }}<small>L{{ hunk.before }} → L{{ hunk.after }} ·
                <span class="added">+{{ hunk.added }}</span> <span class="removed">−{{ hunk.removed }}</span>
              </small></span>
            </label>
            <button type="button" class="git-icon" :aria-label="'Comparar trecho · ' + hunk.path + ' · L' + hunk.after"
              @click="compare(hunk)"><FileDiff :size="16" aria-hidden="true" /></button>
          </div>
          <button v-if="group.id && group.hunks.length && !board.restore && !preview" type="button"
            class="git-action" :disabled="busy" @click="review(group.id)">Prévia do índice</button>
        </section>
      </template>
    </template>
  </div>
</template>

<style scoped>
.buttons :is(input, select) { flex: 3 1 7rem; width: 0 }
.move { position: sticky; top: 0; background: var(--surface); z-index: 1 }
.group-name strong, .hunk label { flex: 1; min-width: 0 }
.hunk { border-top: 1px solid var(--line); margin-top: var(--space-1); padding-top: var(--space-1) }
.hunk label { cursor: pointer; padding-block: var(--space-half) }
.hunk input { flex: none; accent-color: var(--accent) }
.added { color: var(--green) }
.removed { color: var(--red) }
</style>
