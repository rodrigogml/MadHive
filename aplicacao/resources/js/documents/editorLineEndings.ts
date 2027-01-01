import { invertedEffects } from '@codemirror/commands'
import { Annotation, StateEffect, StateField, type EditorState, type Transaction } from '@codemirror/state'

// O CodeMirror conta uma posição por quebra. Guardamos um código por linha terminada,
// inclusive no histórico, pois o texto normalizado de um trecho removido perde o tipo.
function codes(text: string, count: number) {
  if (!text.includes('\r')) return 'L'.repeat(count)
  if (!text.includes('\n')) return 'R'.repeat(count)
  if (!/\r(?!\n)|(?<!\r)\n/.test(text)) return 'D'.repeat(count)
  return text.match(/\r\n?|\n/g)!.map(end => end === '\r\n' ? 'D' : end === '\r' ? 'R' : 'L').join('')
}

const separator = (code: string) => code === 'D' ? '\r\n' : code === 'R' ? '\r' : '\n'
const localCode = (types: string, index: number) => types[index] ?? types[index - 1] ?? 'L'
const restore = StateEffect.define<string>()
/** A vista que recebe uma edição deve usar inclusive os terminadores restaurados por Desfazer. */
export function sharedEndings(state: EditorState) {
  return restore.of(state.field(breaks).types)
}

export const pastedText = Annotation.define<string>()
/** Texto original de cada alteração em ordem de documento, inclusive nas substituições adjacentes. */
export const insertedText = Annotation.define<readonly string[]>()

function endings(types: string) {
  const uniform = /^L*$|^D+$|^R+$/.test(types)
  const prefix = !uniform && types.includes('D') ? new Uint32Array(types.length + 1) : undefined
  if (prefix) {
    for (let i = 0; i < types.length; i++) prefix[i + 1] = prefix[i] + Number(types[i] === 'D')
  }
  return { types, uniform, prefix }
}

/** Uma linha vazia entre CR e LF desapareceria na próxima leitura. Preserva o CR e separa o LF como CRLF. */
function separateBreaks(types: string, tr: Transaction) {
  if (!types.includes('RL')) return types
  let start = 0, result = ''
  tr.changes.iterChangedRanges((_from, _to, from, to) => {
    const first = tr.newDoc.lineAt(from).number - 1
    const last = tr.newDoc.lineAt(to).number - 1
    for (let i = Math.max(first, start, 1); i <= last; i++) {
      if (types[i - 1] !== 'R' || types[i] !== 'L' || tr.newDoc.line(i + 1).length) continue
      result += types.slice(start, i) + 'D'
      start = i + 1
    }
  })
  return start ? result + types.slice(start) : types
}

const breaks = StateField.define<ReturnType<typeof endings>>({
  create: () => endings(''),
  update(previous, tr) {
    if (!tr.docChanged) return previous
    // Desfazer pode agrupar várias mudanças. O último efeito restaura o início do grupo.
    for (let i = tr.effects.length - 1; i >= 0; i--) {
      const effect = tr.effects[i]
      if (effect.is(restore)) return effect.value === previous.types ? previous : endings(effect.value)
    }
    const { doc } = tr.startState
    // O CodeMirror pode agrupar exclusões vizinhas e omitir substituições vazias.
    const parts = tr.annotation(insertedText)?.filter(text => /[\r\n]/.test(text))
    const clipboard = tr.annotation(pastedText)
    let next = '', start = 0, index = 0
    tr.changes.iterChanges((from, to, _fromB, _toB, inserted) => {
      const first = doc.lineAt(from).number - 1
      const last = doc.lineAt(to).number - 1
      const count = inserted.lines - 1
      if (!count && first === last) return
      const pasted = parts && count ? parts[index++] : clipboard
      next += previous.types.slice(start, first)
      // Enter segue a própria linha ou, no fim do arquivo, a última quebra disponível.
      const local = localCode(previous.types, first)
      next += pasted === undefined
        ? previous.types.slice(first, Math.min(first + count, last)).padEnd(count, local)
        : codes(pasted, count)
      start = last
    }, !!parts || clipboard !== undefined)
    next = separateBreaks(next + previous.types.slice(start), tr)
    return next === previous.types ? previous : endings(next)
  },
})

export function editorLineEndings(text: string) {
  return [
    text ? breaks.init(state => endings(codes(text, state.doc.lines - 1))) : breaks,
    invertedEffects.of(tr => {
      const before = tr.startState.field(breaks)
      // Em um arquivo misto a inversão pode recriar uma quebra a partir de outra
      // vizinha, mesmo se a edição original preservou a sequência de tipos.
      return tr.docChanged && (!before.uniform || tr.state.field(breaks) !== before) ? [restore.of(before.types)] : []
    }),
  ]
}

export function lineEnding(state: EditorState, line: number) {
  const code = state.field(breaks).types[line - 1]
  return code === 'D' ? 'CRLF' : code === 'R' ? 'CR' : code === 'L' ? 'LF' : undefined
}

export function editorLineEnding(state: EditorState) {
  return state.field(breaks).uniform ? lineEnding(state, 1) ?? 'LF' : 'Misto'
}

/** Quebra usada ao inserir linhas, inclusive após a última linha sem terminador. */
export function editorLineSeparator(state: EditorState, line: number) {
  return separator(localCode(state.field(breaks).types, line - 1))
}

/** Recorta pelas posições do CodeMirror e devolve o trecho com os terminadores originais. */
export function editorText(state: EditorState, from = 0, to = state.doc.length) {
  const { types, uniform } = state.field(breaks)
  if (uniform) return state.doc.sliceString(from, to, separator(types[0]))
  let line = state.doc.lineAt(from).number - 1
  return state.doc.sliceString(from, to).replace(/\n/g, () => separator(types[line++]))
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
