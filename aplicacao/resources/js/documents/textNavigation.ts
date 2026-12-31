import type { TextContent, TextPage, TextRequest } from './documentsApi'

export type TextSection = TextContent & { page: TextPage; firstLine?: number; edges?: [TextSection, TextSection] }
export type ReadSection = (options: TextRequest) => Promise<TextSection>
export type SectionMove = 'start' | 'previous' | 'next' | 'end'

/** Busca literal. Os índices apontam para a fonte, antes da conversão de CRLF para exibição. */
export function textMatches(text: string, term: string) {
  if (!term || term.length > text.length) return []
  const query = new RegExp(term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'giu')
  const matches: number[] = []
  let match
  while ((match = query.exec(text))) matches.push(match.index)
  return matches
}

function breaks(text: string) {
  let count = 0
  const separator = /\r\n?|\n/g
  while (separator.test(text)) count++
  return count
}

/** O fim do trecho pode estar no meio de uma linha, mas nunca no meio de um CRLF. */
export async function moveSection(from: TextSection, move: SectionMove, read: ReadSection) {
  const { start, end, size, version } = from.page
  const bounds = move === 'next' ? { offset: end } : move === 'previous' ? { before: start }
    : move === 'end' ? { before: size } : { offset: 0 }
  const part = await read({ ...bounds, version })
  const page = part.page
  if (page.version !== version || page.size !== size ||
    (bounds.offset !== undefined ? page.start !== bounds.offset : page.end !== bounds.before)) {
    throw new Error('O arquivo mudou. Atualize para retomar a leitura.')
  }
  if (page.start === 0) part.firstLine = 1
  else if (from.firstLine && move === 'next') part.firstLine = from.firstLine + breaks(from.text)
  else if (from.firstLine && move === 'previous') part.firstLine = from.firstLine - breaks(part.text)
  return part
}

/** A linha solicitada é absoluta, inclusive depois de um salto direto ao fim do arquivo. */
export async function findLine(from: TextSection, line: number, read: ReadSection) {
  // A primeira linha de um trecho pode ser a continuação da anterior.
  let part = from.firstLine && (!from.page.start || from.firstLine < line) ? from : await moveSection(from, 'start', read)
  for (;;) {
    const local = line - part.firstLine! + 1
    const last = breaks(part.text) + (/[\r\n]$/.test(part.text) ? 0 : 1)
    if (local > 0 && local <= last) return { part, local }
    if (part.page.end >= part.page.size) return
    part = await moveSection(part, 'next', read)
  }
}

/** Em uma ocorrência cortada, exibe os dois trechos vizinhos juntos, sem acumular páginas anteriores. */
export async function findInSections(from: TextSection, term: string, reverse: boolean, read: ReadSection) {
  if (!term) return
  let current = from.edges?.[reverse ? 0 : 1] ?? from
  while (reverse ? current.page.start > 0 : current.page.end < current.page.size) {
    const next = await moveSection(current, reverse ? 'previous' : 'next', read)
    const [left, right] = reverse ? [next, current] : [current, next]
    const boundary = left.text.length
    const overlap = term.length - 1
    const seam = left.text.slice(Math.max(0, boundary - overlap)) + right.text.slice(0, overlap)
    const across = textMatches(seam, term).length > 0
    if (across) {
      const part: TextSection = {
        ...left, text: left.text + right.text,
        page: { ...left.page, end: right.page.end }, edges: [left, right],
      }
      const starts = textMatches(part.text, term)
      const index = reverse ? starts.filter(i => i < boundary).length - 1 : starts.findIndex(i => i + term.length > boundary)
      if (index !== -1) return { part, index }
    }
    const matches = textMatches(next.text, term)
    if (matches.length) return { part: next, index: reverse ? matches.length - 1 : 0 }
    current = next
  }
}
