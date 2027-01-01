<script setup lang="ts">
import GitDocumentHistory from '../git/GitDocumentHistory.vue'
import { computed, defineAsyncComponent, inject, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import DocumentToolbar from './DocumentToolbar.vue'
import DocumentStructure from './DocumentStructure.vue'
import { nodeAt, outline, type StructureNode } from './analysis/layout'
import { readAnalysis } from './analysis/readAnalysis'
import { DocumentConflict, editable, isBinaryContent, readDocument, saveDocument, type EditableContent } from './documentsApi'
import type { LayoutEdit, Span } from './analysis/types'
import type { Indentation } from './editorIndentation'
import { saveAsKey, type DocumentEdit, type DocumentId, type OpenDocument } from './useDocumentWindows'

const SourceEditor = defineAsyncComponent(() => import('./SourceEditor.vue'))
const EditorReview = defineAsyncComponent(() => import('./EditorReview.vue'))
const props = defineProps<{
  tabId: DocumentId; document: OpenDocument; initial: EditableContent; active: boolean; offset: number; savingAll: boolean
}>()
const emit = defineEmits<{
  ready: [edit: DocumentEdit]; finish: [content: EditableContent, offset: number]; cancel: []
}>()
const wrap = defineModel<boolean>('wrap', { required: true })
const marks = defineModel<boolean>('marks', { required: true })
const numbers = defineModel<boolean>('numbers', { required: true })
const showTree = defineModel<boolean>('expanded', { required: true })
const indent = defineModel<Indentation>('indent', { required: true })
const saveAs = inject(saveAsKey)!
const editor = ref<InstanceType<typeof SourceEditor>>()
const position = computed(() => editor.value?.position)
const indentation = computed(() => editor.value?.indentation)
const body = ref<HTMLElement>()
const saved = shallowRef(props.initial)
// A marca de ordem de bytes pertence à codificação e fica fora da área editável.
const bom = computed(() => saved.value.text.startsWith('\uFEFF') ? 1 : 0)
const initialText = props.initial.text.slice(bom.value)
const draft = ref(initialText)
const cursor = ref(Math.max(0, props.offset - bom.value))
const baseline = computed(() => saved.value.text.slice(bom.value))
const dirty = computed(() => draft.value !== baseline.value)
const saving = ref(false)
const choosing = ref(false)
const message = ref('')
const failure = ref('')
const reviewing = ref(false)
const conflict = ref(false)
const checking = ref(false)
const notice = ref('')
const disk = shallowRef<EditableContent>()
const proposal = shallowRef<{ changes: LayoutEdit[]; text: string }>()
const reviewSource = computed(() => ({
  original: baseline.value, draft: draft.value, disk: disk.value?.text.replace(/^\uFEFF/, ''), formatted: proposal.value?.text,
}))
let pending: AbortController | undefined
const tree = shallowRef<StructureNode[]>([])
const structure = computed(() => !!tree.value.length || !!editor.value?.marked.length)
const selected = computed(() => nodeAt(tree.value, cursor.value)?.id)
const tools = computed(() => ({
  dirty: dirty.value, untitled: !!props.document.untitled, saving: saving.value || props.savingAll,
  canUndo: !!editor.value?.canUndo, canRedo: !!editor.value?.canRedo,
  split: editor.value?.split,
}))

watch(editor, view => {
  if (view && props.offset > bom.value && props.active) view.goToOffset(props.offset - bom.value)
}, { flush: 'post' })

// Analisa somente a versão mais recente após uma pausa na digitação.
watch([draft, () => props.document.name], ([text, name], previous, cleanup) => {
  message.value = ''
  const controller = new AbortController()
  const timer = window.setTimeout(async () => {
    const result = await readAnalysis(name, { kind: 'text', text }, controller.signal)
    if (!controller.signal.aborted) tree.value = outline(result.blocks)
  }, previous === undefined ? 0 : 320)
  cleanup(() => {
    clearTimeout(timer)
    controller.abort()
  })
}, { immediate: true })

function goTo(item: StructureNode | number) {
  if (body.value && body.value.clientWidth <= 680) showTree.value = false
  if (typeof item === 'number') editor.value?.goToLine(item)
  else editor.value?.goToOffset(item.from)
}

function cancelPending() {
  pending?.abort()
  pending = undefined
  checking.value = false
}

function leaveReview() {
  cancelPending()
  reviewing.value = false
  proposal.value = undefined
  notice.value = ''
  void nextTick(() => editor.value?.focus())
}

function resetVersion() {
  cancelPending()
  disk.value = undefined
  conflict.value = false
  notice.value = ''
  if (reviewing.value) leaveReview()
}

watch(() => [props.document.path, props.document.name, props.document.issue], resetVersion)
watch(draft, () => {
  if (proposal.value) leaveReview()
  if (!reviewing.value) {
    cancelPending()
    notice.value = ''
  }
})
onBeforeUnmount(cancelPending)

async function compare() {
  cancelPending()
  reviewing.value = true
  notice.value = ''
  if (!conflict.value || props.document.issue) return
  disk.value = undefined
  checking.value = true
  const { signal } = pending = new AbortController()
  try {
    const content = await readDocument(props.document, signal, {}, true)
    if (signal.aborted) return
    if (isBinaryContent(content) || !editable(content)) throw new Error('A versão do disco não está disponível para edição integral.')
    disk.value = content
  } catch (reason) {
    if (!signal.aborted) notice.value = reason instanceof Error ? reason.message : 'Não foi possível consultar a versão do disco.'
  } finally {
    if (!signal.aborted) checking.value = false
  }
}

// O token da versão nova só substitui o anterior por decisão explícita. A próxima gravação
// ainda verifica esse token, inclusive se o arquivo tiver mudado durante a comparação.
function adoptDisk() {
  if (!disk.value || tools.value.saving || props.document.issue) return
  saved.value = disk.value
  failure.value = ''
  resetVersion()
  message.value = 'Versão do disco adotada como base.'
}

async function format(ranges?: Span[]) {
  cancelPending()
  const name = props.document.name
  if (ranges && !ranges.length) {
    notice.value = 'Selecione o trecho a formatar.'
    return
  }
  const { signal } = pending = new AbortController()
  const { canFormat, formatPreview } = await import('./editorFormatting')
  if (signal.aborted) return
  if (!canFormat(name)) {
    notice.value = 'Este formato não tem um formatador de edição disponível.'
    return
  }
  const source = draft.value
  notice.value = 'Preparando prévia…'
  const result = await readAnalysis(name, { kind: 'text', text: source }, signal)
  if (signal.aborted) return
  if (!result.formatted) {
    notice.value = source ? 'Não foi possível formatar. Confira a sintaxe e o limite de 524.288 caracteres.' : 'O arquivo está vazio.'
    return
  }
  try {
    const preview = formatPreview(source, result.edits, ranges)
    if (!preview.changes.length) {
      notice.value = 'A formatação já está atualizada.'
      return
    }
    notice.value = ''
    proposal.value = preview
    reviewing.value = true
  } catch {
    notice.value = 'Não foi possível gerar uma prévia segura.'
  }
}

function applyFormat() {
  if (proposal.value && editor.value?.apply(proposal.value.changes)) leaveReview()
}

function restore(from: number, to: number, insert: string) {
  if (!tools.value.saving && !proposal.value) editor.value?.apply([{ from, to, insert }])
}

async function save(copy = false) {
  if (saving.value || choosing.value) return false
  const choose = copy || !!props.document.untitled
  if (!dirty.value && !choose) return true
  if (props.document.issue && !choose) {
    failure.value = 'Confira o caminho do arquivo.'
    return false
  }
  message.value = failure.value = ''
  choosing.value = choose
  saving.value = !choose
  try {
    const result = choose ? await saveAs(props.tabId, draft.value, !!bom.value)
      : await saveDocument(props.document, { version: saved.value.editVersion, bom: !!bom.value }, draft.value)
    if (!result) return false
    saved.value = result
    resetVersion()
    if (dirty.value) {
      failure.value = 'Há novas alterações após a gravação. Salve novamente.'
      return false
    }
    message.value = 'Alterações salvas.'
    return true
  } catch (reason) {
    if (reason instanceof DocumentConflict && !choose) {
      conflict.value = true
      disk.value = undefined
    }
    failure.value = reason instanceof Error && !(reason instanceof SyntaxError || reason instanceof TypeError)
      ? reason.message : 'Não foi possível confirmar a gravação. Confira a conexão e a versão do arquivo.'
    return false
  } finally {
    choosing.value = false
    saving.value = false
  }
}

function saveCopy() {
  return save(true)
}
defineExpose({ saveCopy })

function finish() {
  emit('finish', saved.value, cursor.value + bom.value)
}
async function saveClose() {
  if (await save()) finish()
}
onMounted(() => emit('ready', {
  get dirty() { return dirty.value },
  get saving() { return saving.value || choosing.value },
  get error() { return failure.value },
  readDraft: () => saved.value.text.slice(0, bom.value) + draft.value,
  save, finish,
}))
</script>

<template>
  <DocumentToolbar v-if="!reviewing" :format="saved.kind" :pending="false" :unavailable="!!document.issue" mode="raw"
    :formatted="false" :structure="structure" :editing="tools" v-model:expanded="showTree"
    v-model:wrap="wrap" v-model:marks="marks" v-model:numbers="numbers" :navigation="null"
    @save="save()" @save-as="saveCopy" @save-close="saveClose" @cancel-edit="emit('cancel')"
    @split="editor?.divide($event)" @compare="compare" @writing="editor?.writingSettings()"
    @undo="editor?.undo()" @redo="editor?.redo()" @find="editor?.find()" @jump="editor?.jump()" @commands="editor?.openCommands()">
    <template #git>
      <GitDocumentHistory v-if="!document.untitled && !document.issue" :document="document" :lines="() => editor?.selectedLines()" />
    </template>
  </DocumentToolbar>
  <div v-if="failure" role="alert" class="save-error">
    {{ failure }} O texto foi mantido no editor.
    <button v-if="conflict && !reviewing" type="button" :disabled="tools.saving || !!document.issue" @click="compare">
      Comparar com disco
    </button>
  </div>
  <div v-if="checking || notice" class="save-error" role="status">
    {{ checking ? 'Consultando a versão do disco…' : notice }}
    <button v-if="!checking" type="button" @click="notice = ''">Dispensar</button>
  </div>
  <div v-if="reviewing && disk && !proposal" class="disk">
    <span>Adotar a versão do disco como base mantém o rascunho. O próximo salvamento substituirá essa versão.
      <strong v-if="!!bom !== disk.text.startsWith('\uFEFF')">{{ disk.text.startsWith('\uFEFF') ? 'O disco usa BOM.' : 'O disco não usa BOM.' }}</strong>
    </span>
    <button type="button" :disabled="tools.saving" @click="adoptDisk">Adotar disco como base</button>
  </div>
  <EditorReview v-if="reviewing" :source="reviewSource" :saving="tools.saving"
    @restore="restore" @close="leaveReview" @apply="applyFormat" />
  <div v-show="!reviewing" ref="body" class="editing-body">
    <button v-if="showTree && structure" class="backdrop" type="button" aria-label="Voltar ao documento"
      @click="showTree = false"></button>
    <DocumentStructure v-if="showTree && structure" :tree="tree" :source="draft" :position="offset => offset"
      :bookmarks="editor?.marked" @jump="goTo"
      :selected="selected" :can-fold="!!editor?.canFold" @close="showTree = false" @select="goTo" @fold-all="editor?.foldAll($event)" />
    <SourceEditor ref="editor" :text="initialText" :name="document.name" :active="active && !reviewing" :wrap="wrap" v-model:indent="indent"
      @compare="compare" @format="format"
      :numbers="numbers" :marks="marks" :saving="tools.saving" @change="draft = $event" @save="save()" @locate="cursor = $event" />
  </div>
  <footer>
    <span role="status">{{ saving ? 'Salvando…' : dirty ? 'Alterações não salvas' : document.untitled ? 'Rascunho local' : message || 'Edição' }}</span>
    <span v-if="position && !reviewing">Ln {{ position.line }}, Col {{ position.column }}<template v-if="position.size"> · Sel {{ position.size }}</template><template v-if="position.cursors > 1"> · {{ position.cursors }} cursores</template></span>
    <div class="format">
      <button v-if="indentation && !reviewing" type="button" aria-haspopup="dialog" title="Configurar recuo e atalhos" :disabled="tools.saving"
        @click="editor?.openCommands(true)">
        {{ indentation.unit === '\t' ? 'Tab' : 'Espaços' }} {{ indentation.width }}
      </button>
      <span>{{ position?.ending }}</span>
      <span>UTF-8{{ bom ? ' com BOM' : '' }}</span>
    </div>
  </footer>
</template>

<style scoped>
.editing-body { position: relative; display: flex; flex: 1; min-height: 0; min-width: 0 }
.backdrop { display: none }
@container (max-width: 680px) {
  .outline { position: absolute; inset: 0 auto 0 0; z-index: 3; width: min(90%, 21rem); box-shadow: var(--shadow) }
  .backdrop { display: block; position: absolute; inset: 0; z-index: 2; background: #0004; border-radius: 0 }
}
.save-error, .disk { padding: var(--space-2) var(--space-3); background: var(--wash); overflow-wrap: anywhere; font-size: var(--font-size-sm) }
.save-error button, .disk button { color: var(--accent); font-weight: 600; padding-inline: var(--space-2); min-height: var(--control-md) }
.save-error button:hover, .disk button:hover { background: var(--hover) }
.disk { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1); background: var(--surface) }
.disk span { flex: 1 1 18rem; color: var(--sub) }
footer {
  display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); color: var(--muted);
  font-size: var(--font-size-sm); font-variant-numeric: tabular-nums; background: var(--surface);
  border-top: 1px solid var(--line); padding: var(--space-1) var(--space-3);
}
footer [role="status"] { margin-right: auto }
.format { display: flex; gap: inherit; align-items: center }
footer button { padding-inline: var(--space-1); min-height: var(--control-sm) }
footer button:enabled:hover { color: var(--accent); background: var(--wash) }
@container (max-width: 39rem) {
  footer { font-size: var(--font-size-xs); gap: 0 var(--space-2); padding-inline: var(--space-2) }
  .format { margin-left: auto }
}
@container (max-width: 27rem) {
  .format { flex-basis: 100%; justify-content: flex-end }
  .format button { margin-right: auto; padding-inline: 0; color: var(--accent) }
}
</style>
