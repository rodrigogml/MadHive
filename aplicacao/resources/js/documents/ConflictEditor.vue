<script setup lang="ts">
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { ArrowDown, ArrowUp, Check, FileCheck, Redo2, Save, Undo2 } from '@lucide/vue'
import { saveAsKey, type DocumentEdit, type DocumentId } from './useDocumentWindows'
import { conflictBlocks, conflictLines, type ConflictChoice, type ConflictSession } from './editorConflict'
import type { Indentation } from './editorIndentation'
import SourceEditor from './SourceEditor.vue'

const props = defineProps<{ tabId: DocumentId; conflict: ConflictSession; active: boolean; savingAll: boolean }>()
const emit = defineEmits<{ editing: [edit?: DocumentEdit] }>()
const saveAs = inject(saveAsKey)!
const editor = ref<InstanceType<typeof SourceEditor>>()
const dialog = ref<HTMLDialogElement>()
const heading = useId()
const indentation = ref<Indentation>({ mode: 'auto', width: 4 })
const sides = ['ours', 'base', 'theirs'] as const
type Side = typeof sides[number]
const focus = ref<Side>('ours')
const initial = computed(() => props.conflict.result.text ?? props.conflict.ours.text ?? props.conflict.theirs.text ?? '')
const draft = ref(initial.value)
const revision = ref(0)
const parsed = computed(() => conflictBlocks(draft.value))
const index = ref(0)
const count = computed(() => parsed.value.blocks.length)
const current = computed(() => parsed.value.blocks[index.value])
const full = ref(false)
const snippet = computed(() => !full.value && current.value)
const saving = ref(false)
const pending = ref(false)
const failure = ref('')
const done = ref('')
const dirty = computed(() => !done.value && draft.value !== initial.value)
const locked = computed(() => !!done.value || saving.value || pending.value || props.savingAll)
const choice = ref<ConflictChoice>('text')
const mode = ref('')
const unresolved = computed(() => count.value > 0 || parsed.value.malformed)
const selected = ref<Partial<Record<Side, string>>>({})
const lines = computed(() => sides.map(side => selected.value[side] ?? '').join(''))
const finalText = computed(() => {
  if (choice.value === 'delete') return null
  if (choice.value === 'text') return draft.value
  if (choice.value === 'disk') return props.conflict.result.text
  return props.conflict[choice.value].text
})
const choices = computed(() => {
  const { ours, theirs, canUseDisk, editable } = props.conflict
  const options: { id: ConflictChoice; label: string }[] = []
  if (editable) options.push({ id: 'text', label: 'Resultado editado' })
  if (ours.mode && ours.mode !== '120000') options.push({ id: 'ours', label: 'Arquivo de ' + ours.label })
  if (theirs.mode && theirs.mode !== '120000') options.push({ id: 'theirs', label: 'Arquivo de ' + theirs.label })
  if (canUseDisk && !editable) options.push({ id: 'disk', label: 'Versão atual do disco' })
  options.push({ id: 'delete', label: 'Excluir este caminho' })
  return options
})
const display = computed(() => sides.map(id => {
  const side = props.conflict[id]
  const part = snippet.value ? snippet.value[id] : undefined
  return { ...side, id, text: part ?? side.text, part: part !== undefined }
}))

function jump(next: number) {
  index.value = (next + count.value) % count.value
  full.value = false
  editor.value?.goToOffset(current.value.from)
}

watch(count, length => { index.value = Math.max(0, Math.min(index.value, length - 1)) }, { flush: 'sync' })
watch(display, () => { selected.value = {} })
watch(() => props.conflict, () => {
  // A mesma revisão pode ser reaberta para renovar o estado do repositório.
  // Uma edição pendente acompanha a aba, inclusive ao resolver outro arquivo primeiro.
  if (done.value) {
    draft.value = initial.value
    index.value = 0
    full.value = false
  }
  done.value = failure.value = ''
})
watch(editor, view => {
  if (view && current.value && props.active) view.goToOffset(current.value.from)
}, { flush: 'post' })

function selectLines(side: Side, text: string, event: Event) {
  const field = event.target as HTMLTextAreaElement
  selected.value[side] = conflictLines(text, field.selectionStart, field.selectionEnd)
}

function useText(insert: string, part: boolean) {
  if (!editor.value || locked.value) return
  const { from, to } = part && current.value ? current.value : { from: 0, to: draft.value.length }
  if (editor.value.apply([{ from, to, insert }])) {
    failure.value = ''
    nextTick(() => editor.value?.goToOffset(current.value?.from ?? from))
  }
}

function review(option?: ConflictChoice) {
  if (locked.value) return
  failure.value = ''
  choice.value = option ?? choices.value[0].id
  mode.value = [props.conflict.result, props.conflict.ours, props.conflict.theirs]
    .find(side => side.mode === '100644' || side.mode === '100755')?.mode ?? '100644'
  nextTick(() => dialog.value?.showModal())
}

async function submit() {
  if (locked.value || (choice.value === 'text' && unresolved.value)) return
  failure.value = ''
  pending.value = true
  try {
    const edit = choice.value === 'text'
    done.value = await props.conflict.apply(choice.value, edit ? draft.value : undefined, edit ? mode.value : undefined)
    dialog.value?.close()
  } catch (reason) {
    failure.value = reason instanceof Error ? reason.message : 'Não foi possível marcar a resolução.'
  } finally {
    pending.value = false
  }
}

// Salvar uma cópia permite guardar trabalho incompleto sem marcar o arquivo como resolvido.
async function saveCopy() {
  if (pending.value || saving.value || done.value) return false
  failure.value = ''
  saving.value = true
  try {
    const bom = draft.value.startsWith('\uFEFF')
    const content = await saveAs(props.tabId, draft.value.slice(bom ? 1 : 0), bom)
    return !!content
  } catch (reason) {
    failure.value = reason instanceof Error ? reason.message : 'Não foi possível guardar a cópia.'
    return false
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (!props.conflict.editable) return
  emit('editing', {
    get dirty() { return dirty.value },
    get saving() { return saving.value },
    get error() { return failure.value },
    save: saveCopy,
    finish() {
      if (!dirty.value) return
      draft.value = initial.value
      revision.value++
    },
  })
})
// Salvar como troca esta vista pelo leitor antes de a promessa de gravação terminar.
onBeforeUnmount(() => emit('editing', undefined))
</script>

<template>
  <section class="conflict-editor" aria-label="Resolver conflito no MadEditor">
    <header>
      <div class="toolbar">
        <strong>{{ conflict.operation ?? 'Conflito' }} · {{ conflict.kind }}</strong>
        <div v-if="count && !done" class="navigation">
          <button type="button" aria-label="Conflito anterior" title="Conflito anterior" :disabled="count < 2" @click="jump(index - 1)">
            <ArrowUp :size="16" />
          </button>
          <button type="button" title="Ir ao conflito" @click="jump(index)">Trecho {{ index + 1 }} de {{ count }}</button>
          <button type="button" aria-label="Próximo conflito" title="Próximo conflito" :disabled="count < 2" @click="jump(index + 1)">
            <ArrowDown :size="16" />
          </button>
        </div>
        <button v-if="count && !done" type="button" :aria-pressed="full" @click="full = !full">
          {{ full ? 'Ver trecho' : 'Arquivos inteiros' }}
        </button>
        <button v-if="!done" type="button" class="primary" :disabled="locked" @click="review()">
          <FileCheck :size="16" /> Marcar resolução
        </button>
      </div>
      <p v-if="done" role="status" class="success">{{ done }}</p>
      <p v-else-if="failure && !dialog?.open" role="alert">{{ failure }}</p>
      <p v-else-if="conflict.kind === 'Exclusão ou renomeação'">Confira cada nome em conflito. Mantenha o caminho desejado e exclua o antigo.</p>
      <nav aria-label="Versões em conflito">
        <button v-for="side in display" :key="side.id" type="button" :aria-pressed="focus === side.id" @click="focus = side.id">
          {{ side.label }}
        </button>
      </nav>
    </header>
    <div class="origins" :class="{ expanded: done ? finalText === null : !conflict.editable }">
      <div v-for="side in display" :key="side.id" class="origin" :class="[side.id, { focused: focus === side.id }]">
        <div class="row">
          <strong>{{ side.label }}</strong>
          <small v-if="side.mode">{{ side.mode }}</small>
          <button v-if="!done && conflict.editable && side.text !== null && (!snippet || side.part)" type="button"
            :disabled="locked" :aria-label="(side.part ? 'Usar trecho de ' : 'Usar arquivo de ') + side.label"
            @click="useText(side.text, side.part)">
            <Check :size="15" /> {{ side.part ? 'Usar trecho' : 'Usar arquivo' }}
          </button>
          <small v-else-if="snippet && !side.part && side.text !== null">Arquivo inteiro</small>
        </div>
        <textarea v-if="side.text !== null" :key="index + '-' + full" readonly spellcheck="false" :aria-label="side.label"
          :value="side.text" placeholder="Trecho vazio" @select="selectLines(side.id, side.text, $event)" />
        <p v-else>{{ side.notice || (side.mode ? 'Sem prévia de texto' : 'Arquivo ausente') }}</p>
        <small v-if="side.hash && side.text === null"><bdi>{{ side.hash }}</bdi></small>
      </div>
    </div>
    <template v-if="done && finalText !== null">
      <div class="result"><strong>Resultado preparado</strong></div>
      <textarea :value="finalText" readonly spellcheck="false" aria-label="Resultado preparado" />
    </template>
    <template v-if="conflict.editable && !done">
      <div class="result">
        <strong>Resultado{{ dirty ? ' · não salvo' : '' }}</strong>
        <button type="button" aria-label="Desfazer" title="Desfazer" :disabled="locked || !editor?.canUndo" @click="editor?.undo()"><Undo2 :size="16" /></button>
        <button type="button" aria-label="Refazer" title="Refazer" :disabled="locked || !editor?.canRedo" @click="editor?.redo()"><Redo2 :size="16" /></button>
        <button v-if="snippet" type="button" :disabled="locked" @click="useText(snippet.ours + snippet.theirs, true)">Usar ambos</button>
        <button v-if="current && lines" type="button" :disabled="locked" @click="useText(lines, true)">Usar linhas selecionadas</button>
        <button type="button" :disabled="locked" title="Salvar como outro arquivo sem marcar resolução" @click="saveCopy">
          <Save :size="15" /> Salvar como
        </button>
      </div>
      <SourceEditor ref="editor" :key="revision" :text="initial" :name="conflict.path" :active="active" :wrap="true"
        v-model:indent="indentation" :numbers="true" :marks="false" :saving="locked" @change="draft = $event" @save="saveCopy" />
    </template>
    <dialog ref="dialog" :aria-labelledby="heading" @cancel="pending && $event.preventDefault()">
      <form @submit.prevent="submit">
        <h3 :id="heading">Marcar como resolvido</h3>
        <strong><bdi>{{ conflict.path }}</bdi></strong>
        <label>Versão final
          <select v-model="choice" :disabled="pending">
            <option v-for="option in choices" :key="option.id" :value="option.id">{{ option.label }}</option>
          </select>
        </label>
        <label v-if="choice === 'text'">Modo
          <select v-model="mode" :disabled="pending">
            <option value="100644">Arquivo normal · 100644</option>
            <option value="100755">Executável · 100755</option>
          </select>
        </label>
        <p v-if="choice === 'text' && unresolved" role="alert">Ainda há marcadores de conflito. Revise o resultado antes de confirmar.</p>
        <p v-else-if="choice === 'delete' && conflict.kind === 'Submódulo'" class="danger">
          O ponteiro do submódulo será retirado do índice. A pasta local será mantida.
        </p>
        <p v-else-if="choice === 'delete'" class="danger">O caminho será removido do índice e do disco. A remoção ficará preparada.</p>
        <p v-else-if="conflict.kind === 'Submódulo'">A referência escolhida ficará preparada no índice. A pasta do submódulo será mantida.</p>
        <p v-else>A versão escolhida substituirá o arquivo no disco e entrará na preparação do Git.</p>
        <p v-if="dirty && choice !== 'text'" class="danger">O resultado editado nesta aba será descartado.</p>
        <p v-if="failure" role="alert">{{ failure }}</p>
        <footer>
          <button type="button" :disabled="pending" @click="dialog?.close()">Cancelar</button>
          <button type="submit" class="primary" :disabled="pending || (choice === 'text' && unresolved)">Confirmar resolução</button>
        </footer>
      </form>
    </dialog>
  </section>
</template>

<style scoped>
.conflict-editor {
  flex: 1; min-width: 0; min-height: 0; display: flex; flex-direction: column; color: var(--sub);
  background: var(--paper); font-size: var(--font-size-sm); container-type: inline-size; overflow-y: auto; overflow-wrap: anywhere;
}
header, .result { flex: none; padding: var(--space-1) var(--space-2); background: var(--surface); border-bottom: 1px solid var(--line) }
.toolbar, .row, .result, footer, nav, .navigation, button { display: flex; gap: var(--space-1); align-items: center }
.toolbar, .row, .result, footer { flex-wrap: wrap }
strong, h3 { color: var(--text) }
button { min-height: var(--control-md); border-radius: var(--radius-sm); padding: var(--space-1) var(--space-2); justify-content: center }
button:hover:enabled { background: var(--hover) }
.primary { background: var(--wash); color: var(--accent); font-weight: 600 }
.toolbar .primary, .result button:last-child, .row button { margin-left: auto }
.danger, [role=alert] { color: var(--red) }
.success { color: var(--green) }
.origins { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); flex: 0 0 38%; min-height: 8rem }
.origins.expanded { flex: 1 }
.origin { display: flex; flex-direction: column; min-width: 0; min-height: 0; border-bottom: 1px solid var(--line); overflow: auto }
.origin + .origin { border-left: 1px solid var(--line) }
.ours { border-top: 2px solid var(--blue) }
.base { border-top: 2px solid var(--muted) }
.theirs { border-top: 2px solid var(--green) }
.row, .origin p, .origin small { padding: var(--space-1) var(--space-2); font-size: var(--font-size-xs) }
.row { min-height: var(--control-lg); flex: none }
textarea {
  display: block; flex: 1; border: none; resize: none; min-height: 3rem; color: var(--text);
  background: var(--paper); font: var(--font-size-sm)/1.6 var(--mono); padding: var(--space-2); white-space: pre-wrap;
}
.conflict-editor :deep(.source-editor) { min-height: 8rem; container-type: inline-size }
dialog {
  width: min(28rem, 94vw); max-height: 90dvh; color: var(--text); margin: auto; background: var(--paper);
  border-radius: var(--radius-md); box-shadow: var(--shadow-float); border: 1px solid var(--edge); padding: var(--space-4);
}
form, label { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) }
form { gap: var(--space-3) }
footer { justify-content: end }
nav { display: none }
@container (max-width: 42rem) {
  .origins { grid-template-columns: minmax(0, 1fr); flex-basis: 30% }
  .origin:not(.focused) { display: none }
  nav { display: flex; margin-top: var(--space-1); overflow-x: auto }
  nav button { flex: 1; min-width: 0; font-size: var(--font-size-xs); padding: var(--space-1) }
  nav button[aria-pressed=true] { color: var(--accent); background: var(--wash) }
  .row strong { display: none }
  .toolbar, .result { font-size: var(--font-size-xs) }
}
</style>
