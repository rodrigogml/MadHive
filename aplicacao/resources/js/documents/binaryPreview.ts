export type HexContent = { kind: 'binary'; offset: number; size: number; limit: number; bytes: string; limited?: boolean }
type SchemaEntry = { type: 'index' | 'table' | 'trigger' | 'view'; name: string; owner: string; definition: string; truncated: boolean }
export type Catalog = { kind: 'sqlite'; offset: number; total: number; limit: number; entries: SchemaEntry[] }

const index = (value: number) => Number.isSafeInteger(value) && value >= 0

/** Uma resposta incompleta nunca deve parecer uma página válida, nem mesmo no fim do arquivo. */
export function parseBinary(data: unknown): HexContent | Catalog {
  const invalid = new Error('O conteúdo recebido não corresponde à página solicitada.')
  if (!data || typeof data !== 'object') throw invalid
  const page = data as HexContent | Catalog
  if (!index(page.offset) || !index(page.limit) || !page.limit) throw invalid
  const total = page.kind === 'binary' ? page.size : page.total
  if (!index(total) || (page.offset && page.offset >= total)) throw invalid
  const length = Math.min(page.limit, total - page.offset)
  if (page.kind === 'binary' && page.limit <= 4096 && typeof page.bytes === 'string'
    && page.bytes.length === 2 * length && /^[0-9a-f]*$/i.test(page.bytes)) return page
  if (page.kind === 'sqlite' && page.limit <= 50 && Array.isArray(page.entries) && page.entries.length === length
    && page.entries.every(item => ['table', 'index', 'trigger', 'view'].includes(item?.type)
      && typeof item.name === 'string' && typeof item.owner === 'string' && typeof item.definition === 'string'
      && typeof item.truncated === 'boolean')) return page
  throw invalid
}

export function bytePosition(input: string, size: number) {
  const trimmed = input.trim()
  const value = Number(trimmed)
  return /^(?:\d+|0x[0-9a-f]+)$/i.test(trimmed) && index(value) && value < size ? value : undefined
}

export function byteRows({ offset, bytes }: HexContent, width: 4 | 8 | 16 | 32) {
  const rows = []
  for (let i = 0; i < bytes.length; i += 2 * width) {
    const hex = bytes.slice(i, i + 2 * width).toUpperCase().match(/../g)!
    const ascii = hex.map(pair => {
      const code = Number.parseInt(pair, 16)
      return code >= 32 && code <= 126 ? String.fromCharCode(code) : '·'
    })
    const start = offset + i / 2
    rows.push({ start, label: start.toString(16).toUpperCase().padStart(8, '0'), hex, ascii })
  }
  return rows
}
