import {
  acceptCompletion, autocompletion, hasNextSnippetField, startCompletion,
  type Completion, type CompletionContext, type CompletionResult,
} from '@codemirror/autocomplete'
import { insertNewlineKeepIndent } from '@codemirror/commands'
import { syntaxTree } from '@codemirror/language'
import { EditorState, Prec, type Extension, type Text } from '@codemirror/state'
import { EditorView, keymap, ViewPlugin } from '@codemirror/view'
import { languageModels, languageWords, markup, writingLanguage } from './editorWritingCatalog.ts'
import { inLiteral, pairSupport, surroundCommands } from './editorWritingPairs.ts'
import { writingPreferences, type WritingPreferences } from './editorWritingPreferences.ts'
import type { EditorCommand } from './editorCommands.ts'

export { writingPreferences }

// Somente vistas montadas nesta página participam. Uma vista destruída libera o rascunho imediatamente.
const openViews = new Set<EditorView>()
export function registerWritingView(view: EditorView) {
  openViews.add(view)
  return { destroy: () => { openViews.delete(view) } }
}
const registerView = ViewPlugin.define(registerWritingView)

// Procura apenas o prefixo solicitado, sem criar um índice com todas as palavras das outras abas.
// O texto de cada folha imutável do CodeMirror permanece reutilizável entre revisões.
const fragments = new WeakMap<Text, string>()
function* words(doc: Text, pattern: RegExp): Generator<string> {
  if (doc.children) {
    for (const child of doc.children) yield* words(child, pattern)
    return
  }
  let content = fragments.get(doc)
  if (content === undefined) {
    content = doc.toString()
    fragments.set(doc, content)
  }
  for (const token of content.matchAll(pattern)) if (token[0].length <= 96) yield token[0]
}

function symbolKind(name: string, parent = '') {
  if (name === 'TagName') return 'class'
  if (name === 'AttributeName') return 'property'
  if (!/^(?:Definition|VariableDefinition|VariableName|PropertyDefinition|Identifier)$/.test(name)) return
  if (/^(?:Function|Method|Constructor)/.test(parent)) return 'function'
  if (/^(?:Class|Struct|Interface)/.test(parent)) return 'class'
  if (/Definition$/.test(name) || /^(?:Assign|Param|Variable|Field)/.test(parent)) return 'variable'
}

function nearbySymbols(state: EditorState, from: number, pos: number) {
  const symbols = new Map<string, string>()
  syntaxTree(state).iterate({
    from: Math.max(0, pos - 16_384), to: Math.min(state.doc.length, pos + 16_384),
    enter(node) {
      if (node.from === from || node.to - node.from > 96) return
      const kind = symbolKind(node.name, node.node.parent?.name)
      if (kind) symbols.set(state.sliceDoc(node.from, node.to), kind)
    },
  })
  return symbols
}

/** Consulta só texto e árvores já disponíveis, sem carregar o projeto nem inferir tipos de outras classes. */
function writingSuggestions(
  context: CompletionContext, language: string, prefs: WritingPreferences, views: Iterable<EditorView> = openViews,
): CompletionResult | null {
  const { state, pos, explicit } = context
  // Alterações refletidas na outra vista carregam o mesmo evento de digitação.
  if (!explicit && context.view && !context.view.hasFocus) return null
  if (state.readOnly || !state.selection.main.empty || hasNextSnippetField(state)) return null
  const token = context.matchBefore(markup.has(language) || language === 'css'
    ? /[\p{L}\p{M}\p{N}_-]+$/u : /[\p{L}\p{M}\p{N}_]+$/u)
  const from = token?.from ?? pos
  const typed = token?.text ?? ''
  if (!explicit && (!prefs.automatic || [...typed].length < prefs.threshold)) return null
  const prefix = typed.toLowerCase()
  const options = new Map<string, Completion>()
  function add(option: Completion) {
    const { label, apply } = option
    if (options.size >= 256 || !label.toLowerCase().startsWith(prefix) || options.has(label) || (!apply && label === typed)) return
    options.set(label, option)
  }

  const before = state.sliceDoc(Math.max(0, from - 200), from)
  if (!inLiteral(state, pos, language) && !/(?:\.|->|::)$/.test(before)) {
    if (prefs.snippets && state.selection.ranges.length === 1 && !/<\/?$/.test(before)) {
      for (const model of languageModels(language)) add(model)
    }
    if (prefs.language) {
      for (const label of languageWords(language, before)) add({ label, type: 'keyword', detail: 'Linguagem' })
    }
  }

  // O prefixo acima contém apenas caracteres de palavra ou hífen, sem operadores de expressão regular.
  const pattern = new RegExp('(?<![\\p{L}\\p{M}\\p{N}_])' + (typed || '[\\p{L}_]') + '[\\p{L}\\p{M}\\p{N}_]*', 'giu')
  if (prefs.words) {
    for (const [label, type] of nearbySymbols(state, from, pos)) add({ label, type, detail: 'Símbolo', boost: 6 })
    const start = state.doc.lineAt(Math.max(0, pos - 1500)).from
    const end = state.doc.lineAt(Math.min(state.doc.length, pos + 1500)).to
    for (const [label] of state.sliceDoc(start, end).matchAll(pattern)) {
      if (label.length <= 96) add({ label, type: 'text', detail: 'Documento', boost: 3 })
      if (options.size >= 256) break
    }
    for (const label of words(state.doc, pattern)) {
      add({ label, type: 'text', detail: 'Documento', boost: 0 })
      if (options.size >= 256) break
    }
  }
  if (prefs.otherTabs) {
    for (const view of views) {
      if (view.state.doc.eq(state.doc)) continue
      for (const label of words(view.state.doc, pattern)) {
        add({ label, type: 'text', detail: 'Outra aba', boost: -5 })
        if (options.size >= 256) break
      }
      if (options.size >= 256) break
    }
  }
  return options.size ? { from, options: [...options.values()] } : null
}

export function writingSource(language: string, prefs: WritingPreferences, views?: Iterable<EditorView>) {
  return (context: CompletionContext) => writingSuggestions(context, language, prefs, views)
}

const theme = EditorView.theme({
  '.cm-tooltip.cm-tooltip-autocomplete': {
    border: '1px solid var(--edge)', borderRadius: 'var(--radius-md)', padding: 'var(--space-1)',
    backgroundColor: 'var(--paper)', color: 'var(--text)', boxShadow: 'var(--shadow-float)',
  },
  '.cm-tooltip.cm-tooltip-autocomplete > ul': {
    font: 'var(--font-size-sm)/1.5 var(--mono)', maxWidth: 'min(32rem, 84vw)', minWidth: 'min(17rem, 72vw)',
    overscrollBehavior: 'contain', maxHeight: 'min(16rem, 35dvh)',
  },
  '.cm-tooltip.cm-tooltip-autocomplete > ul > li': {
    padding: 'var(--space-1) var(--space-2)', borderRadius: 'var(--radius-sm)', lineHeight: '1.5',
  },
  '.cm-tooltip.cm-tooltip-autocomplete > ul > li[aria-selected]': {
    backgroundColor: 'var(--wash)', color: 'var(--accent)',
  },
  '.cm-completionDetail': { color: 'var(--sub)', font: 'var(--font-size-xs)/1.5 var(--sans)', marginLeft: '1em' },
  '.cm-completionMatchedText': { fontWeight: 'bold', textDecoration: 'none' },
  '.cm-snippetField': { backgroundColor: 'var(--wash)' },
  '@media (pointer: coarse)': {
    '.cm-tooltip.cm-tooltip-autocomplete > ul > li': { paddingBlock: 'var(--space-3)' },
  },
})

export function writingSupport(name: string, prefs = writingPreferences.value): Extension {
  const language = writingLanguage(name)
  return [
    registerView, theme, pairSupport(language, prefs),
    EditorState.phrases.of({ 'Completions': 'Sugestões', 'Completion': 'Sugestão' }),
    autocompletion({
      activateOnTyping: prefs.automatic, filterStrict: true, maxRenderedOptions: 30, interactionDelay: 0,
      override: [writingSource(language, prefs)],
    }),
    Prec.highest(keymap.of([{ key: 'Tab', run: acceptCompletion }])),
    prefs.indent ? [] : keymap.of([{ key: 'Enter', run: target => !target.state.readOnly && insertNewlineKeepIndent(target) }]),
  ]
}

export function writingCommands(name: string): EditorCommand[] {
  return [
    { label: 'Mostrar sugestões', key: 'Ctrl-Space', run: startCompletion },
    ...surroundCommands(writingLanguage(name)),
  ]
}
