type Page = { offset: number; total: number; limit: number }
type Entry = { name: string; directory: boolean; encrypted: boolean; size: number; packed: number }
type SheetRow = { number: number; cells: string[] }

export type PackageContent = Page & (
  | { kind: 'archive'; entries: Entry[] }
  | { kind: 'spreadsheet'; sheets: string[]; sheet: number; rows: SheetRow[]; columns: string[] }
)

function index(value: unknown): value is number {
  return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0
}

function strings(value: unknown): value is string[] {
  return Array.isArray(value) && value.length <= 256 && value.every(item => typeof item === 'string')
}

/** Confere a página inteira antes de substituir a aba ou o trecho em exibição. */
export function parsePackage(data: unknown): PackageContent {
  const invalid = new Error('Os dados recebidos não correspondem ao conteúdo do pacote.')
  if (!data || typeof data !== 'object') throw invalid
  const page = data as PackageContent
  if (!index(page.offset) || !index(page.limit) || !index(page.total) || !page.limit || page.limit > 100
    || (page.offset && page.offset >= page.total)) throw invalid
  const length = Math.min(page.limit, page.total - page.offset)
  if (page.kind === 'archive' && Array.isArray(page.entries) && page.entries.length === length &&
    page.entries.every(item => typeof item?.name === 'string' && index(item.size) && index(item.packed)
      && typeof item.encrypted === 'boolean' && typeof item.directory === 'boolean')) return page
  if (page.kind === 'spreadsheet' && strings(page.sheets) && index(page.sheet) && page.sheet < page.sheets.length
    && strings(page.columns) && page.columns.every(name => /^[A-Z]{1,3}$/.test(name))
    && Array.isArray(page.rows) && page.rows.length === length && page.rows.every(row =>
      index(row?.number) && row.number > 0 && strings(row.cells) && row.cells.length === page.columns.length)) return page
  throw invalid
}
