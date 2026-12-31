import type { Tree } from '@lezer/common'
import type { Analysis, HighlightSpan, OutlineItem, LayoutEdit } from './types'

/** Trabalha nos limites das regras e declarações. Os valores de propriedades e os seletores ficam intactos. */
export function analyzeStyle(source: string, tree: Tree): Analysis {
  const blocks: OutlineItem[] = []
  const edits: LayoutEdit[] = []
  const space = (from: number, to: number, insert: string) => {
    const text = source.slice(from, to)
    if (!text.trim() && text !== insert) edits.push({ from, to, insert })
  }
  let depth = 0
  tree.iterate({
    enter(ref) {
      if (ref.type.isError) throw new SyntaxError()
      const node = ref.node
      if (ref.name === ':' && node.parent?.name === 'Declaration' && node.nextSibling) {
        space(ref.to, node.nextSibling.from, ' ')
      }
      if (ref.name !== 'Block') return
      if (++depth > 100) throw new RangeError()
      const start = node.parent!.from
      const label = source.slice(start, ref.from).trim().replace(/\s+/g, ' ').slice(0, 160)
      const first = node.firstChild!
      const last = node.lastChild!
      blocks.push({ label, from: start, to: node.to, foldFrom: first.to, foldTo: last.from, kind: 'rule' })
      if (node.prevSibling) space(node.prevSibling.to, node.from, ' ')
      const indent = '\n' + '  '.repeat(depth - 1)
      for (let child = first.nextSibling; child; child = child.nextSibling) {
        const previous = child.prevSibling!
        const close = child.name === '}'
        space(previous.to, child.from, child.name === ';' || (close && previous.name === '{') ? '' : indent + (close ? '' : '  '))
      }
      if (node.parent!.parent?.name === 'StyleSheet' && node.parent!.nextSibling) {
        space(node.to, node.parent!.nextSibling.from, '\n\n')
      }
    },
    leave(node) { if (node.name === 'Block') depth-- },
  })
  return { blocks, edits }
}

export function yamlStructure(text: string, tree: Tree) {
  const blocks: OutlineItem[] = []
  tree.iterate({ enter(ref) {
    if (ref.name !== 'Pair') return
    const key = ref.node.firstChild!
    const line = text.slice(key.to, ref.to).search(/[\r\n]/)
    blocks.push({
      label: text.slice(key.from, key.to), kind: 'property', from: ref.from, to: ref.to,
      foldFrom: line >= 0 ? key.to + line : undefined, foldTo: ref.to,
    })
  } })
  return blocks
}

/** Reconhece seções INI e TOML sem transformar valores ou linhas multilinha. */
export function configStructure(text: string) {
  const blocks: OutlineItem[] = []
  const highlights: HighlightSpan[] = []
  let multiline = ''
  for (const { 0: line, index: from } of text.matchAll(/[^\r\n]+/g)) {
    const to = from + line.length
    const triple = line.match(/"""|'''/g)
    if (multiline) {
      if (triple?.includes(multiline)) multiline = ''
      continue
    }
    if (/^\s*[;#]/.test(line)) highlights.push({ from, to, style: 'tok-comment' })
    else if (/^\s*\[{1,2}[^\]]+\]{1,2}\s*(?:[#;].*)?$/.test(line)) {
      const previous = blocks.at(-1)
      if (previous) previous.to = previous.foldTo = from - (text[from - 2] === '\r' ? 2 : 1)
      blocks.push({ from, to: text.length, label: line.trim(), kind: 'section', foldFrom: to, foldTo: text.length })
      highlights.push({ from, to, style: 'tok-heading' })
    } else {
      const equals = line.indexOf('=')
      if (equals > 0) highlights.push({ from, to: from + equals, style: 'tok-propertyName' })
      if (triple && triple.length % 2) multiline = triple[0]
    }
  }
  return { highlights, blocks }
}
