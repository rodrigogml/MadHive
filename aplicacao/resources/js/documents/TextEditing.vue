<script setup lang="ts">
import { computed, defineAsyncComponent, inject, onMounted, ref, shallowRef, watch } from 'vue'
import DocumentToolbar from './DocumentToolbar.vue'
import DocumentStructure from './DocumentStructure.vue'
import { nodeAt, outline, type StructureNode } from './analysis/layout'
import { readAnalysis } from './analysis/readAnalysis'
import { saveDocument, type EditableContent } from './documentsApi'
import type { Indentation } from './editorIndentation'
import { saveAsKey, type DocumentEdit, type DocumentId, type OpenDocument } from './useDocumentWindows'

const SourceEditor = defineAsyncComponent(() => import('./SourceEditor.vue'))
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
const tree = shallowRef<StructureNode[]>([])
const selected = computed(() => nodeAt(tree.value, cursor.value)?.id)
const tools = computed(() => ({
  dirty: dirty.value, untitled: !!props.document.untitled, saving: saving.value || props.savingAll,
  canUndo: !!editor.value?.canUndo, canRedo: !!editor.value?.canRedo,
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

function goTo(item: StructureNode) {
  if (body.value && body.value.clientWidth <= 680) showTree.value = false
  editor.value?.goToOffset(item.from)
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
    if (dirty.value) {
      failure.value = 'Há novas alterações após a gravação. Salve novamente.'
      return false
    }
    message.value = 'Alterações salvas.'
    return true
  } catch (reason) {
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
  save, finish,
}))
</script>

<template>
  <DocumentToolbar :format="saved.kind" :pending="false" :unavailable="!!document.issue" mode="raw"
    :formatted="false" :structure="!!tree.length" :editing="tools" v-model:expanded="showTree"
    v-model:wrap="wrap" v-model:marks="marks" v-model:numbers="numbers" :navigation="null"
    @save="save()" @save-as="saveCopy" @save-close="saveClose" @cancel-edit="emit('cancel')"
    @undo="editor?.undo()" @redo="editor?.redo()" @find="editor?.find()" @jump="editor?.jump()" @commands="editor?.openCommands()" />
  <div v-if="failure" role="alert" class="save-error">{{ failure }} O texto foi mantido no editor.</div>
  <div ref="body" class="editing-body">
    <button v-if="showTree && tree.length" class="backdrop" type="button" aria-label="Voltar ao documento"
      @click="showTree = false"></button>
    <DocumentStructure v-if="showTree && tree.length" :tree="tree" :source="draft" :position="offset => offset"
      :selected="selected" :can-fold="!!editor?.canFold" @close="showTree = false" @select="goTo" @fold-all="editor?.foldAll($event)" />
    <SourceEditor ref="editor" :text="initialText" :name="document.name" :active="active" :wrap="wrap" v-model:indent="indent"
      :numbers="numbers" :marks="marks" :saving="tools.saving" @change="draft = $event" @save="save()" @locate="cursor = $event" />
  </div>
  <footer>
    <span role="status">{{ saving ? 'Salvando…' : dirty ? 'Alterações não salvas' : document.untitled ? 'Rascunho local' : message || 'Edição' }}</span>
    <span v-if="position">Ln {{ position.line }}, Col {{ position.column }}<template v-if="position.size"> · Sel {{ position.size }}</template><template v-if="position.cursors > 1"> · {{ position.cursors }} cursores</template></span>
    <div class="format">
      <button v-if="indentation" type="button" aria-haspopup="dialog" title="Configurar recuo e atalhos" :disabled="tools.saving"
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
.save-error { padding: var(--space-2) var(--space-3); background: var(--wash); overflow-wrap: anywhere }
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
