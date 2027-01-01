import { isolateHistory } from '@codemirror/commands'
import {
  Annotation, EditorSelection, Transaction, type ChangeSet, type EditorState, type SelectionRange, type StateEffect,
} from '@codemirror/state'
import type { EditorView } from '@codemirror/view'
import { sharedEndings } from './editorLineEndings.ts'
import { navigationChanged, sharedNavigation } from './editorNavigation.ts'

export type Split = 'vertical' | 'horizontal'
export const synchronized = Annotation.define<boolean>()

function validSelection(ranges: readonly SelectionRange[], main: number) {
  return EditorSelection.create(ranges.map(range =>
    range.from > range.to ? EditorSelection.cursor(range.head) : range), main)
}

/**
 * Uma substituição que engloba por inteiro uma seleção pode mapear o início para
 * depois do fim. Recolhe só esses intervalos no lado ativo do cursor. Registra
 * também seleções consumidas por completo para impedir que uma próxima digitação
 * agrupada no histórico cruze os limites originais ao refazer a edição.
 */
export function mappedSelection(state: EditorState, changes: ChangeSet): EditorSelection | undefined {
  const { ranges, mainIndex } = state.selection
  if (changes.empty || ranges.every(range => range.empty)) return
  const mapped = ranges.map(range => range.map(changes))
  if (mapped.some((range, i) => !ranges[i].empty && range.from >= range.to)) return validSelection(mapped, mainIndex)
}

/**
 * Desfazer e refazer ignoram os filtros do CodeMirror. Ao alterná-los, o próprio
 * histórico pode recalcular um intervalo invertido, inclusive ao mover linhas.
 * Conserva as transações originais e corrige só a seleção antes de desenhar.
 */
export function dispatchEditorTransactions(transactions: readonly Transaction[], view: EditorView) {
  const last = transactions.at(-1)
  if (!last || !last.newSelection.ranges.some(range => range.from > range.to)) return view.update(transactions)
  const { ranges, mainIndex } = last.newSelection
  const repair = last.state.update({
    selection: validSelection(ranges, mainIndex), annotations: Transaction.addToHistory.of(false), filter: false,
  })
  view.update([...transactions, repair])
}

/**
 * Só a vista principal mantém histórico. O par recebe o mesmo ChangeSet, sem copiar
 * seleção, rolagem, dobras, sugestões ou histórico de navegação. Filtros de digitação
 * já foram executados na origem. Repeti-los poderia, por exemplo, indentar duas vezes.
 */
export function mirrorChange(tr: Transaction, target: EditorState) {
  if (tr.annotation(synchronized) || !navigationChanged(tr)) return
  const effects: StateEffect<unknown>[] = [sharedNavigation(tr.state)]
  if (tr.docChanged) effects.push(sharedEndings(tr.state))
  const isolation = tr.annotation(isolateHistory)
  const history = tr.annotation(Transaction.addToHistory)
  return target.update({
    changes: tr.changes, selection: mappedSelection(target, tr.changes), effects, filter: false,
    userEvent: tr.annotation(Transaction.userEvent),
    annotations: [
      synchronized.of(true),
      ...isolation ? [isolateHistory.of(isolation)] : [],
      ...history === false ? [Transaction.addToHistory.of(false)] : [],
    ],
  })
}

export function dispatchMirror(tr: Transaction, target: EditorView) {
  const copy = mirrorChange(tr, target.state)
  if (!copy) return
  target.dispatch(copy)
  // Refazer usa a primeira seleção registrada após a edição. Sem ela o histórico
  // recalcularia o intervalo invertido a partir da seleção anterior à troca.
  if (copy.selection) target.dispatch(target.state.update({ selection: copy.selection }))
}

export function splitRatio(percent: number) {
  return Number.isFinite(percent) ? Math.min(80, Math.max(20, Math.round(percent))) : 50
}
