import type { SyntaxNode } from '@lezer/common'
import { parser } from '@lezer/xml'

const shapes = new Set('g defs path rect circle ellipse line polyline polygon text tspan linearGradient radialGradient stop'.split(' '))
const dimensions = new Set(('x y x1 y1 x2 y2 rx ry cx cy r fx fy dx dy width height offset opacity fill-opacity '
  + 'stroke-width stroke-opacity stroke-dasharray stroke-dashoffset stroke-miterlimit font-size stop-opacity pathLength').split(' '))
const keywords = new Set('fill-rule stroke-linecap stroke-linejoin text-anchor font-weight font-style gradientUnits spreadMethod'.split(' '))
const paints = new Set(['fill', 'stroke', 'stop-color'])

/** Aceita apenas propriedades de desenho. Não repassa CSS ao navegador nem resolve endereços. */
function allowed(name: string, value: string) {
  if (paints.has(name)) {
    return /^(?:#[a-f\d]{3,8}|[a-z]+|(?:rgb|hsl)a?\([\d.,% /+-]+\)|url\(#[\w.-]+\))$/i.test(value)
  }
  if (dimensions.has(name)) return /^[-+.,\d eE%]+(?:px)?$/.test(value)
  if (keywords.has(name)) return /^[\w-]+$/.test(value)
  if (name === 'id') return /^[\w.-]+$/.test(value)
  if (name === 'd') return /^[MmZzLlHhVvCcSsQqTtAaEe0-9., +\-]+$/.test(value)
  if (name === 'points' || name === 'viewBox') return /^[-+.,\d eE]+$/.test(value)
  if (name === 'transform' || name === 'gradientTransform') return /^[a-zA-Z\d .,()+\-]+$/.test(value)
  return false
}

/**
 * Reconstrói só geometria, texto e gradientes depois da análise XML. O original nunca entra no DOM.
 * Ignora scripts, animações, imagens, folhas de estilo e referências reutilizáveis, inclusive ciclos de use.
 */
export function staticSvg(text: string) {
  if (text.length > 512 * 1024 || /<!DOCTYPE|<!ENTITY/i.test(text)) return
  const root = parser.parse(text).topNode.getChild('Element')
  if (!root) return
  const read = (node: SyntaxNode) => text.slice(node.from, node.to)
  const parts: string[] = []

  function draw(node: SyntaxNode, depth: number) {
    const open = node.firstChild
    const tag = open?.getChild('TagName')
    if (!open || !tag || depth > 100) return
    const name = read(tag) === 'a' ? 'g' : read(tag)
    if (depth ? !shapes.has(name) : name !== 'svg') return
    const attrs = new Map<string, string>()
    function add(key: string, raw: string) {
      const value = raw.trim().replace(/\s+/g, ' ')
      if (allowed(key, value)) attrs.set(key, value)
    }
    for (const attr of open.getChildren('Attribute')) {
      const key = read(attr.firstChild!)
      const value = read(attr.lastChild!).slice(1, -1)
      if (key === 'style') {
        for (const rule of value.split(';')) {
          const [property, val] = rule.split(':')
          if (val && (paints.has(property.trim()) || dimensions.has(property.trim()) || keywords.has(property.trim()))) {
            add(property.trim(), val)
          }
        }
      } else add(key, value)
    }
    if (!depth) {
      const view = attrs.get('viewBox')?.split(/[ ,]+/).map(Number)
      const length = (key: string, fallback: number) => {
        const value = attrs.get(key)
        return value && !value.endsWith('%') ? Number(value.replace(/px$/, '')) : fallback
      }
      const width = length('width', view?.[2] ?? 300)
      const height = length('height', view?.[3] ?? 150)
      if (!(width > 0 && height > 0 && Math.max(width, height) <= 16384 && width * height <= 24_000_000)) return
      attrs.set('width', String(width))
      attrs.set('height', String(height))
      attrs.set('xmlns', 'http://www.w3.org/2000/svg')
    }
    parts.push('<', name)
    for (const [key, value] of attrs) parts.push(' ', key, '="', value, '"')
    parts.push('>')
    for (let child = open.nextSibling; child; child = child.nextSibling) {
      if (child.name === 'Element') draw(child, depth + 1)
      else if (name === 'text' || name === 'tspan') {
        if (child.name === 'Text') parts.push(read(child).replaceAll('&', '&amp;').replaceAll('<', '&lt;'))
        if (child.name === 'EntityReference' && /^&(amp|gt|lt|quot|apos);$/.test(read(child))) parts.push(read(child))
      }
    }
    parts.push('</', name, '>')
  }

  draw(root, 0)
  return parts.length ? parts.join('') : undefined
}
