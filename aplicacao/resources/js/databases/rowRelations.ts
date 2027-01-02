import type { DbFilter, DbRelation, DbRows, DbStructure, DbValue } from './objectTypes'

export type RowLink = {
  key: DbRelation; inverse: boolean; filters: DbFilter[]; unavailable?: string
}

export function valueText(cell: DbValue) {
  if (cell === null) return 'NULL'
  if (cell === '') return 'Vazio'
  if (typeof cell === 'string') return cell
  return cell.binary ? 'Binário · ' + cell.bytes + ' bytes' : (cell.value ?? '') + '…'
}

export function specialValue(cell: DbValue) {
  return cell === null || cell === '' || (typeof cell === 'object' && cell.binary)
}

/** Uma FK composta só autoriza a navegação quando a linha fornece todos os valores originais. */
export function rowLink(page: DbRows, row: number, key: DbRelation, inverse = false): RowLink {
  const filters: DbFilter[] = []
  const unavailable = (reason: string) => ({ key, inverse, filters: [], unavailable: reason })
  if (!key.schema || !key.table || !key.columns.length || key.columns.length !== key.references.length) {
    return unavailable('Referência incompleta ou indisponível.')
  }
  for (const [i, column] of key.columns.entries()) {
    const position = page.columns.findIndex(field => field.name === column)
    const value = page.rows[row][position]
    if (value === null) return unavailable(column + ' é NULL.')
    if (typeof value !== 'string') return unavailable('Valor de ' + column + ' incompleto, binário ou indisponível.')
    filters.push({ column: key.references[i], operator: 'eq', value })
  }
  return { key, inverse, filters }
}

export function linksForRow(page: DbRows, row: number, structure: DbStructure) {
  return [
    ...structure.foreignKeys.map(key => rowLink(page, row, key)),
    ...(structure.referencedBy ?? []).map(key => rowLink(page, row, key, true)),
  ]
}
