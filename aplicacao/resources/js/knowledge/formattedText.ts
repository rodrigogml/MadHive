import { Lexer, type Token, type Tokens } from 'marked'

export type Inline =
  | { kind: 'text' | 'literal' | 'code'; text: string }
  | { kind: 'strong' | 'em'; children: Inline[] }
  | { kind: 'link'; href: string; children: Inline[] }

export type TextMode = 'inline' | 'paragraphs' | 'blocks' | 'instruction'
type Block =
  | { kind: 'p'; content: Inline[] }
  | { kind: 'table'; header: Inline[][]; rows: Inline[][][] }
  | { kind: 'ol' | 'ul'; start?: number; items: Inline[][] }

function externalUrl(raw: string, href: string): string | undefined {
  if (!raw.startsWith('[') || !/^https?:\/\/[^/\\\s]/i.test(href) || /[\s\\]/.test(href)) return
  try {
    const url = new URL(href)
    if (!url.username && !url.password) return url.href
  } catch {
    // Endereços incompletos ficam legíveis como texto.
  }
}

// Só as construções autorizadas viram elementos da ficha. Nenhum HTML é gerado pelo lexer.
function inline(tokens: Token[]): Inline[] {
  return tokens.map((token): Inline => {
    switch (token.type) {
      case 'text': return { kind: 'text', text: token.text }
      case 'strong':
      case 'em': return { kind: token.type, children: inline(token.tokens ?? []) }
      case 'escape': return { kind: 'literal', text: token.text }
      case 'br': return { kind: 'literal', text: '\n' }
      case 'codespan': {
        if (!/[\r\n]/.test(token.raw)) return { kind: 'code', text: token.text }
        break
      }
      case 'link': {
        const href = externalUrl(token.raw, token.href)
        if (href && token.text.trim() && token.tokens) return { kind: 'link', href, children: inline(token.tokens) }
      }
    }
    return { kind: 'literal', text: token.raw }
  })
}

export function inlineText(text: string) {
  return inline(Lexer.lexInline(text, { gfm: false }))
}

export function plainText(text: string) {
  function flatten(parts: Inline[]): string {
    return parts.map(part => 'text' in part ? part.text : flatten(part.children)).join('')
  }
  return flatten(inlineText(text))
}

export function textBlocks(text: string, mode: Exclude<TextMode, 'inline'>): Block[] | undefined {
  if (mode === 'paragraphs') {
    return text.split(/\r?\n(?:[ \t]*\r?\n)+/).map(line => ({ kind: 'p', content: inlineText(line) }))
  }
  // Instruções sem tabela preservam a formatação em linha, inclusive as quebras de linha originais.
  const instruction = mode === 'instruction'
  if (instruction && !text.includes('|')) return
  const tokens = Lexer.lex(text, { gfm: instruction })
  if (instruction && !tokens.some(token => token.type === 'table')) return
  const blocks: Block[] = []
  for (const token of tokens) {
    if (token.type === 'space') continue
    if (token.type === 'paragraph') {
      blocks.push({ kind: 'p', content: inline(token.tokens ?? []) })
    } else if (instruction && token.type === 'table') {
      const cells = (row: Tokens.TableCell[]) => row.map(cell => inlineText(cell.text))
      blocks.push({ kind: 'table', header: cells(token.header), rows: token.rows.map(cells) })
    } else if (mode === 'blocks' && token.type === 'list' && token.items.every((item: Tokens.ListItem) =>
      item.tokens.length === 1 && ['text', 'paragraph'].includes(item.tokens[0].type))) {
      blocks.push({
        kind: token.ordered ? 'ol' : 'ul',
        start: token.ordered ? Number(token.start) : undefined,
        items: token.items.map((item: Tokens.ListItem) => inlineText(item.text.trimEnd())),
      })
    } else {
      blocks.push({ kind: 'p', content: [{ kind: 'literal', text: token.raw.trimEnd() }] })
    }
  }
  return blocks
}
