import { invertedEffects, isolateHistory } from '@codemirror/commands'
import {
  Annotation, StateEffect, StateField, type EditorState, type Extension, type StateCommand, type Transaction,
} from '@codemirror/state'
import { EditorView, gutter, GutterMarker } from '@codemirror/view'
import type { EditorCommand } from './editorCommands.ts'

type Shared = { lines: number[]; last?: number; move: number }
type Trail = { back: number[]; forward: number[] }
const share = StateEffect.define<Shared>()
const mark = StateEffect.define<number[]>()
const reverse = StateEffect.define<{ before: number[]; after: number[]; move: number }>()
const travel = Annotation.define<Trail>()

/** Ao desfazer um movimento, aplicamos a rotação oposta inclusive aos marcadores criados depois dele. */
function direction(tr: Transaction) {
  if (!tr.isUserEvent('move.line')) return 0
  const before = tr.startState.selection.ranges
  const after = tr.newSelection.ranges
  const i = after.findIndex((range, i) => range.head !== before[i].head)
  return i < 0 ? 0 : Math.sign(after[i].head - before[i].head)
}

/** Percorre as faixas uma vez, mesmo em uma substituição de milhares de ocorrências. */
function remap(lines: number[], tr: Transaction, move: number) {
  if (!lines.length) return lines
  const result = new Set<number>()
  let i = 0, shift = 0
  const { doc } = tr.startState
  tr.changes.iterChangedRanges((from, to, start, end) => {
    if (i === lines.length) return
    const first = doc.lineAt(from), last = doc.lineAt(to).number
    const next = tr.newDoc.lineAt(start).number, limit = tr.newDoc.lineAt(end).number
    // Inserir uma quebra no começo da linha desloca o marcador. Inserir no meio mantém o início.
    while (lines[i] < first.number || (lines[i] === first.number && first.from < from)) {
      result.add(lines[i++] + shift)
    }
    if (move) {
      while (lines[i] <= last) {
        const line = lines[i++] + move
        result.add(line > last ? first.number : line < first.number ? last : line)
      }
    } else {
      while (lines[i] < last) result.add(Math.min(limit, next + lines[i++] - first.number))
    }
    shift = limit - last
  }, true)
  while (i < lines.length) result.add(lines[i++] + shift)
  const mapped = [...result]
  if (move) mapped.sort((a, b) => a - b)
  return lines.length === mapped.length && lines.every((line, i) => mapped[i] === line) ? lines : mapped
}

const shared = StateField.define<Shared>({
  create: () => ({ lines: [], move: 0 }),
  update(previous, tr) {
    let restored: number[] | undefined
    let move = 0
    for (const effect of tr.effects) {
      if (effect.is(share)) return effect.value
      if (effect.is(mark)) return { ...previous, lines: effect.value }
      if (effect.is(reverse)) {
        move = effect.value.move
        // Uma marcação manual posterior tem precedência sobre a fotografia do histórico.
        if ((restored ?? previous.lines) !== effect.value.after) {
          restored = undefined
          break
        }
        restored = effect.value.before
      }
    }
    if (!tr.docChanged) return previous
    move ||= direction(tr)
    let last = tr.selection?.main.head
    if (last === undefined) tr.changes.iterChangedRanges((_from, _to, _start, end) => { last = end })
    return { lines: restored ?? remap(previous.lines, tr, move), last, move }
  },
})

export function navigationChanged(tr: Transaction) {
  return tr.docChanged || tr.effects.some(effect => effect.is(mark))
}

/** A vista irmã recebe este efeito junto com as alterações do texto, sem assumir o cursor de origem. */
export function sharedNavigation(state: EditorState) {
  return share.of(state.field(shared))
}

export function bookmarks(state: EditorState) {
  return state.field(shared).lines.slice()
}

function remember(stack: number[], head: number) {
  return stack.at(-1) === head ? stack : [...stack.slice(-99), head]
}

/** O caminho de volta é próprio de cada vista. Digitar ou avançar por caracteres não cria uma parada por tecla. */
const trail = StateField.define<Trail>({
  create: () => ({ back: [], forward: [] }),
  update(previous, tr) {
    const visited = tr.annotation(travel)
    if (visited) return visited
    const mirrored = tr.effects.some(effect => effect.is(share))
    if (tr.docChanged) {
      const map = (pos: number) => tr.changes.mapPos(pos, 1)
      return {
        back: previous.back.map(map),
        forward: mirrored ? previous.forward.map(map) : [],
      }
    }
    if (mirrored) return previous
    const { selection, doc } = tr.startState
    const from = selection.main.head
    const to = tr.selection?.main.head
    if (to === undefined || from === to) return previous
    if (tr.isUserEvent('select.pointer') && !tr.newSelection.main.empty) return previous
    if (tr.isUserEvent('select') && !tr.isUserEvent('select.pointer') && !tr.isUserEvent('select.search')
      && Math.abs(doc.lineAt(to).number - doc.lineAt(from).number) <= 1) return previous
    return { back: remember(previous.back, from), forward: [] }
  },
})

function jump({ state, dispatch }: Parameters<StateCommand>[0], anchor?: number, path?: Trail) {
  if (anchor === undefined) return false
  dispatch(state.update({
    selection: { anchor }, effects: EditorView.scrollIntoView(anchor, { y: 'center' }),
    annotations: path && travel.of(path),
  }))
  return true
}

function historyCommand(back: boolean): EditorCommand {
  function destination(state: EditorState) {
    const path = state.field(trail)
    const head = state.selection.main.head
    const stack = back ? path.back : path.forward
    let i = stack.length - 1
    while (i >= 0 && stack[i] === head) i--
    if (i < 0) return
    const remaining = stack.slice(0, i)
    const other = remember(back ? path.forward : path.back, head)
    return {
      anchor: stack[i],
      path: back ? { back: remaining, forward: other } : { back: other, forward: remaining },
    }
  }
  return {
    label: back ? 'Voltar na navegação' : 'Avançar na navegação', key: back ? 'Alt-ArrowLeft' : 'Alt-ArrowRight',
    available: state => !!destination(state),
    run(view) {
      const target = destination(view.state)
      return jump(view, target?.anchor, target?.path)
    },
  }
}

function setMarkers({ state, dispatch }: Parameters<StateCommand>[0], lines: number[]) {
  if (state.readOnly) return false
  // A marcação pode cair no meio de um grupo de digitação. A separação impede
  // que desfazer o grupo restaure um número de linha que só existia no meio dele.
  dispatch(state.update({ effects: mark.of(lines), annotations: isolateHistory.of('full') }))
  return true
}

function toggle(target: Parameters<StateCommand>[0], pos: number) {
  const { state } = target
  const line = state.doc.lineAt(pos).number
  const lines = bookmarks(state)
  const index = lines.indexOf(line)
  if (index >= 0) lines.splice(index, 1)
  else lines.push(line)
  return setMarkers(target, lines.sort((a, b) => a - b))
}

const marked = (state: EditorState) => state.field(shared).lines.length > 0

function nextMarker(forward: boolean): StateCommand {
  return target => {
    const { state } = target
    const current = state.doc.lineAt(state.selection.main.head).number
    const lines = bookmarks(state)
    if (!lines.length) return false
    if (!forward) lines.reverse()
    const next = lines.find(line => forward ? line > current : line < current) ?? lines[0]
    return jump(target, state.doc.line(next).from)
  }
}

export const navigationCommands: EditorCommand[] = [
  { label: 'Alternar marcador de linha', key: 'Ctrl-F2', run: view => toggle(view, view.state.selection.main.head) },
  { label: 'Próximo marcador', key: 'F2', run: nextMarker(true), available: marked },
  { label: 'Marcador anterior', key: 'Shift-F2', run: nextMarker(false), available: marked },
  {
    label: 'Remover todos os marcadores', available: marked,
    run: view => marked(view.state) && setMarkers(view, []),
  },
  {
    label: 'Voltar à última edição', key: 'Ctrl-q',
    available: state => state.field(shared).last !== undefined,
    run: view => jump(view, view.state.field(shared).last),
  },
  historyCommand(true), historyCommand(false),
]

const marker = new class extends GutterMarker { elementClass = 'cm-bookmark' }()

export const bookmarkGutter = {
  class: 'cm-bookmarks', renderEmptyElements: true,
  lineMarker: ({ state }, line) => state.field(shared).lines.includes(state.doc.lineAt(line.from).number) ? marker : null,
  lineMarkerChange: update => update.startState.field(shared).lines !== update.state.field(shared).lines,
  domEventHandlers: {
    click(view, line) {
      view.focus()
      return toggle(view, line.from)
    },
  },
} satisfies Parameters<typeof gutter>[0]

export const navigationSupport: Extension = [
  shared, trail,
  invertedEffects.of(tr => {
    if (!tr.docChanged) return []
    const before = tr.startState.field(shared).lines
    const { lines: after, move } = tr.state.field(shared)
    return move || before !== after ? [reverse.of({ before, after, move: -move })] : []
  }),
  gutter(bookmarkGutter),
  EditorView.baseTheme({
    '.cm-bookmarks .cm-gutterElement': { position: 'relative', width: '1.1em', cursor: 'pointer' },
    '.cm-bookmarks .cm-bookmark::before, .cm-bookmarks .cm-gutterElement:hover::before': {
      content: '""', position: 'absolute', top: '.35em', left: '.22em', width: '.66em', height: '.94em',
      clipPath: 'polygon(0 0, 100% 0, 100% 100%, 50% 75%, 0 100%)', background: 'var(--accent)',
    },
    '.cm-bookmarks .cm-gutterElement:not(.cm-bookmark):hover::before': { opacity: '.4' },
  }),
]
