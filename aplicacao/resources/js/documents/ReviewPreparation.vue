<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { FilePenLine, Minus, Plus, Undo2 } from '@lucide/vue'
import type { DocumentComparison } from './useDocumentWindows'
import type { EditorDiff } from './editorDiff'
import { composeChange, withOriginalEndings } from './editorPreparation'

const props = defineProps<{ snapshot: DocumentComparison; diff?: EditorDiff; chunk: number; pages: number }>()
const selected = defineModel<Set<number>>('selected', { required: true })
const dialog = ref<HTMLDialogElement>()
const id = useId()
const editing = ref(false)
const draft = ref('')
const original = ref('')
const busy = ref(false)
const notice = ref('')
const failure = ref('')
const staged = computed(() => props.snapshot.preparation?.source === 'staged')
const canRestore = computed(() => !staged.value && props.snapshot.before.text !== null && props.snapshot.after.text !== null)
const target = computed(() => selected.value.size ? 'seleção (' + selected.value.size + ')' : props.pages > 1 ? 'trecho completo' : 'trecho')

watch(() => props.snapshot, () => {
  selected.value = new Set()
  dialog.value?.close()
  failure.value = ''
  notice.value = ''
})

function content(restore: boolean) {
  return composeChange(props.diff!, props.snapshot.before.text, props.snapshot.after.text, props.chunk,
    selected.value, restore || staged.value)
}

function review(edit: boolean) {
  failure.value = ''
  editing.value = edit
  original.value = edit ? content(false) ?? '' : ''
  draft.value = original.value.replace(/\r\n?/g, '\n')
  nextTick(() => dialog.value?.showModal())
}

async function apply(custom = false) {
  const source = props.snapshot
  if (busy.value || !source.preparation || !props.diff) return
  const restore = custom && !editing.value
  const text = custom && editing.value ? withOriginalEndings(original.value, draft.value) : content(restore)
  notice.value = ''
  failure.value = ''
  busy.value = true
  try {
    const message = await source.preparation.apply(text, restore)
    selected.value = new Set()
    dialog.value?.close()
    notice.value = message
  } catch (error) {
    failure.value = error instanceof Error ? error.message : 'O Git não conseguiu aplicar esta alteração.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="preparation">
    <div v-if="diff?.chunks.length" class="commands">
      <button type="button" class="prepare" :disabled="busy" @click="apply()">
        <component :is="staged ? Minus : Plus" :size="15" />
        {{ staged ? 'Retirar ' + target + ' do preparo' : 'Preparar ' + target }}
      </button>
      <button type="button" :disabled="busy" title="Revisar e editar o texto a preparar" @click="review(true)">
        <FilePenLine :size="15" /> Ajustar preparo
      </button>
      <button v-if="canRestore" type="button" :disabled="busy" @click="review(false)">
        <Undo2 :size="15" /> Restaurar {{ target }}
      </button>
      <button v-if="selected.size" type="button" :disabled="busy" @click="selected = new Set()">Limpar seleção</button>
    </div>
    <p v-if="busy" role="status">Aplicando alteração…</p>
    <p v-else-if="failure && !dialog?.open" role="alert">{{ failure }}</p>
    <p v-else-if="notice" role="status">{{ notice }}</p>
    <dialog ref="dialog" :aria-labelledby="id" @cancel="busy && $event.preventDefault()">
      <form @submit.prevent="apply(true)">
        <h3 :id="id">{{ editing ? 'Ajustar versão preparada' : 'Restaurar no disco' }}</h3>
        <strong>{{ snapshot.after.name }}</strong>
        <template v-if="editing">
          <p>O texto completo abaixo substituirá a versão no índice. O disco e o rascunho serão preservados.</p>
          <textarea v-model="draft" aria-label="Texto a preparar" spellcheck="false" :readonly="busy" />
        </template>
        <p v-else>Substituir {{ selected.size ? 'as linhas marcadas' : 'o trecho completo' }} no disco pela versão do índice?
          As alterações substituídas serão perdidas.</p>
        <p v-if="failure" role="alert">{{ failure }}</p>
        <footer>
          <button type="button" :disabled="busy" @click="dialog?.close()">Cancelar</button>
          <button class="prepare" type="submit" :disabled="busy">{{ editing ? 'Preparar versão' : 'Restaurar no disco' }}</button>
        </footer>
      </form>
    </dialog>
  </div>
</template>

<style scoped>
.preparation { width: 100%; font-size: var(--font-size-xs); color: var(--sub); overflow-wrap: anywhere }
.commands, button, footer { display: flex; align-items: center; gap: var(--space-1); flex-wrap: wrap }
button { padding: var(--space-1) var(--space-2); min-height: var(--control-md); border-radius: var(--radius-sm) }
button:hover { background: var(--hover) }
.prepare { background: var(--wash); color: var(--accent); font-weight: 600 }
[role=alert] { color: var(--red) }
dialog {
  width: min(46rem, 94vw); margin: auto; max-height: 92dvh; color: var(--text); background: var(--paper);
  border: 1px solid var(--edge); border-radius: var(--radius-md); box-shadow: var(--shadow-float);
}
dialog::backdrop { background: var(--backdrop) }
form { padding: var(--space-4); display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); font-size: var(--font-size-sm) }
textarea { min-height: 45dvh; font: var(--font-size-sm)/1.5 var(--mono); background: var(--field); color: var(--text); padding: var(--space-2); white-space: pre; resize: vertical }
footer { justify-content: end }
</style>
