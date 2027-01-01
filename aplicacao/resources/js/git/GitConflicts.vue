<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { GitMerge, PanelsTopLeft } from '@lucide/vue'
import type { ConflictDetail } from '../documents/editorConflict'
import type { GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'

const props = defineProps<{ repo: GitPanelContext; active: boolean }>()
const { run, loading, error, cancel } = useGitRequest()
const items = computed(() => props.repo.status.changes.filter(change => change.conflict))
const operation = computed(() => props.repo.status.operation)
const managed = computed(() => ['Merge', 'Rebase', 'Cherry-pick', 'Revert'].includes(operation.value ?? ''))
const expanded = ref(false)
const pending = ref(false)
const busy = computed(() => props.repo.busy || loading.value || pending.value)
const dialog = ref<HTMLDialogElement>()
const title = useId()
const selected = ref<'continue' | 'skip' | 'abort'>('continue')
const failure = ref('')
const labels = { continue: 'Continuar', skip: 'Pular commit', abort: 'Abortar' }

function open(path: string) {
  if (busy.value) return
  const repo = props.repo
  const root = repo.status.root
  const name = root ? root + '/' + path : path
  failure.value = ''
  void run(signal => repo.query<ConflictDetail>('conflict-detail', { path }, signal), detail => {
    repo.openConflict({
      projectId: repo.project, key: JSON.stringify(['conflict', root, path, detail.review]),
      before: { ...detail.ours, name }, after: { ...detail.theirs, name },
      conflict: {
        ...detail, root,
        async apply(choice, text, mode) {
          // Resolver outra aba renova a versão global. A revisão individual continua obrigatória.
          const live = props.repo
          if (live.project !== repo.project || live.status.root !== root) {
            throw new Error('Volte ao repositório de origem e abra o conflito novamente.')
          }
          const result = await live.run('conflict-resolve', { path, review: detail.review, confirmed: true, choice, text, mode })
          return result.message || 'Conflito resolvido. Confira a preparação no painel Git.'
        },
      },
    })
  })
}

function review(action: typeof selected.value) {
  if (busy.value) return
  failure.value = ''
  selected.value = action
  nextTick(() => dialog.value?.showModal())
}

async function submit() {
  if (busy.value) return
  dialog.value?.close()
  pending.value = true
  try {
    await props.repo.run('operation-' + selected.value, { confirmed: true })
  } catch (reason) {
    failure.value = reason instanceof Error ? reason.message : 'Não foi possível concluir a operação.'
  } finally {
    pending.value = false
  }
}

watch(() => props.repo.status, () => {
  dialog.value?.close()
  cancel()
  failure.value = ''
})
watch(() => props.active, active => { if (!active) cancel() })
</script>

<template>
  <section v-if="managed || items.length" class="conflict-center" aria-label="Central de conflitos">
    <header>
      <GitMerge :size="16" aria-hidden="true" />
      <strong>{{ managed ? operation + ' em andamento' : 'Conflitos' }}</strong>
      <span v-if="items.length" class="git-count">{{ items.length }}{{ repo.status.truncated ? '+' : '' }}</span>
    </header>
    <p v-if="items.length">Resolva cada arquivo no MadEditor.</p>
    <p v-else-if="repo.status.truncated">A lista está incompleta. Confira os arquivos pendentes antes de continuar.</p>
    <p v-else>Sem conflitos pendentes. Revise o preparo antes de continuar.</p>
    <div v-if="items.length" class="paths">
      <button v-for="item in expanded ? items : items.slice(0, 4)" :key="item.path" type="button"
        :aria-label="'Resolver · ' + item.path" :disabled="busy" @click="open(item.path)">
        <PanelsTopLeft :size="15" aria-hidden="true" /><bdi>{{ item.path }}</bdi>
      </button>
      <button v-if="items.length > 4" type="button" :aria-expanded="expanded" @click="expanded = !expanded">
        {{ expanded ? 'Mostrar menos' : 'Mostrar todos (' + items.length + ')' }}
      </button>
    </div>
    <div v-if="managed" class="actions">
      <button type="button" class="primary" :disabled="busy || !!items.length" @click="review('continue')">Continuar</button>
      <button v-if="operation !== 'Merge'" type="button" :disabled="busy" @click="review('skip')">Pular commit</button>
      <button type="button" class="danger" :disabled="busy" @click="review('abort')">Abortar</button>
    </div>
    <p v-if="loading || pending" role="status">{{ loading ? 'Lendo as versões…' : 'Atualizando o repositório…' }}</p>
    <p v-if="failure || error" class="danger" role="alert">{{ failure || error }}</p>
    <dialog ref="dialog" :aria-labelledby="title" @keydown.esc.stop>
      <h3 :id="title">{{ labels[selected] }} · {{ operation }}</h3>
      <p v-if="selected === 'abort'">
        O Git tentará voltar ao estado anterior à integração. Resoluções e alterações feitas durante a operação
        poderão ser perdidas no índice e no disco.
      </p>
      <p v-else-if="selected === 'skip'">
        O Git seguirá sem aplicar este commit. As alterações dele e as resoluções pendentes serão descartadas.
      </p>
      <p v-else-if="operation === 'Rebase'">
        O Git gravará a resolução preparada e retomará a aplicação dos commits. Podem surgir outros conflitos.
      </p>
      <p v-else>O Git criará um commit de {{ operation?.toLowerCase() }} com todas as alterações preparadas, incluindo as resoluções.</p>
      <div class="actions">
        <button type="button" autofocus @click="dialog?.close()">Cancelar</button>
        <button type="button" :class="selected === 'continue' ? 'primary' : 'danger'" @click="submit">{{ labels[selected] }}</button>
      </div>
    </dialog>
  </section>
</template>

<style scoped>
.conflict-center { border-bottom: 1px solid var(--line); padding: var(--space-2) var(--space-3); font-size: var(--font-size-sm); background: var(--surface) }
header, button, .actions { display: flex; align-items: center; gap: var(--space-2) }
svg { flex: none; color: var(--accent) }
p { margin-block: var(--space-2); color: var(--sub) }
button { min-height: var(--git-control); padding: var(--space-1) var(--space-2); text-align: start; border-radius: var(--radius-sm) }
button:hover:enabled { background: var(--hover) }
.paths { max-height: 28dvh; overflow-y: auto; padding-block: var(--space-1); background: var(--paper); border-radius: var(--radius-sm) }
.paths button { width: 100% }
.actions { flex-wrap: wrap; gap: var(--space-1); margin-top: var(--space-2) }
.primary { background: var(--wash); color: var(--accent); font-weight: 600 }
.danger { color: var(--red) }
dialog {
  width: min(26rem, 92vw); color: var(--text); margin: auto; background: var(--paper); border-radius: var(--radius-md);
  box-shadow: var(--shadow-float); border: 1px solid var(--edge); padding: var(--space-4); line-height: 1.5;
}
dialog .actions { justify-content: end }
dialog::backdrop { background: var(--backdrop) }
</style>
