import type { Fold, Span } from './analysis/types.ts'
import { firstIndex, textPositions } from './textPositions.ts'

type Source = ReturnType<typeof textPositions>
type Hidden = { fold: Fold; from: number; to: number; at: number }

/** Índice local de uma linha, mesmo quando o trecho começa no meio do arquivo. */
export function lineAt(lines: Uint32Array, offset: number) {
  return firstIndex(0, lines.length, i => lines[i] > offset) - 1
}

/**
 * Substitui o interior de cada bloco recolhido por uma reticência. A posição antes dela
 * indica o início do intervalo e a seguinte indica seu fim, inclusive para copiar a seleção.
 */
export function projectText(source: Source, folds: readonly Fold[] = [], collapsed?: ReadonlySet<number>) {
  const hidden: Hidden[] = []
  const pieces: string[] = []
  let cursor = 0
  let removed = 0
  if (collapsed?.size) {
    const selected = folds.filter(fold => collapsed.has(fold.id))
      .sort((a, b) => a.from - b.from || b.to - a.to)
    for (const fold of selected) {
      const from = source.displayOffset(fold.from)
      const to = source.displayOffset(fold.to, true)
      if (from < cursor || to <= from || to > source.text.length) continue
      pieces.push(source.text.slice(cursor, from), '…')
      hidden.push({ fold, from, to, at: from - removed })
      removed += to - from - 1
      cursor = to
    }
  }
  const { text, lines } = hidden.length ? textPositions(pieces.join('') + source.text.slice(cursor)) : source

  // Os intervalos internos usam LF. As chamadas públicas usam as posições UTF-16 do modo ativo.
  function expanded(offset: number) {
    const previous = hidden[firstIndex(0, hidden.length, i => hidden[i].at >= offset) - 1]
    return previous ? previous.to + offset - previous.at - 1 : offset
  }

  function displayOffset(original: number, end = false) {
    const offset = source.displayOffset(original, end)
    const previous = hidden[firstIndex(0, hidden.length, i => hidden[i].from >= offset) - 1]
    if (!previous) return offset
    if (offset < previous.to) return previous.at + (end ? 1 : 0)
    return previous.at + 1 + offset - previous.to
  }

  function containing(offset: number) {
    const previous = hidden[firstIndex(0, hidden.length, i => hidden[i].fold.from > offset) - 1]
    if (previous && offset < previous.fold.to) return previous.fold
  }

  return {
    source, text, lines, hidden, displayOffset, containing,
    originalOffset: (offset: number) => source.originalOffset(expanded(offset)),
    markAt: (offset: number) => text[offset] === '…' ? undefined : source.markAt(expanded(offset)),
    sourceLine: (index: number) => hidden.length ? lineAt(source.lines, expanded(lines[index])) : index,
    visibleLine: (index: number) => hidden.length
      ? lineAt(lines, displayOffset(source.originalOffset(source.lines[index]))) : index,
  }
}

/** Agrupa controles pela linha apresentada e oculta os filhos dos blocos fechados. */
export function foldGroups(view: ReturnType<typeof projectText>, folds: readonly Fold[]) {
  const groups = new Map<number, Fold[]>()
  for (const fold of folds) {
    if (fold.from >= fold.to || fold.start < 0 || fold.start >= fold.to) continue
    const parent = view.containing(fold.from)
    if (parent && parent.id !== fold.id) continue
    const line = lineAt(view.lines, view.displayOffset(fold.start))
    const group = groups.get(line)
    if (group) group.push(fold)
    else groups.set(line, [fold])
  }
  return groups
}

/** As inserções do formatador chegam em ordem de ocorrência e sem sobreposição. */
export function generatedAt(edits: readonly Span[], offset: number) {
  const next = firstIndex(0, edits.length, i => edits[i].to > offset)
  return next < edits.length && edits[next].from <= offset
}
