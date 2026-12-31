<script setup lang="ts">
import { computed, nextTick, ref, shallowRef } from 'vue'
import { iconFor } from '../iconography/symbols'
import type { DocumentId, DocumentSession, EditedTab, ProtectEdits } from './useDocumentWindows'

const props = defineProps<{ session: DocumentSession }>()
const Save = iconFor('save-document')
const SaveAll = iconFor('save-all-documents')
const dialog = ref<HTMLDialogElement>()
const action = ref('')
const items = shallowRef<EditedTab[]>([])
const remaining = computed(() => items.value.filter(item => item.edit.dirty))
const discard = ref<DocumentId[]>([])
const busy = props.session.saving
const error = ref('')
let decide: ((ok: boolean) => void) | undefined

const protect: ProtectEdits = async (reason, scope) => {
  if (decide || busy.value) return false
  const affected = props.session.editedTabs(scope)
  if (affected.some(item => item.edit.dirty)) {
    action.value = reason
    items.value = affected
    discard.value = []
    error.value = ''
    const approved = await new Promise<boolean>(resolve => {
      decide = resolve
      nextTick(() => dialog.value?.showModal())
    })
    items.value = []
    if (!approved) return false
  }
  for (const item of affected) item.edit.finish()
  return true
}

function finish(ok: boolean) {
  if (busy.value) return
  dialog.value?.close()
  decide?.(ok)
  decide = undefined
}

// Só descarta as escolhas explícitas depois que todas as gravações pedidas forem confirmadas.
async function save() {
  if (busy.value) return
  error.value = ''
  const selected = remaining.value.length > 1 ? discard.value : []
  const result = await props.session.savePending(remaining.value.filter(item => !selected.includes(item.id)))
  if (!result) return
  if (result.stopped?.error) {
    error.value = result.stopped.title + ' — ' + result.stopped.error
    return
  }
  finish(!result.stopped)
}
defineExpose({ protect })
</script>

<template>
  <dialog ref="dialog" aria-labelledby="edits-title" aria-describedby="edits-question"
    @cancel.prevent="finish(false)">
    <div class="pending-edits">
      <h2 id="edits-title">Alterações não salvas</h2>
      <p id="edits-question">Deseja salvar as alterações antes de {{ action }}?</p>
      <ul>
        <li v-for="item in remaining" :key="item.id">
          <bdi>{{ item.title }}</bdi>
          <label v-if="remaining.length > 1">
            <input v-model="discard" type="checkbox" :disabled="busy" :value="item.id"
              :aria-label="'Descartar ' + item.title"> Descartar
          </label>
        </li>
      </ul>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <footer>
        <button type="button" autofocus :disabled="busy" @click="finish(false)">Cancelar</button>
        <button type="button" class="discard" :disabled="busy" @click="finish(true)">
          {{ remaining.length > 1 ? 'Descartar todos' : 'Descartar' }}
        </button>
        <button type="button" class="save" :disabled="busy" @click="save">
          <component :is="remaining.length > 1 ? SaveAll : Save" :size="16" aria-hidden="true" />
          {{ busy ? 'Salvando…' : discard.length && remaining.length > 1 ? 'Confirmar escolhas' : remaining.length > 1 ? 'Salvar todos' : 'Salvar' }}
        </button>
      </footer>
    </div>
  </dialog>
</template>

<style scoped>
dialog { width: min(33rem, 94vw); max-width: none; padding: 0; background: var(--paper); box-shadow: var(--shadow-float) }
dialog::backdrop { background: var(--backdrop) }
.pending-edits { display: grid; gap: var(--space-3); padding: var(--space-4); overflow-wrap: anywhere }
h2 { font-size: var(--font-size-lg) }
ul { max-height: 36dvh; overflow: auto; padding: 0; background: var(--surface); border-radius: var(--radius-md) }
li, label, footer, button { display: flex; align-items: center; gap: var(--space-2) }
li { padding: var(--space-3); justify-content: space-between }
li + li { border-top: 1px solid var(--line) }
label { color: var(--muted); font-size: var(--font-size-sm) }
footer { flex-wrap: wrap; justify-content: flex-end }
button { min-height: var(--control-lg); padding-inline: var(--space-3); font-weight: 600; background: var(--surface) }
button:hover { background: var(--hover) }
.save { background: var(--primary); color: var(--on-primary) }
.discard, .error { color: var(--red) }
</style>
