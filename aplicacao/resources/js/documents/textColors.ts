import type { HighlightSpan, Span } from './analysis/types.ts'
import { firstIndex } from './textPositions.ts'

// Apenas as categorias do leitor viram nomes no registro de destaques compartilhado pela aba.
const palette = new Map<string, string>()
for (const [color, names] of Object.entries({
  purple: ['keyword', 'operator', 'emphasis', 'meta', 'macroName'],
  green: ['string', 'inserted', 'url'],
  accent: ['number', 'atom', 'bool', 'literal', 'string2', 'variableName2'],
  blue: ['typeName', 'namespace', 'className', 'labelName', 'propertyName', 'definition', 'heading', 'strong', 'link'],
  muted: ['comment'],
  red: ['deleted', 'invalid'],
  sub: ['punctuation'],
})) {
  for (const name of names) palette.set('tok-' + name, 'document-syntax-' + color)
}

/** Recorta os tokens ordenados do Lezer às colunas visíveis, inclusive dentro de um literal longo. */
export function colorSpans(tokens: readonly HighlightSpan[], from: number, to: number) {
  const spans: (Span & { color: string })[] = []
  const start = firstIndex(0, tokens.length, i => tokens[i].to > from)
  for (let i = start; i < tokens.length && tokens[i].from < to; i++) {
    const token = tokens[i]
    const color = token.style.split(' ').map(style => palette.get(style)).find(Boolean)
    if (color) spans.push({ color, from: Math.max(token.from, from), to: Math.min(token.to, to) })
  }
  return spans
}
