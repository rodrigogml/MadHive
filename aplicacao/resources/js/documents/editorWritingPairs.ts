import { syntaxTree } from '@codemirror/language'
import { isolateHistory } from '@codemirror/commands'
import {
  EditorSelection, MapMode, StateEffect, StateField, type EditorState, type StateCommand,
} from '@codemirror/state'
import { EditorView, keymap } from '@codemirror/view'
import type { EditorCommand } from './editorCommands.ts'
import type { WritingPreferences } from './editorWritingPreferences.ts'
import { markup } from './editorWritingCatalog.ts'

const closing: Record<string, string> = { '(': ')', '[': ']', '{': '}', "'": "'", '"': '"', '`': '`' }
const preferences: Record<string, keyof WritingPreferences> = {
  '(': 'parentheses', ')': 'parentheses', '[': 'brackets', ']': 'brackets', '{': 'braces', '}': 'braces',
  "'": 'quotes', '"': 'quotes', '`': 'quotes',
}

function escaped(state: EditorState, pos: number) {
  let start = pos
  while (start && state.sliceDoc(start - 1, start) === '\\') start--
  return (pos - start) % 2 === 1
}

/** Distingue o fim de um literal fechado do ponto de digitação dentro de um literal ou comentário. */
export function inLiteral(state: EditorState, pos: number, language: string) {
  const cursor = syntaxTree(state).resolveInner(pos, -1).cursor()
  do {
    if (/Comment$/.test(cursor.name)) {
      return cursor.to > pos || !/(?:\*\/|-->)$/.test(state.sliceDoc(pos - 3, pos))
    }
    if (/^(?:.*String(?:Literal)?|CharacterLiteral|AttributeValue|InlineCode|RegExp)$/.test(cursor.name)) {
      return cursor.to > pos || pos - cursor.from === 1 || !/["'`/]/.test(state.sliceDoc(pos - 1, pos))
        || escaped(state, pos - 1)
    }
  } while (cursor.parent())
  // Algumas gramáticas, em especial Java, dividem uma string sem fechamento em nós de erro.
  if (!/^(?:java|cpp|sql)$/.test(language)) return false
  const line = state.sliceDoc(state.doc.lineAt(pos).from, pos)
  let quote = ''
  for (const [token] of line.matchAll(/\\.|["']|\/\*|\*\/|--/g)) {
    if (quote) {
      if (quote === token) quote = ''
    } else if (token === '--' && language === 'sql') return true
    else if (token === '/*') quote = '*/'
    else if (token.length === 1) quote = token
  }
  return !!quote
}

// A marca identifica apenas fechamentos criados por esta vista, nunca delimitadores já presentes no arquivo.
const created = StateEffect.define<number>({ map: (pos, changes) => changes.mapPos(pos, 1) })
const autoclosers = StateField.define<Set<number>>({
  create: () => new Set(),
  update(previous, tr) {
    if (!tr.docChanged && !tr.selection) return previous
    const active = new Set(tr.newSelection.ranges.map(r => tr.newDoc.lineAt(r.head).number))
    const marks = new Set<number>()
    for (const pos of previous) {
      const next = tr.changes.mapPos(pos, 1, MapMode.TrackAfter)
      if (next !== null && active.has(tr.newDoc.lineAt(next).number)) marks.add(next)
    }
    for (const effect of tr.effects) if (effect.is(created)) marks.add(effect.value)
    return marks
  },
})

function enterPair(state: EditorState, pos: number, ch: string, language: string) {
  const next = state.sliceDoc(pos, pos + 1)
  if (next && !/[\s)\]};:,>]/.test(next)) return false
  if (closing[ch] === ch) {
    if (/[\p{L}\p{N}_]/u.test(state.sliceDoc(pos - 1, pos))) return false
    if (ch === '`' && !/^(?:javascript|typescript|jsx|tsx|markdown|sql|text)$/.test(language)) return false
    if (ch === "'" && /^jsonl?$/.test(language)) return false
  }
  return !inLiteral(state, pos, language)
}

/** O mesmo gesto pode envolver seleções, inserir pares ou escrever literalmente em cursores distintos. */
export function pairInput(state: EditorState, ch: string, language: string, prefs: WritingPreferences) {
  if (state.readOnly || ch.length !== 1 || !'()[]{}"\'`'.includes(ch)) return
  const close = closing[ch]
  const enabled = prefs[preferences[ch]]
  const marks = state.field(autoclosers)
  let changed = false
  const spec = state.changeByRange(range => {
    const { from, to } = range
    if (!range.empty && close && prefs.surround) {
      changed = true
      return {
        changes: [{ from, insert: ch }, { from: to, insert: close }],
        range: EditorSelection.range(range.anchor + 1, range.head + 1),
      }
    }
    if (range.empty && enabled && !escaped(state, from)) {
      if (marks.has(from) && ch === state.sliceDoc(from, from + 1)) {
        changed = true
        return { range: EditorSelection.cursor(from + 1) }
      }
      if (close && enterPair(state, from, ch, language)) {
        changed = true
        return {
          changes: { from, insert: ch + close }, range: EditorSelection.cursor(from + 1),
          effects: created.of(from + 1),
        }
      }
    }
    return { changes: { from, to, insert: ch }, range: EditorSelection.cursor(from + 1) }
  })
  if (changed) return state.update(spec, { scrollIntoView: true, userEvent: 'input.type' })
}

export const deleteEmptyPairs: StateCommand = ({ state, dispatch }) => {
  if (state.readOnly || !state.selection.ranges.every(({ empty, from }) =>
    empty && state.field(autoclosers).has(from)
      && closing[state.sliceDoc(from - 1, from)] === state.sliceDoc(from, from + 1))) return false
  const changes = state.changeByRange(({ from }) => ({
    changes: { from: from - 1, to: from + 1 }, range: EditorSelection.cursor(from - 1),
  }))
  dispatch(state.update(changes, { userEvent: 'delete.backward', scrollIntoView: true }))
  return true
}

export function pairSupport(language: string, prefs: WritingPreferences) {
  return [
    autoclosers,
    EditorView.inputHandler.of((view, from, to, ch) => {
      const { state } = view
      if (view.composing || from !== state.selection.main.from || to !== state.selection.main.to) return false
      const tr = pairInput(state, ch, language, prefs)
      if (!tr) return false
      view.dispatch(tr)
      return true
    }),
    keymap.of([{ key: 'Backspace', run: deleteEmptyPairs }]),
  ]
}

const selected = (state: EditorState) => !state.readOnly && state.selection.ranges.every(range => !range.empty)
const history = { annotations: isolateHistory.of('full'), userEvent: 'input.wrap', scrollIntoView: true }

function surround(label: string, prefix: string, suffix = prefix): EditorCommand {
  return {
    label: 'Envolver com ' + label,
    available: selected,
    run({ state, dispatch }) {
      if (!selected(state)) return false
      const changes = state.changeByRange(({ from, to, anchor, head }) => ({
        changes: [{ from, insert: prefix }, { from: to, insert: suffix }],
        range: prefix === '[' ? EditorSelection.range(to + 3, to + suffix.length)
          : EditorSelection.range(anchor + prefix.length, head + prefix.length),
      }))
      dispatch(state.update(changes, history))
      return true
    },
  }
}

/** Insere somente as bordas para conservar as quebras e o texto literal, inclusive marcadores de modelo. */
const wrapElement: EditorCommand = {
  label: 'Envolver com tag',
  available: state => selected(state) && state.selection.ranges.length === 1,
  run({ state, dispatch }) {
    if (!wrapElement.available!(state)) return false
    const { from, to } = state.selection.main
    dispatch(state.update({
      changes: [{ from, insert: '<tag>' }, { from: to, insert: '</tag>' }],
      selection: EditorSelection.create([EditorSelection.range(from + 1, from + 4), EditorSelection.range(to + 7, to + 10)]),
      ...history,
    }))
    return true
  },
}

export function surroundCommands(language: string) {
  if (language === 'markdown') return [
    surround('negrito', '**'), surround('itálico', '*'), surround('código', '`'),
    surround('tachado', '~~'), surround('link', '[', '](endereço)'),
  ]
  return markup.has(language) ? [wrapElement] : []
}
