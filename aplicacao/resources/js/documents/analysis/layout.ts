import { firstIndex } from '../textPositions.ts'
import type { Fold, HighlightSpan, LayoutEdit, OutlineItem, Span } from './types'

export type StructureNode = OutlineItem & { id: number; depth: number; parent?: number; children: boolean }
type Change = Span & { raw: Span }

/** Troca somente espaços entre tokens. Mapas e sinais são calculados uma vez por versão, fora do ciclo de redimensionamento. */
export function createLayout(source: string, edits: LayoutEdit[]) {
  const changes: Change[] = []
  const generated: Span[] = []
  const pieces: string[] = []
  let previous = 0
  let size = 0
  for (const { from, to, insert } of edits.slice().sort((a, b) => a.from - b.from)) {
    const prior = source.slice(from, to)
    if (!Number.isInteger(from) || !Number.isInteger(to) || from < previous || to < from || to > source.length
      || /[^ \t\r\n]/.test(prior + insert)) throw new Error('Alteração incompatível com a fonte original.')
    if (prior === insert) continue
    const breaks = prior.match(/\r\n?|\n/g) ?? []
    let used = 0
    const space = insert.replace(/\r\n?|\n/g, eol => breaks[used++] ?? eol)
    if (prior === space) continue

    size += from - previous
    const end = size + space.length
    if (end > 2_097_152) throw new Error('O texto formatado excede o limite de leitura.')
    pieces.push(source.slice(previous, from), space)
    changes.push({ raw: { from, to }, from: size, to: end })
    // As quebras já existentes mantêm LF, CR ou CRLF. Apenas a parte acrescentada recebe marca de geração.
    const sameLine = prior.split(/\r\n?|\n/)
    let i = 0
    for (const hit of space.matchAll(/([ \t]*)(\r\n?|\n|$)/g)) {
      const [whole, indent, br] = hit
      if (!whole) continue
      const original = sameLine[i] ?? ''
      let common = 0
      while (common < indent.length && original[common] === indent[common]) common++
      const start = size + hit.index
      if (common < indent.length) generated.push({ from: start + common, to: start + indent.length })
      if (br && i >= breaks.length) generated.push({ from: start + indent.length, to: start + whole.length })
      i++
    }
    size = end
    previous = to
  }
  pieces.push(source.slice(previous))
  const text = pieces.join('')
  if (text.length > 2_097_152) throw new Error('O texto formatado excede o limite de leitura.')

  /** A borda direita de um token fica antes do recuo novo. O token seguinte começa depois dele. */
  function map(offset: number, reverse: boolean, end: boolean) {
    const i = firstIndex(0, changes.length, i => {
      const start = (reverse ? changes[i] : changes[i].raw).from
      return end ? start >= offset : start > offset
    }) - 1
    if (i < 0) return offset
    const edit = changes[i]
    const before = reverse ? edit : edit.raw
    const after = reverse ? edit.raw : edit
    if (offset >= before.to) return after.to + offset - before.to
    return after.from + Math.min(offset - before.from, after.to - after.from)
  }
  return {
    text, generated,
    display: (offset: number, end = false) => map(offset, false, end),
    original: (offset: number) => map(offset, true, false),
  }
}

export type Layout = ReturnType<typeof createLayout>
export type SourceView = { text: string; highlights: HighlightSpan[]; generated: Span[]; folds: Fold[] }

/** Índices estáveis nos dois modos. A faixa de uma estrutura contém todos os seus descendentes. */
export function outline(blocks: OutlineItem[]): StructureNode[] {
  const sorted = blocks.slice().sort((a, b) => a.from - b.from || b.to - a.to)
  const path: StructureNode[] = []
  return sorted.map((block, id) => {
    while (path.length && path.at(-1)!.to < block.to) path.pop()
    const parent = path.at(-1)
    if (parent) parent.children = true
    const node = { ...block, id, depth: path.length, parent: parent?.id, children: false }
    path.push(node)
    return node
  })
}

export function sourceView(source: string, tree: StructureNode[], highlights: HighlightSpan[], layout?: Layout): SourceView {
  const folds: Fold[] = []
  for (const { id, from, label, foldFrom, foldTo } of tree) {
    if (foldFrom === undefined || foldTo === undefined || foldFrom >= foldTo) continue
    folds.push({
      id, label, start: layout?.display(from) ?? from,
      from: layout?.display(foldFrom, true) ?? foldFrom, to: layout?.display(foldTo) ?? foldTo,
    })
  }
  if (!layout) return { folds, highlights, text: source, generated: [] }
  const colors = highlights.map(({ from, to, style }) => ({
    from: layout.display(from), to: layout.display(to, true), style,
  })).filter(span => span.from < span.to)
  return { folds, highlights: colors, text: layout.text, generated: layout.generated }
}

export function nodeAt(tree: StructureNode[], offset: number) {
  const index = firstIndex(0, tree.length, i => tree[i].from > offset) - 1
  let item: StructureNode | undefined = tree[index]
  while (item && item.to <= offset && item.parent !== undefined) item = tree[item.parent]
  return item
}
