import type { OutlineItem } from './types'

export type Heading = { label: string; level: number; anchor: string; line: number; end: number }

/** Usa as próprias âncoras do conversor GFM, inclusive em títulos repetidos e em títulos Setext. */
export function markdownSections(text: string, headings: Heading[]) {
  const starts = [0]
  for (const m of text.matchAll(/\r\n?|\n/g)) starts.push(m.index + m[0].length)
  const stack: { item: OutlineItem; level: number }[] = []
  const blocks: OutlineItem[] = []
  for (const { label, anchor, line, end, level } of headings) {
    const from = starts[line - 1]
    if (from === undefined) continue
    while (stack.length && stack.at(-1)!.level >= level) stack.pop()!.item.to = from
    const item: OutlineItem = { from, to: text.length, label: label || 'Seção', anchor, kind: 'heading' }
    const next = starts[end]
    if (next !== undefined) {
      item.foldFrom = next - (text[next - 2] === '\r' ? 2 : 1)
      item.foldTo = text.length
    }
    stack.push({ item, level })
    blocks.push(item)
  }
  for (const block of blocks) {
    if (block.foldFrom === undefined) continue
    let stop = block.to
    while (stop > block.foldFrom && /[\r\n]/.test(text[stop - 1])) stop--
    block.foldTo = stop
  }
  return blocks
}
