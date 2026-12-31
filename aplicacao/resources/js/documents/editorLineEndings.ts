import { invertedEffects } from '@codemirror/commands'
import { Annotation, StateEffect, StateField, type EditorState } from '@codemirror/state'

// O CodeMirror conta uma posição por quebra. Guardamos um código por linha terminada,
// inclusive no histórico, pois o texto normalizado de um trecho removido perde o tipo.
function codes(text: string, count: number) {
  if (!text.includes('\r')) return 'L'.repeat(count)
  if (!text.includes('\n')) return 'R'.repeat(count)
  if (!/\r(?!\n)|(?<!\r)\n/.test(text)) return 'D'.repeat(count)
  return text.match(/\r\n?|\n/g)!.map(end => end === '\r\n' ? 'D' : end === '\r' ? 'R' : 'L').join('')
}

const separator = (code: string) => code === 'D' ? '\r\n' : code === 'R' ? '\r' : '\n'
const restore = StateEffect.define<string>()
export const pastedText = Annotation.define<string>()

function endings(types: string) {
  const uniform = /^L*$|^D+$|^R+$/.test(types)
  const prefix = !uniform && types.includes('D') ? new Uint32Array(types.length + 1) : undefined
  if (prefix) {
    for (let i = 0; i < types.length; i++) prefix[i + 1] = prefix[i] + Number(types[i] === 'D')
  }
  return { types, uniform, prefix }
}

const breaks = StateField.define<ReturnType<typeof endings>>({
  create: () => endings(''),
  update(previous, tr) {
    if (!tr.docChanged) return previous
    // Desfazer pode agrupar várias mudanças. O último efeito restaura o início do grupo.
    for (let i = tr.effects.length - 1; i >= 0; i--) {
      const effect = tr.effects[i]
      if (effect.is(restore)) return endings(effect.value)
    }
    const { doc } = tr.startState
    const pasted = tr.annotation(pastedText)
    let next = '', start = 0
    tr.changes.iterChanges((from, to, _fromB, _toB, inserted) => {
      const first = doc.lineAt(from).number - 1
      const last = doc.lineAt(to).number - 1
      const count = inserted.lines - 1
      if (!count && first === last) return
      next += previous.types.slice(start, first)
      // Enter segue a própria linha ou, no fim do arquivo, a última quebra disponível.
      const local = previous.types[first] ?? previous.types[first - 1] ?? 'L'
      next += pasted === undefined
        ? previous.types.slice(first, Math.min(first + count, last)).padEnd(count, local)
        : codes(pasted, count)
      start = last
    })
    next += previous.types.slice(start)
    return next === previous.types ? previous : endings(next)
  },
})

export function editorLineEndings(text: string) {
  return [
    text ? breaks.init(state => endings(codes(text, state.doc.lines - 1))) : breaks,
    invertedEffects.of(tr => {
      const before = tr.startState.field(breaks)
      return tr.docChanged && tr.state.field(breaks) !== before ? [restore.of(before.types)] : []
    }),
  ]
}

export function lineEnding(state: EditorState, line: number) {
  const code = state.field(breaks).types[line - 1]
  return code === 'D' ? 'CRLF' : code === 'R' ? 'CR' : code === 'L' ? 'LF' : undefined
}

export function editorText(state: EditorState) {
  const { types, uniform } = state.field(breaks)
  if (uniform) return state.doc.sliceString(0, state.doc.length, separator(types[0]))
  let line = 0
  return state.doc.toString().replace(/\n/g, () => separator(types[line++]))
}

function extra(state: EditorState, line: number) {
  const { prefix, types, uniform } = state.field(breaks)
  return prefix ? prefix[line - 1] : uniform && types[0] === 'D' ? line - 1 : 0
}

export function originalOffset(state: EditorState, position: number) {
  return position + extra(state, state.doc.lineAt(position).number)
}

export function editorOffset(state: EditorState, offset: number) {
  const { doc } = state
  let low = 1, high = doc.lines
  while (low < high) {
    const mid = Math.ceil((low + high) / 2)
    if (doc.line(mid).from + extra(state, mid) <= offset) low = mid
    else high = mid - 1
  }
  return Math.max(0, Math.min(doc.line(low).to, offset - extra(state, low)))
}
