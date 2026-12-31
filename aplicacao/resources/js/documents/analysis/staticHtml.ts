import { ErrorCodes, html, parse, type DefaultTreeAdapterTypes } from 'parse5'

const allowed = new Set(('main section article aside nav header footer address h1 h2 h3 h4 h5 h6 '
  + 'div p span hr br pre code blockquote figure figcaption b i u s strong em del ins mark small sub sup '
  + 'abbr cite q kbd samp var time bdi bdo ruby rt rp wbr ol ul li dl dt dd '
  + 'table caption colgroup col thead tbody tfoot tr td th').split(' '))
const empty = new Set(['br', 'hr', 'wbr', 'col'])
const replacements = new Map([
  ['html', 'div'], ['body', 'div'], ['details', 'div'], ['summary', 'strong'],
  ['a', 'span'], ['img', 'span'], ['picture', 'span'],
])

function escape(value: string) {
  return value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
}

/** Reconstrói uma página estática. Nenhum atributo ou trecho de HTML da fonte é interpolado. */
export function staticHtml(source: string) {
  const doc = parse(source, {
    sourceCodeLocationInfo: true,
    onParseError(error) {
      if (error.code !== ErrorCodes.missingDoctype) throw new Error('HTML inválido.')
    },
  })
  function render(node: DefaultTreeAdapterTypes.ChildNode, depth: number): string {
    if (depth > 110) throw new Error('HTML muito profundo.')
    if ('value' in node) return escape(node.value)
    if (!('tagName' in node) || node.namespaceURI !== html.NS.HTML) return ''
    const tag = replacements.get(node.tagName) ?? node.tagName
    if (!allowed.has(tag)) return ''
    const offset = node.sourceCodeLocation?.startTag?.startOffset
    const target = offset === undefined ? '' : ` id="source-${offset}" tabindex="-1"`
    const open = `<${tag}${target}>`
    if (empty.has(tag)) return open
    const body = node.tagName === 'img' ? escape(node.attrs.find(attr => attr.name === 'alt')?.value ?? '')
      : node.childNodes.map(child => render(child, depth + 1)).join('')
    return open + body + `</${tag}>`
  }
  return doc.childNodes.map(child => render(child, 0)).join('')
}
