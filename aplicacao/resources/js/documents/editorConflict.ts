export type ConflictSide = {
  label: string; hash?: string; mode?: string; text: string | null; notice?: string; size?: number
}
export type ConflictDetail = {
  path: string; operation: string | null; review: string; kind: string; editable: boolean; canUseDisk: boolean
  ours: ConflictSide; base: ConflictSide; theirs: ConflictSide; result: ConflictSide
}
export type ConflictChoice = 'ours' | 'theirs' | 'disk' | 'text' | 'delete'
export type ConflictSession = ConflictDetail & {
  root: string
  apply(choice: ConflictChoice, text?: string, mode?: string): Promise<string>
}
export type ConflictBlock = { from: number; to: number; ours: string; base?: string; theirs: string }

/** Aceita os estilos merge, diff3 e zdiff3. Cada trecho inclui os separadores até o fim da última linha. */
export function conflictBlocks(text: string) {
  const blocks: ConflictBlock[] = []
  const markers = /^(<{7,}|>{7,}|\|{7,}|={7,})(?:[ \t][^\r\n]*)?(?:\r\n?|\n|$)/gm
  let start: { from: number; first: number; width: number } | undefined
  let base: { from: number; first: number } | undefined
  let split: { from: number; first: number } | undefined
  let malformed = false
  for (const marker of text.matchAll(markers)) {
    const symbol = marker[1][0]
    const width = marker[1].length
    const from = marker.index, first = from + marker[0].length
    if (symbol === '<') {
      if (start) malformed = true
      start = { from, first, width }
      split = base = undefined
      continue
    }
    if (!start || width !== start.width) {
      // Um sublinhado com sinais de igualdade também é válido em Markdown.
      if (symbol !== '=') malformed = true
      continue
    }
    if (symbol === '|' && !base && !split) base = { from, first }
    else if (symbol === '=' && !split) split = { from, first }
    else if (symbol === '>' && split) {
      blocks.push({
        from: start.from, to: first,
        ours: text.slice(start.first, base?.from ?? split.from),
        base: base && text.slice(base.first, split.from),
        theirs: text.slice(split.first, from),
      })
      start = split = base = undefined
    } else malformed = true
  }
  return { blocks, malformed: malformed || !!start }
}

/** O textarea conta apenas LF. Recorta linhas completas da origem sem perder os terminadores mistos. */
export function conflictLines(text: string, start: number, end: number) {
  if (start >= end) return ''
  let offset = 0, raw = 0, from = 0
  for (const match of text.matchAll(/\r\n?|\n/g)) {
    const next = match.index + match[0].length
    offset += match.index - raw + 1
    if (offset <= start) from = next
    if (offset >= end) return text.slice(from, next)
    raw = next
  }
  return text.slice(from)
}
