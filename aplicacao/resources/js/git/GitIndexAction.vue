<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import FloatingNotice from '../workspace/FloatingNotice.vue'
import type { GitPanelContext } from './gitPanel'
import { useDiskReview } from './useGitRequest'

type Operation = 'stage' | 'unstage' | 'restore'
type Request = { action: Operation; paths: string[]; from?: string }
const props = defineProps<{ repo: GitPanelContext }>()
const dialog = ref<HTMLDialogElement>()
const { review, version, loading, error: diskError, cancel } = useDiskReview()
const heading = useId()
const request = ref<Request>()
const error = ref('')
const staged = computed(() => new Set(props.repo.status.changes
  .filter(change => change.x !== '.' && change.y !== '.' && !['?', '!'].includes(change.x)).map(change => change.path)))
const labels = { stage: 'Preparar', unstage: 'Retirar do preparo', restore: 'Restaurar no disco' }
const hasDraft = computed(() => request.value?.paths.some(path => props.repo.dirty.has(path)))
const hasPartial = computed(() => request.value?.paths.some(path => staged.value.has(path)))

function apply(action: Operation, paths: string[], from?: string) {
  if (props.repo.busy || !paths.length) return
  error.value = ''
  request.value = { action, paths, from }
  if (action === 'restore') review(props.repo, paths)
  if (action === 'restore' || hasPartial.value || (action === 'stage' && hasDraft.value)) {
    void nextTick(() => { if (request.value) dialog.value?.showModal() })
  } else void submit()
}

async function submit() {
  if (!request.value || props.repo.busy) return
  const { action, paths, from } = request.value
  if (action === 'restore' && !version.value) return
  dialog.value?.close()
  request.value = undefined
  try {
    await props.repo.run(action, { paths, ...(action === 'restore' && { confirmed: true, from, diskVersion: version.value }) })
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : 'Não foi possível concluir a operação.'
  }
}

watch(() => props.repo.status, () => {
  dialog.value?.close()
  request.value = undefined
  error.value = ''
})
defineExpose({ apply })
</script>

<template>
  <dialog ref="dialog" class="index-action" :aria-labelledby="heading" @keydown.esc.stop @close="cancel">
    <template v-if="request">
      <h2 :id="heading">{{ labels[request.action] }}</h2>
      <p v-if="request.action === 'restore'">
        A versão {{ request.from ? 'do commit ' + request.from.slice(0, 8) : 'preparada' }} substituirá o conteúdo no disco.
        Alterações locais poderão ser perdidas. O índice permanecerá intacto.
      </p>
      <p v-else-if="hasPartial">
        Há alterações parcialmente preparadas. {{ request.action === 'stage'
          ? 'A versão salva no disco substituirá a preparada.'
          : 'A versão preparada será retirada do índice. O arquivo no disco não mudará.' }}
        Trechos presentes apenas no índice poderão ser perdidos.
      </p>
      <p v-if="hasDraft && request.action === 'stage'">Só o que está salvo no disco será preparado. Há rascunhos no MadEditor.</p>
      <ul><li v-for="path in request.paths" :key="path"><bdi>{{ path }}</bdi></li></ul>
      <p v-if="loading" role="status">Conferindo o destino…</p>
      <p v-else-if="diskError" role="alert">{{ diskError }}</p>
      <div class="controls">
        <button type="button" autofocus @click="dialog?.close()">Cancelar</button>
        <button type="button" class="action" :disabled="repo.busy || (request.action === 'restore' && !version)"
          @click="submit">{{ labels[request.action] }}</button>
      </div>
    </template>
  </dialog>
  <FloatingNotice :message="error" error @dismiss="error = ''" />
</template>

<style scoped>
.index-action {
  width: min(28rem, 100% - 2rem); padding: var(--space-4); border-radius: var(--radius-lg);
  background: var(--paper); border: 1px solid var(--edge); color: var(--text);
  margin: auto; box-shadow: var(--shadow-float); overflow-wrap: anywhere;
}
.index-action::backdrop { background: var(--backdrop) }
h2 { font-size: var(--font-size-lg) }
p, ul { margin-block: var(--space-2); color: var(--sub) }
ul { max-height: 30dvh; overflow: auto; padding-inline-start: var(--space-4) }
.controls { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-2); margin-top: var(--space-4) }
button { min-height: var(--git-control); padding: var(--space-2) var(--space-3) }
.controls button:hover { background: var(--hover) }
.controls .action { color: var(--on-primary); background: var(--primary); font-weight: 600 }
.controls .action:hover { background: var(--primary-hover) }
</style>
