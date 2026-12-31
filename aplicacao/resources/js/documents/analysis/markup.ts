import type { SyntaxNode, Tree } from '@lezer/common'
import { parser as htmlParser } from '@lezer/html'
import { parser as xmlParser } from '@lezer/xml'
import { staticHtml } from './staticHtml.ts'
import type { Analysis, LayoutEdit, OutlineItem } from './types'

const optionalClose = new Set('html head body p li dt dd rt rp optgroup option colgroup thead tbody tfoot tr td th'.split(' '))
const verbatim = new Set('pre code kbd samp textarea script style title xmp noscript iframe text tspan textpath'.split(' '))
// Inserir uma quebra entre duas tags em linha pode introduzir um espaço no texto lido.
const separate = new Set(('html head body meta link style base script title header footer nav main section article aside address '
  + 'h1 h2 h3 h4 h5 h6 div p hr pre blockquote figure figcaption ol ul li dl dt dd form fieldset '
  + 'table caption colgroup col thead tbody tfoot tr td th details summary template').split(' '))
const spacing = /^[ \r\n\t]*$/
const indent = (depth: number) => '\n' + '  '.repeat(depth)
const invalid = new Error('Marcação inválida ou incompleta. Consulte o Raw.')
const limit = new Error('A marcação excede o limite de estrutura ou formatação. Consulte o Raw.')
const entities = new Error('DTDs e entidades personalizadas não têm formatação. Consulte o Raw.')

/** Analisa apenas a fonte. XML, XSD e SVG nunca passam por um navegador ou resolvedor de entidades. */
export function analyzeMarkup(text: string, language: string, parsed?: Tree): Analysis {
  const html = language === 'html'
  const schema = language === 'xsd'
  const blocks: OutlineItem[] = []
  const edits: LayoutEdit[] = []
  const source = (node: SyntaxNode) => text.slice(node.from, node.to)
  const tagName = (node: SyntaxNode) => source(node.firstChild!.getChild('TagName')!)

  function space(from: number, to: number, insert: string) {
    const before = text.slice(from, to)
    if (from > to || !spacing.test(before)) throw invalid
    if (before === insert) return
    if (edits.length >= 60_000) throw limit
    edits.push({ from, to, insert })
  }

  function visit(node: SyntaxNode, depth: number, literal: boolean, preserve: boolean) {
    if (depth > 100) throw limit
    const root = node.name === 'Document'
    const open = root ? null : node.firstChild!
    const close = node.getChild('CloseTag')
    if (open) {
      if (blocks.length >= 4000) throw limit
      const tag = tagName(node)
      const local = tag.toLowerCase().split(':').at(-1)!
      if (!close && open.name !== 'SelfClosingTag' && !(html && optionalClose.has(local))) throw invalid
      const attrs = open.getChildren('Attribute')
      const values = new Map<string, string>()
      for (const attr of attrs) {
        const name = source(attr.firstChild!)
        const key = html ? name.toLowerCase() : name
        if (values.has(key)) throw invalid
        const value = attr.lastChild!
        values.set(key, value.name === 'AttributeValue' ? source(value).slice(1, -1)
          : value.name === 'UnquotedAttributeValue' ? source(value) : '')
      }
      const keys = schema ? ['name', 'ref', 'type'] : ['id', 'name', 'class']
      const key = keys.find(item => values.get(item))
      const hint = key ? ` ${key}="${values.get(key)!.slice(0, 80).replace(/\s+/g, ' ')}"` : ''
      const kind = schema && ['complextype', 'simpletype'].includes(local) ? 'type'
        : schema && ['element', 'attribute'].includes(local) ? 'property' : 'tag'
      const item: OutlineItem = { label: `<${tag.slice(0, 80)}${hint}>`, kind, from: node.from, to: node.to }
      if (close && close.from > open.to) {
        item.foldFrom = open.to
        item.foldTo = close.from
      }
      blocks.push(item)

      literal ||= verbatim.has(local)
      if (values.has('xml:space')) preserve = values.get('xml:space') !== 'default'
      if (!literal && !preserve) {
        const wrap = attrs.length >= 4 || (attrs.length > 1 && open.to - open.from + (depth - 1) * 2 > 96)
        let end = open.getChild('TagName')!.to
        for (const attr of attrs) {
          space(end, attr.from, wrap ? indent(depth) : ' ')
          end = attr.to
        }
      }
    }

    const children: SyntaxNode[] = []
    let inline = false
    for (let child = open ? open.nextSibling : node.firstChild; child && child.name !== 'CloseTag'; child = child.nextSibling) {
      if (child.name === 'Text' && spacing.test(source(child))) continue
      if (child.name === 'Element') {
        if (html && !separate.has(tagName(child).toLowerCase())) inline = true
      } else if (!['Comment', 'ProcessingInst', 'DoctypeDecl'].includes(child.name)) {
        if (root && !html && !(child.from === 0 && /^\uFEFF[ \t\r\n]*$/.test(source(child)))) throw invalid
        // Texto misto, referências e CDATA precisam manter até os espaços entre os filhos.
        if (!root) literal = true
        inline = true
        continue
      }
      children.push(child)
    }
    const arrange = !literal && !preserve && !inline
    let end = open?.to
    for (const child of children) {
      if (arrange && end !== undefined) space(end, child.from, indent(depth))
      if (child.name === 'Element') visit(child, depth + 1, literal, preserve)
      end = child.to
    }
    if (arrange && children.length && close) space(end!, close.from, indent(depth - 1))
  }

  try {
    if (text.length > 512 * 1024) throw limit
    const tree = parsed ?? (html ? htmlParser : xmlParser).parse(text)
    tree.iterate({ enter(node) {
      if (node.type.isError || node.name === 'MismatchedCloseTag' || node.name === 'MissingCloseTag') throw invalid
      if (html) return
      if (node.name === 'DoctypeDecl' || (node.name === 'EntityReference'
        && !/^&(amp|lt|gt|quot|apos);$/.test(text.slice(node.from, node.to)))) throw entities
    } })
    if (!html && tree.topNode.getChildren('Element').length !== 1) throw invalid
    visit(tree.topNode, 0, false, false)
    return html ? { blocks, edits, preview: staticHtml(text) } : { blocks, edits }
  } catch (error) {
    return { blocks: [], edits: [], error: error === limit ? limit.message : error === entities ? entities.message : invalid.message }
  }
}
