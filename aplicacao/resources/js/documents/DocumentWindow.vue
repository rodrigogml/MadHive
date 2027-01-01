<script setup lang="ts">
import GitDocumentHistory from '../git/GitDocumentHistory.vue'
import { computed, inject, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import ContentLoading from '../workspace/ContentLoading.vue'
import ProjectFileManager from '../workspace/ProjectFileManager.vue'
import type { DocumentFormat, DocumentTarget } from './documentFormats'
import { saveAsKey, type DocumentEdit, type DocumentId, type OpenDocument } from './useDocumentWindows'
import {
  canSaveAs, editable, EncodingError, isBinaryContent, readDocument,
  type BinaryContent, type BinaryPage, type DocumentContent, type EditableContent,
} from './documentsApi'
import TextEditing from './TextEditing.vue'
import type { Indentation } from './editorIndentation'
import DocumentToolbar from './DocumentToolbar.vue'
import TextReader from './TextReader.vue'
import TextEncoding from './TextEncoding.vue'
import { readAnalysis, type Reading } from './analysis/readAnalysis'
import { nodeAt, outline, sourceView, type StructureNode } from './analysis/layout'
import { markdownSections, type Heading } from './analysis/markdownStructure'
import type { DocumentMode, OutlineItem } from './analysis/types'
import DocumentStructure from './DocumentStructure.vue'
import HtmlPreview from './HtmlPreview.vue'
import TablePreview from './TablePreview.vue'
import MarkdownViewer from './MarkdownViewer.vue'
import BinaryReader from './BinaryReader.vue'
import SvgPreview from './SvgPreview.vue'
import PdfViewer from './PdfViewer.vue'

const props = defineProps<{
  tabId: DocumentId; document: OpenDocument; active: boolean; initial?: EditableContent; savingAll: boolean
}>()
const emit = defineEmits<{ openDocument: [target: DocumentTarget]; editing: [edit?: DocumentEdit]; cancelEdit: []; discardDraft: [] }>()
const saveAs = inject(saveAsKey)!
const writer = ref<InstanceType<typeof TextEditing>>()
const editing = shallowRef<EditableContent | undefined>(props.document.untitled
  ? { kind: 'text', editVersion: '', text: '' } : props.initial)
const editOffset = ref(0)
const indent = ref<Indentation>({ mode: 'auto', width: 4 })
const manager = ref<InstanceType<typeof ProjectFileManager>>()
const markdown = ref<InstanceType<typeof MarkdownViewer>>()
const content = shallowRef<DocumentContent>()
const source = ref<InstanceType<typeof TextReader>>()
const html = ref<InstanceType<typeof HtmlPreview>>()
const table = ref<InstanceType<typeof TablePreview>>()
const body = ref<HTMLElement>()
const reading = shallowRef<Reading>()
const mode = ref<DocumentMode>('raw')
const showTree = ref(false)
const collapsed = shallowRef(new Set<number>())
const selected = ref<number>()
const target = ref<number>()
const sections = shallowRef<OutlineItem[]>([])
const warning = ref('')
const binary = shallowRef<BinaryContent>()
const detected = ref<DocumentFormat>()
const reader = computed(() => detected.value ?? props.document.format)
const binaryReader = computed(() => !['auto', 'markdown', 'text', 'pdf'].includes(reader.value))
const hex = ref(false)
const canSvg = computed(() => content.value?.kind === 'text' && !!reading.value?.formatted && /\.svg$/i.test(props.document.name))
const canPreview = computed(() => canSvg.value || content.value?.kind === 'markdown' || !!reading.value?.table || !!reading.value?.preview)
const formatted = computed(() => mode.value === 'formatted')
const layout = computed(() => formatted.value ? reading.value?.layout : undefined)
const tree = computed(() => outline(content.value?.kind === 'markdown' ? sections.value : reading.value?.blocks ?? []))
const view = computed(() => sourceView(content.value && content.value.kind !== 'pdf' ? content.value.text : '',
  tree.value, reading.value?.highlights ?? [], layout.value))
const display = (offset: number) => layout.value?.display(offset) ?? offset
const original = (offset: number) => layout.value?.original(offset) ?? offset
const wrap = ref(true)
const numbers = ref(false)
const marks = ref(false)
const navigation = ref<'find' | 'line' | null>(null)
const encoding = ref('')
const chooseEncoding = ref(false)
const pending = ref(false)
const failure = ref('')
const missingHeading = ref(false)
const revision = ref(0)
let request: AbortController | undefined
let loadedPath: string | undefined

async function refresh(choice = encoding.value, saved?: EditableContent, page?: BinaryPage) {
  if (editing.value || (props.document.issue && !saved) || pending.value) return
  const controller = new AbortController()
  request = controller
  pending.value = true
  failure.value = ''
  chooseEncoding.value = false
  missingHeading.value = false
  try {
    const path = props.document.path + '/' + props.document.name
    const current = binary.value
    const result = saved ?? await readDocument(props.document, controller.signal, {
      encoding: choice || undefined,
      asHex: hex.value || (page && current?.kind === 'binary') || undefined,
      version: page && current && 'version' in current ? current.version : undefined,
      ...page,
    })
    if (controller.signal.aborted) return
    if (page && result.kind !== current?.kind) throw new Error('O arquivo mudou. Atualize para retomar a leitura.')
    if (isBinaryContent(result)) {
      // A página conserva seu leitor. Uma atualização automática pode identificar outro formato.
      if (props.document.format === 'auto' && !hex.value) detected.value = result.kind
      if (page && result.kind === 'binary' && current?.kind === 'binary') result.limited = current.limited
      binary.value = result
      content.value = reading.value = undefined
      encoding.value = warning.value = ''
      return
    }
    const analysis = await readAnalysis(props.document.name, result, controller.signal)
    if (controller.signal.aborted) return
    binary.value = detected.value = undefined
    const previous = loadedPath === path && content.value && mode.value
    reading.value = analysis
    warning.value = analysis.error ?? ''
    collapsed.value = new Set()
    target.value = selected.value = undefined
    sections.value = []
    encoding.value = result.kind !== 'pdf' && result.encoding && result.encoding !== choice ? '' : choice
    navigation.value = null
    content.value = result
    loadedPath = path
    const tabular = analysis.table?.some(row => row.length > 1)
    mode.value = previous === 'raw' || (previous === 'preview' && canPreview.value) ? previous
      : analysis.formatted ? 'formatted' : result.kind === 'markdown' || tabular ? 'preview' : 'raw'
    if (!analysis.blocks.length && result.kind !== 'markdown') showTree.value = false
    revision.value++
  } catch (reason) {
    if (controller.signal.aborted) return
    chooseEncoding.value = reason instanceof EncodingError
    failure.value = reason instanceof Error && !(reason instanceof TypeError || reason instanceof SyntaxError)
      ? reason.message : 'Não foi possível ler o arquivo. Verifique a conexão e tente novamente.'
  } finally {
    pending.value = false
  }
}

function switchBinaryMode(value: boolean) {
  if (props.document.issue || pending.value || hex.value === value) return
  hex.value = value
  binary.value = undefined
  void refresh()
}

async function startEdit() {
  if (!editable(content.value) || pending.value || props.document.issue) return
  // A versão de escrita inclui o caminho. Um movimento confirmado invalida a chave anterior.
  if (loadedPath !== props.document.path + '/' + props.document.name) {
    await refresh()
    await nextTick()
    if (failure.value || !editable(content.value) || props.document.issue || !props.active) return
  }
  editOffset.value = visible() ?? 0
  navigation.value = null
  editing.value = content.value
}

async function finishEdit(saved: EditableContent, offset: number) {
  editing.value = undefined
  emit('editing')
  if (!saved.editVersion) {
    emit('discardDraft')
    return
  }
  if (saved !== content.value) await refresh('', saved)
  await nextTick()
  if (props.active && offset && saved.text) reveal(Math.min(offset, saved.text.length - 1))
}

async function saveCopy() {
  if (pending.value || props.savingAll) return
  if (editing.value) return writer.value?.saveCopy()
  if (!canSaveAs(content.value)) return
  const text = content.value.text
  const bom = text.startsWith('\uFEFF')
  const saved = await saveAs(props.tabId, bom ? text.slice(1) : text, bom)
  if (saved) await refresh('', saved)
}

watch(() => props.active && (!!editing.value || canSaveAs(content.value)), (active, _, cleanup) => {
  if (!active) return
  const shortcut = (event: KeyboardEvent) => {
    if (event.defaultPrevented || event.isComposing || event.altKey || !event.shiftKey || !(event.ctrlKey || event.metaKey)
      || event.key.toLowerCase() !== 's' || document.querySelector('dialog[open]')) return
    if (event.target instanceof Element && event.target.closest('.workspace-tools, [popover]')) return
    event.preventDefault()
    if (!event.repeat) void saveCopy()
  }
  window.addEventListener('keydown', shortcut)
  cleanup(() => window.removeEventListener('keydown', shortcut))
}, { immediate: true })

function download() {
  if (props.document.issue) return
  const { path, name } = props.document
  void manager.value?.open('download', path, [{ path, name, type: 'file', size: null, modifiedAt: null }])
}

function headings(items: Heading[]) {
  if (content.value?.kind !== 'markdown') return
  if (items.length > 4000) {
    warning.value = 'O documento tem títulos demais para exibir a estrutura.'
    return
  }
  sections.value = markdownSections(content.value.text, items)
}

function locate(offset: number) {
  target.value = original(offset)
  selected.value = nodeAt(tree.value, target.value)?.id
}

function visibleLine() {
  const text = content.value
  if (!text || text.kind === 'pdf') return
  const offset = visible() ?? 0
  const line = 1 + (text.text.slice(0, offset).match(/\r\n?|\n/g)?.length ?? 0)
  return { line, endLine: line }
}

function visible() {
  if (mode.value !== 'preview') {
    if (target.value !== undefined && source.value?.isOffsetVisible(display(target.value))) return target.value
    return original(source.value?.visibleOffset() ?? 0)
  }
  if (canSvg.value) return target.value
  if (html.value) return html.value.visibleOffset()
  if (table.value) return tree.value[table.value.visibleRow()]?.from
  const anchor = markdown.value?.visibleHeading()
  return tree.value.find(node => node.anchor === anchor)?.from
}

function reveal(offset: number) {
  const item = nodeAt(tree.value, offset)
  selected.value = item?.id
  target.value = offset
  if (mode.value !== 'preview') {
    void source.value?.goToOffset(Math.min(display(offset), view.value.text.length - 1))
  } else if (html.value) html.value.goTo(item?.from ?? offset)
  else if (item?.anchor !== undefined) markdown.value?.goToHeading(item.anchor)
  else if (item) table.value?.goTo(item.id)
}

async function changeMode(next: DocumentMode) {
  if (next === mode.value) return
  const offset = visible()
  navigation.value = null
  mode.value = next
  await nextTick()
  if (offset !== undefined && (offset > 0 || target.value !== undefined)) reveal(offset)
  else if (next !== 'preview') source.value?.goToOffset(0)
}

function dismissOverlay() {
  if (body.value && body.value.clientWidth <= 680) showTree.value = false
}

async function selectItem(item: StructureNode) {
  navigation.value = null
  if (canSvg.value && mode.value === 'preview') mode.value = 'formatted'
  dismissOverlay()
  await nextTick()
  reveal(item.from)
}

function foldAll(close: boolean) {
  collapsed.value = new Set(close ? view.value.folds.map(fold => fold.id) : [])
  dismissOverlay()
}

let visited: OpenDocument['heading']
watch([() => props.document.heading, markdown, () => props.active], async ([heading, viewer, active]) => {
  if (!active || !viewer || !heading || visited === heading) return
  visited = heading
  mode.value = 'preview'
  await nextTick()
  if (props.active && visited === heading) {
    missingHeading.value = !viewer.goToHeading(heading.fragment)
    const item = tree.value.find(node => node.anchor === heading.fragment)
    selected.value = item?.id
    target.value = item?.from
  }
}, { flush: 'post' })

watch(() => props.document.issue, issue => { if (issue) request?.abort() })
if (!editing.value) void refresh()
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <div class="document-window">
    <BinaryReader v-if="binaryReader" :name="document.name" :format="reader" :active="active" :unavailable="!!document.issue"
      :content="binary" :hex="hex" :pending="pending" :failure="failure" @download="download"
      @request="refresh('', undefined, $event)" @mode="switchBinaryMode" />
    <TextEditing v-else-if="editing" ref="writer" :initial="editing" :tab-id="tabId" :document="document"
      :active="active" :offset="editOffset" :saving-all="savingAll" v-model:indent="indent"
      v-model:expanded="showTree" v-model:wrap="wrap" v-model:numbers="numbers" v-model:marks="marks"
      @ready="emit('editing', $event)" @finish="finishEdit" @cancel="emit('cancelEdit')" />
    <template v-else>
      <DocumentToolbar :can-copy="canSaveAs(content)" @save-as="saveCopy" :editable="editable(content)" @edit="startEdit" :format="content?.kind ?? document.format" :pending="pending || savingAll" :unavailable="!!document.issue" v-model:wrap="wrap"
        :mode="mode" :formatted="!!reading?.formatted" :preview="canPreview" :analyzed="!!reading?.error || !!reading?.highlights.length"
        :structure="!!tree.length" v-model:expanded="showTree" @mode="changeMode"
        v-model:numbers="numbers" v-model:marks="marks" v-model:navigation="navigation" @refresh="refresh()" @download="download">
        <template #git>
          <GitDocumentHistory v-if="!document.issue && content && content.kind !== 'pdf'" :document="document" :lines="visibleLine" />
        </template>
      </DocumentToolbar>
      <ContentLoading v-if="pending" :overlay="!!content" :label="content ? 'Atualizando documento…' : 'Abrindo documento…'" />
      <div v-if="failure && !document.issue" :class="content ? 'warning' : 'loading'" role="alert">
        <p>{{ failure }} {{ content ? 'A versão anterior permanece aberta.' : '' }}</p>
        <TextEncoding v-if="chooseEncoding && (!content || (mode === 'preview'))"
          :encoding="encoding" :pending="pending" @select="refresh" />
        <button type="button" class="suggest" @click="refresh()">Tentar novamente</button>
        <button type="button" class="suggest"
          @click="$emit('openDocument', { path: document.path, name: document.name, asHex: true })">Hexadecimal</button>
      </div>
      <div v-if="missingHeading" class="warning" role="status">
        A seção indicada pelo vínculo não foi encontrada.
        <button type="button" class="suggest" @click="missingHeading = false">Fechar aviso</button>
      </div>
      <div v-if="warning" class="warning analysis-warning" role="status">
        <span>{{ warning }}</span>
        <button type="button" class="suggest" @click="warning = ''">Fechar aviso</button>
      </div>
      <PdfViewer v-if="content?.kind === 'pdf'" :data="content.data" :active="active" />
      <template v-else-if="content">
        <p v-if="!content.text" class="loading muted" role="status">Este arquivo está vazio.</p>
        <div v-else ref="body" class="reading-body">
          <button v-if="showTree && tree.length" class="backdrop" type="button" aria-label="Voltar ao documento"
            @click="showTree = false"></button>
          <DocumentStructure v-if="tree.length && showTree" :key="revision" :tree="tree" :source="view.text"
            :selected="selected" :position="display" :can-fold="mode !== 'preview' && !!view.folds.length"
            @close="showTree = false" @select="selectItem" @fold-all="foldAll" />
          <MarkdownViewer v-if="content.kind === 'markdown'" v-show="mode === 'preview'" ref="markdown" :html="content.html"
            :active="active && !document.issue && mode === 'preview'" :project-id="document.projectId" :path="document.path" :name="document.name"
            :revision="revision" @headings="headings" @open-document="$emit('openDocument', $event)" />
          <SvgPreview v-else-if="canSvg" v-show="mode === 'preview'" :key="'svg-' + revision"
            :text="content.text" :name="document.name" :active="active && mode === 'preview'" />
          <HtmlPreview v-else-if="reading?.preview" v-show="mode === 'preview'" ref="html" :key="'html-' + revision"
            :html="reading.preview" :active="active && mode === 'preview'" />
          <TablePreview v-else-if="reading?.table" v-show="mode === 'preview'" ref="table" :key="'table-' + revision"
            :rows="reading.table" :name="document.name" />
          <TextReader v-show="mode !== 'preview'" ref="source" :key="revision" :content="content" :document="document"
            :active="active && mode !== 'preview'" :wrap="wrap" :marks="marks" v-model:numbers="numbers" :view="view"
            v-model:collapsed="collapsed" :formatted="formatted" @location="locate"
            v-model:navigation="navigation" :encoding="encoding" :pending="pending" @encoding="refresh" />
        </div>
      </template>
    </template>
    <ProjectFileManager ref="manager" :project-id="document.projectId" />
  </div>
</template>

<style scoped>
.document-window { position: relative; display: flex; flex-direction: column; flex: 1; min-height: 0; container-type: inline-size }
.loading { padding: var(--space-4); overflow-wrap: anywhere }
.warning {
  display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-2); justify-content: space-between;
  background: var(--wash); padding: var(--space-2) var(--space-4); color: var(--text);
}
.warning .suggest { margin: 0 }
.analysis-warning { font-size: var(--font-size-sm); padding-block: var(--space-1) }
.reading-body { position: relative; display: flex; flex: 1; min-height: 0; min-width: 0 }
.backdrop { display: none }
@container (max-width: 680px) {
  .outline { position: absolute; inset: 0 auto 0 0; z-index: 3; width: min(90%, 21rem); box-shadow: var(--shadow) }
  .backdrop { display: block; position: absolute; inset: 0; z-index: 2; background: #0004; border-radius: 0 }
}
</style>
