<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { X } from '@lucide/vue'
import { Compartment, EditorState, Prec, type Extension } from '@codemirror/state'
import { drawSelection, EditorView, highlightActiveLine, keymap, lineNumbers, rectangularSelection } from '@codemirror/view'
import { defaultKeymap, history, historyKeymap, redo, redoDepth, undo, undoDepth } from '@codemirror/commands'
import {
  bracketMatching, foldAll, foldGutter, foldKeymap, indentOnInput, indentUnit, syntaxHighlighting, unfoldAll,
} from '@codemirror/language'
import { highlightSelectionMatches } from '@codemirror/search'
import { classHighlighter } from '@lezer/highlight'
import { editorLineEndings, editorOffset, editorText, originalOffset, pastedText } from './editorLineEndings.ts'
import { editorIndent, editorLanguage } from './editorLanguage.ts'
import EditorCommands from './EditorCommands.vue'
import { commandBindings, editorCommands, editorPosition, type EditorCommand } from './editorCommands'
import { resolvedIndent, type Indentation } from './editorIndentation'
import { keyProfile, palette } from './editorPreferences'
import { editorScopes } from './editorScopes'
import { editorMarks } from './editorMarks.ts'
import { documentFormat } from './documentFormats'
import EditorFind from './EditorFind.vue'
import { clipboardText, cursorLimit, maxCursors } from './editorSelections'
import { markResults, searchHighlights } from './editorReplacements'

const props = defineProps<{
  text: string; name: string; active: boolean; wrap: boolean; numbers: boolean; marks: boolean; saving: boolean
}>()
const emit = defineEmits<{ change: [text: string]; save: []; locate: [offset: number] }>()
const indent = defineModel<Indentation>('indent', { required: true })
const detected = computed(() => editorIndent(props.name, props.text))
const indentation = computed(() => resolvedIndent(indent.value, detected.value))
const position = ref<ReturnType<typeof editorPosition>>()
const menuState = shallowRef<EditorState>()
const showSettings = ref(false)
const mac = /Mac|iPhone|iPad/.test(navigator.platform)
const commands = computed<EditorCommand[]>(() => [
  ...editorCommands(keyProfile.value, mac, documentFormat(props.name) === 'markdown'),
  { label: 'Buscar no texto', key: mac ? 'Meta-f' : 'Ctrl-f', run: () => { void navigate('find'); return true } },
  { label: 'Buscar e substituir', key: mac ? 'Meta-Alt-f' : 'Ctrl-h', run: () => { void navigate('replace'); return true } },
])
const host = ref<HTMLElement>()
const input = ref<HTMLInputElement>()
const canUndo = ref(false)
const canRedo = ref(false)
const canFold = ref(false)
const navigation = ref<'find' | 'line' | null>(null)
const search = ref<InstanceType<typeof EditorFind>>()
const replacing = ref(false)
const term = ref('')
const line = ref('')
const notice = ref('')
const limit = ref('')
const source = ref(props.text)
const settings = new Compartment()
const grammar = new Compartment()
let language: Extension = []
let view: EditorView | undefined
let returnFocus = false

function options() {
  const { width, unit } = indentation.value
  return [
    EditorState.readOnly.of(props.saving), EditorView.editable.of(!props.saving),
    EditorState.tabSize.of(width), indentUnit.of(unit),
    keymap.of([
      { key: palette.key, run: () => openCommands() },
      ...commandBindings(commands.value), ...historyKeymap, ...foldKeymap, ...defaultKeymap,
    ]),
    props.numbers ? lineNumbers() : [], props.wrap ? EditorView.lineWrapping : [], props.marks ? editorMarks : [],
  ]
}

function stateFor(text: string) {
  return EditorState.create({
    doc: text,
    extensions: [
      editorLineEndings(text), editorScopes, searchHighlights, history(), settings.of(options()), grammar.of(language),
      EditorState.allowMultipleSelections.of(true),
      EditorView.clickAddsSelectionRange.of(event => event.altKey && !event.shiftKey),
      rectangularSelection({ eventFilter: event => event.button === 0 && event.altKey && event.shiftKey }),
      EditorView.contentAttributes.of({
        'aria-label': 'Editar texto', 'aria-multiline': 'true', spellcheck: 'false', autocapitalize: 'off', autocorrect: 'off',
      }),
      EditorState.phrases.of({
        'Fold line': 'Recolher linha', 'Unfold line': 'Expandir linha', 'folded code': 'Código recolhido',
        'unfold': 'Expandir', 'Folded lines': 'Linhas recolhidas', 'Unfolded lines': 'Linhas expandidas', 'to': 'a',
      }),
      indentOnInput(),
      drawSelection(), highlightActiveLine(), highlightSelectionMatches(), bracketMatching(),
      syntaxHighlighting(classHighlighter),
      EditorView.clipboardOutputFilter.of(clipboardText),
      Prec.high(EditorView.domEventHandlers({
        keydown(event, editor) {
          // Alguns teclados enviam "z" minúsculo com Shift, que o mapa padrão entende como desfazer.
          if (!(event.ctrlKey || event.metaKey) || !event.shiftKey || event.altKey || event.key.toLowerCase() !== 'z') return false
          if (!editor.state.readOnly) redo(editor)
          return true
        },
        paste(event, editor) {
          const raw = event.clipboardData?.getData('text/plain')
          if (editor.state.readOnly || !raw) return false
          const cursors = editor.state.selection.ranges.length
          const multiline = /[\r\n]/.test(raw)
          // Uma linha por cursor é distribuída pelo CodeMirror. Um bloco comum preserva seus terminadores.
          if (multiline && editor.state.toText(raw).lines === cursors) return false
          if (cursors > 1 && new TextEncoder().encode(raw).length * cursors > 4 * 1024 * 1024) {
            limit.value = 'Colagem acima de 4 MiB. Reduza o texto ou a quantidade de cursores.'
            return true
          }
          if (!multiline) return false
          editor.dispatch({
            ...editor.state.replaceSelection(raw), annotations: pastedText.of(raw),
            userEvent: 'input.paste', scrollIntoView: true,
          })
          return true
        },
      })),
      EditorView.updateListener.of(update => {
        if (menuState.value) menuState.value = update.state
        if (update.transactions.some(tr => tr.effects.some(effect => effect.is(cursorLimit)))) {
          limit.value = 'Limite de ' + maxCursors + ' cursores. Refine a seleção ou use Substituir tudo.'
        }
        if (update.docChanged || update.selectionSet) search.value?.update(update)
        if (update.docChanged || update.selectionSet || update.state.tabSize !== update.startState.tabSize) {
          position.value = editorPosition(update.state)
        }
        if (!update.docChanged && !update.selectionSet) return
        limit.value = ''
        const { state } = update
        if (update.docChanged) {
          source.value = editorText(state)
          emit('change', source.value)
          canUndo.value = undoDepth(state) > 0
          canRedo.value = redoDepth(state) > 0
        }
        emit('locate', originalOffset(state, state.selection.main.from))
      }),
    ],
  })
}

async function loadLanguage(name: string) {
  canFold.value = false
  const support = await editorLanguage(name).catch(() => undefined)
  if (!view || name !== props.name) return
  canFold.value = !!support
  language = support ? [support, foldGutter()] : []
  view.dispatch({ effects: grammar.reconfigure(language) })
}

function focus() {
  if (props.active && !props.saving && !document.querySelector('dialog[open]')) view?.focus()
}

function openCommands(settings = false) {
  if (!view || !props.active || props.saving || document.querySelector('dialog[open]')) return false
  showSettings.value = settings
  menuState.value = view.state
  return true
}

function contextMenu(event: MouseEvent) {
  // Shift e o toque longo mantêm o menu nativo para copiar e colar.
  if (event.shiftKey || (event instanceof PointerEvent && event.pointerType === 'touch')) return
  if (openCommands()) event.preventDefault()
}

function closeCommands(command?: EditorCommand) {
  menuState.value = undefined
  if (command && view && props.active && !props.saving) command.run(view)
  focus()
}

function select(from: number, to = from) {
  view?.dispatch({ selection: { anchor: from, head: to }, effects: EditorView.scrollIntoView(from, { y: 'center' }) })
}

function goToOffset(offset: number) {
  if (!view) return
  navigation.value = null
  select(editorOffset(view.state, offset))
  focus()
}

async function navigate(mode: 'find' | 'replace' | 'line') {
  replacing.value = mode === 'replace'
  const alreadyOpen = navigation.value === 'find'
  navigation.value = mode === 'line' ? 'line' : 'find'
  notice.value = ''
  await nextTick()
  if (mode !== 'line') {
    if (alreadyOpen) search.value?.open(replacing.value)
    return
  }
  input.value?.focus()
  input.value?.select()
}

function dismiss() {
  navigation.value = null
  focus()
}

function jump() {
  const number = Number(line.value)
  if (!view || !Number.isSafeInteger(number) || number < 1 || number > view.state.doc.lines) {
    notice.value = 'Linha não encontrada.'
    return
  }
  select(view.state.doc.line(number).from)
  dismiss()
}

function shortcut(event: KeyboardEvent) {
  if (!props.active || event.defaultPrevented || event.isComposing || document.querySelector('dialog[open]')) return
  if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return
  const key = event.key.toLowerCase()
  if (!['f', 'g', 's', 'h'].includes(key)) return
  const target = event.target
  if (target instanceof Element && !host.value?.parentElement?.contains(target)
    && target.closest('.workspace-tools, [popover], input, [contenteditable], textarea')) return
  event.preventDefault()
  if (key !== 's') void navigate(key === 'f' ? 'find' : key === 'h' ? 'replace' : 'line')
  else if (!props.saving && !event.repeat) emit('save')
}

function changeHistory(command: typeof undo) {
  if (!view || props.saving) return false
  const changed = command(view)
  focus()
  return changed
}

defineExpose({
  openCommands, position, indentation,
  goToOffset, focus, find: () => navigate('find'), jump: () => navigate('line'),
  foldAll: (close: boolean) => view && (close ? foldAll(view) : unfoldAll(view)),
  undo: () => changeHistory(undo), redo: () => changeHistory(redo), canUndo, canRedo, canFold,
})

watch(navigation, (mode, previous) => {
  if (previous === 'find' && mode !== 'find') view?.dispatch({ effects: markResults.of([]) })
})
watch(() => props.text, value => {
  if (value === source.value) return
  source.value = value
  navigation.value = null
  canUndo.value = canRedo.value = false
  view?.setState(stateFor(value))
  if (view) position.value = editorPosition(view.state)
})
watch(() => props.name, loadLanguage)
watch([() => props.saving, () => props.wrap, () => props.numbers, () => props.marks, indentation, commands], ([saving], [wasSaving]) => {
  if (saving && !wasSaving) returnFocus = !!view?.hasFocus
  if (saving) menuState.value = undefined
  view?.dispatch({ effects: settings.reconfigure(options()) })
  if (!saving && wasSaving && returnFocus && document.activeElement === document.body) focus()
})
watch(() => props.active, active => {
  if (active) view?.requestMeasure()
  else menuState.value = undefined
}, { flush: 'post' })
onMounted(() => {
  view = new EditorView({ state: stateFor(props.text), parent: host.value })
  position.value = editorPosition(view.state)
  window.addEventListener('keydown', shortcut)
  void loadLanguage(props.name)
  focus()
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', shortcut)
  view?.destroy()
  view = undefined
})
</script>

<template>
  <div class="source-editor">
    <EditorFind v-if="navigation === 'find' && view" ref="search" :view="view" :text="source" :active="active"
      :saving="saving" :replace="replacing" v-model:term="term" @close="dismiss" />
    <form v-else-if="navigation === 'line'" class="navigate" aria-label="Navegar no texto" @submit.prevent="jump"
      @keydown.esc.stop.prevent="dismiss">
      <input ref="input" v-model="line" type="number" min="1" step="1" placeholder="Número da linha"
        aria-label="Número da linha" @input="notice = ''" />
      <button class="suggest">Ir</button>
      <button type="button" class="icon" aria-label="Fechar navegação no texto" title="Fechar (Esc)" @click="dismiss">
        <X :size="16" />
      </button>
      <output v-if="notice" aria-live="polite">{{ notice }}</output>
    </form>
    <div v-if="limit" class="navigate" role="status">{{ limit }}</div>
    <div ref="host" class="code" :class="{ marks }" @contextmenu="contextMenu"></div>
    <EditorCommands v-if="menuState" :state="menuState" :commands="commands" :detected="detected"
      :settings="showSettings" v-model:indent="indent" @close="closeCommands()" @execute="closeCommands" />
  </div>
</template>

<style scoped>
.source-editor { display: flex; flex: 1; flex-direction: column; min-height: 0; min-width: 0; background: var(--paper) }
.navigate {
  display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); flex: none; color: var(--sub);
  padding: var(--space-1) var(--space-3); border-bottom: 1px solid var(--line);
}
.navigate input { flex: 1 1 8rem; min-width: 0; max-width: 28rem }
.navigate output { font-size: var(--font-size-xs); padding-inline: var(--space-2); overflow-wrap: anywhere }
.suggest { margin: 0 }
.code { flex: 1; min-height: 0; min-width: 0 }
.code :deep(.cm-editor) { height: 100%; color: var(--text) }
.code :deep(.cm-focused) { outline: none }
.code :deep(.cm-scroller) { overflow: auto; overscroll-behavior: contain; font: var(--font-size-base)/1.65 var(--mono) }
.code :deep(.cm-content) { padding-block: var(--space-3); caret-color: var(--text) }
.code :deep(.cm-line) { padding-inline: var(--space-3) }
.code :deep(.cm-gutters) { background: var(--surface); color: var(--muted); border-color: var(--line) }
.code :deep(.cm-foldGutter .cm-gutterElement) { padding-inline: .5ch; color: var(--sub) }
.code :deep(.cm-foldPlaceholder) { background: var(--wash); color: var(--accent); border-color: var(--line) }
.code :deep(.cm-activeLine) { background: color-mix(in srgb, var(--primary) 7%, transparent) }
.code :deep(.cm-cursor) { border-color: var(--text) }
.code :deep(.cm-editor .cm-selectionBackground),
.code :deep(.cm-editor.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground) {
  background: color-mix(in srgb, var(--primary) 32%, transparent);
}
.code :deep(.cm-selectionMatch), .code :deep(.cm-matchingBracket) { background: var(--hover) }
.find ~ .code :deep(.cm-selectionMatch) { background: transparent }
.code :deep(.cm-search-hit) { background: color-mix(in srgb, var(--primary) 18%, transparent); border-bottom: 1px solid var(--accent) }
.code :deep(:is(.tok-keyword, .tok-typeName, .tok-macroName, .tok-bool, .tok-atom)) { color: var(--purple) }
.code :deep(:is(.tok-className, .tok-propertyName, .tok-heading, .tok-link, .tok-url)) { color: var(--blue) }
.code :deep(:is(.tok-string, .tok-string2, .tok-inserted)) { color: var(--green) }
.code :deep(:is(.tok-number, .tok-definition, .tok-literal)) { color: var(--accent) }
.code :deep(:is(.tok-meta, .tok-comment)) { color: var(--muted) }
.code :deep(:is(.tok-invalid, .tok-deleted)) { color: var(--red) }
.code :deep(:is(.tok-strong, .tok-heading)) { font-weight: 700 }
.code :deep(.tok-emphasis) { font-style: italic }
.marks :deep(.cm-line) { padding-right: 5ch }
.marks :deep([data-mark]) { position: relative }
.marks :deep([data-mark]::before) {
  position: absolute; left: 0; color: var(--muted); pointer-events: none; user-select: none; white-space: nowrap;
}
.marks :deep([data-mark="SPACE"]::before) { content: '·' }
.marks :deep([data-mark="TAB"]::before) { content: '→' }
.marks :deep([data-mark="NBSP"]::before) { content: '°'; color: var(--blue) }
.marks :deep([data-mark="ZWSP"]::before) { content: '┆'; color: var(--blue); left: -.5ch }
.marks :deep(:is([data-mark="CR"], [data-mark$="LF"])::before) { content: '¶' attr(data-mark); font-size: .75em }
@container (max-width: 36rem) {
  .navigate { padding-inline: var(--space-2) }
  .navigate input { flex-basis: 6rem }
  .code :deep(.cm-scroller) { font-size: var(--font-size-sm) }
}
</style>
