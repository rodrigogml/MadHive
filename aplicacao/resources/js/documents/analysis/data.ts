import { parser as json } from '@lezer/json'
import { classHighlighter, highlightTree } from '@lezer/highlight'
import type { SyntaxNode } from '@lezer/common'
import type { AnalyzedDocument, Analysis, OutlineItem, LayoutEdit, HighlightSpan } from './types'

/** Preserva chaves duplicadas, ordem, escapes e grafia numérica. Os valores nunca são serializados de novo. */
export function analyzeJson(text: string, records: boolean): AnalyzedDocument {
  const blocks: OutlineItem[] = []
  const edits: LayoutEdit[] = []
  const highlights: HighlightSpan[] = []
  let count = 0

  function record(source: string, offset: number) {
    if (!source.trim()) return
    count++
    JSON.parse(source)
    const tree = json.parse(source)
    highlightTree(tree, classHighlighter, (from, to, style) => highlights.push({ from: offset + from, to: offset + to, style }))
    const root = tree.topNode.firstChild!
    const label = records ? 'Registro ' + count : root.name === 'Array' ? 'Lista' : 'Objeto'
    const value = (node: SyntaxNode) => source.slice(node.from, node.to)
    const space = (from: number, to: number, insert: string) => {
      if (source.slice(from, to) !== insert) edits.push({ from: offset + from, to: offset + to, insert })
    }

    function visit(node: SyntaxNode, label: string, start: number, depth: number) {
      if (depth > 100 || blocks.length >= 4000) throw new RangeError()
      const container = node.name === 'Array' || node.name === 'Object'
      if (depth || container || records) {
        const item: OutlineItem = {
          label: label.slice(0, 160), kind: records && !depth ? 'record' : container ? node.name.toLowerCase() : 'property',
          from: offset + start, to: offset + node.to,
        }
        if (container && node.firstChild!.nextSibling!.nextSibling) {
          item.foldFrom = offset + node.from + 1
          item.foldTo = offset + node.to - 1
        }
        blocks.push(item)
      }
      if (!container) return
      const indent = '\n' + '  '.repeat(depth)
      let last = node.from + 1
      let index = 0
      for (let child = node.firstChild!.nextSibling!; child.nextSibling; child = child.nextSibling) {
        if (child.name === ',') {
          space(last, child.from, '')
        } else {
          space(last, child.from, indent + '  ')
          if (child.name === 'Property') {
            const key = child.firstChild!
            const val = child.lastChild!
            const colon = key.nextSibling!
            space(key.to, colon.from, '')
            space(colon.to, val.from, ' ')
            visit(val, JSON.parse(value(key)) || '""', child.from, depth + 1)
          } else visit(child, '[' + index + ']', child.from, depth + 1)
          index++
        }
        last = child.to
      }
      space(last, node.to - 1, index ? indent : '')
    }
    visit(root, label, root.from, 0)
  }

  const start = text.startsWith('\uFEFF') ? 1 : 0
  if (records) {
    for (const hit of text.slice(start).matchAll(/[^\r\n]+/g)) record(hit[0], start + hit.index)
  } else record(text.slice(start), start)
  return { blocks, edits, highlights, formatted: true }
}

/** CSV ou TSV sem avaliação de fórmulas, com aspas escapadas e quebras internas. */
export function analyzeTable(text: string, language: string): Analysis {
  const start = text.startsWith('\uFEFF') ? 1 : 0
  const first = text.slice(start).split(/\r\n?|\n/, 1)[0].replace(/"(?:[^"]|"")*"/g, '')
  const separator = language === 'tsv' ? '\t' : language === 'psv' ? '|'
    : first.split(';').length > first.split(',').length ? ';' : ','
  const table: string[][] = []
  const blocks: OutlineItem[] = []
  let cells = 0
  let row: string[] = []
  let from = start
  let i = start
  while (i < text.length) {
    if (++cells > 20_000 || row.length >= 256 || table.length >= 4000) throw new RangeError()
    let cell = ''
    if (text[i] === '"') {
      i++
      for (;;) {
        const quote = text.indexOf('"', i)
        if (quote < 0) throw new SyntaxError()
        cell += text.slice(i, quote)
        i = quote + 1
        if (text[i] !== '"') break
        cell += '"'
        i++
      }
      if (i < text.length && ![separator, '\r', '\n'].includes(text[i])) throw new SyntaxError()
    } else {
      const begin = i
      while (i < text.length && text[i] !== separator && !/[\r\n]/.test(text[i])) i++
      cell = text.slice(begin, i)
    }
    row.push(cell)
    if (text[i] === separator) {
      i++
      if (i < text.length) continue
      if (++cells > 20_000 || row.length >= 256) throw new RangeError()
      row.push('')
    }
    table.push(row)
    blocks.push({ from, to: i, label: table.length + ' · ' + row[0].slice(0, 100), kind: 'record' })
    if (text[i] === '\r' && text[i + 1] === '\n') i++
    from = ++i
    row = []
  }
  return { blocks, edits: [], table }
}
