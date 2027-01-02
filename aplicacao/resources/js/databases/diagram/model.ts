import type { DbStructure } from '../objectTypes'

type Identity = { schema: string; name: string }
type Constraint = DbStructure['foreignKeys'][number]
export type DiagramTable = Identity & Pick<DbStructure, 'type' | 'columns' | 'indexes' | 'foreignKeys'> & {
  referencedBy: Constraint[]
}
export type Position = Identity & { x: number; y: number; pinned: boolean }
export type DiagramLayout = {
  positions?: Position[]
  fields?: 'all' | 'keys' | 'none'
  zoom?: number
}
export type Relation = {
  id: string; from: DiagramTable; to: DiagramTable; fk: Constraint
  fromCount: '0..1' | '0..N' | '?'
  toCount: '1' | '0..1' | '?'
}

export const diagramKey = ({ schema, name }: Identity) => JSON.stringify([schema, name])
export const qualified = ({ schema, name }: Identity) => schema + '.' + name
export const targetKey = (fk: Constraint) => diagramKey({ schema: fk.schema, name: fk.table })

// Um índice único pode ser subconjunto da FK. O inverso, um índice mais amplo, não prova unicidade.
function unique(table: DiagramTable, names: string[]) {
  return table.indexes.some(index => (index.primary || index.unique) && index.simple !== false
    && index.columns.length && index.columns.every(name => names.includes(name)))
}

/** Cada restrição sai de uma única tabela. O índice inverso serve para expandir o recorte. */
export function relations(tables: DiagramTable[]): Relation[] {
  const catalog = new Map(tables.map(table => [diagramKey(table), table]))
  const result: Relation[] = []
  for (const from of tables) {
    const fields = new Map(from.columns.map(column => [column.name, column]))
    for (const fk of from.foreignKeys) {
      const to = catalog.get(targetKey(fk))
      if (!to) continue
      const complete = fk.columns.length > 0 && fk.columns.length === fk.references.length
        && fk.columns.every(name => fields.has(name))
        && fk.references.every(name => to.columns.some(column => column.name === name))
      const optional = fk.columns.some(name => fields.get(name)?.nullable)
      result.push({
        id: JSON.stringify([from.schema, from.name, fk.name]), from, to, fk,
        fromCount: !complete ? '?' : unique(from, fk.columns) ? '0..1' : '0..N',
        toCount: !complete || !unique(to, fk.references) ? '?' : optional ? '0..1' : '1',
      })
    }
  }
  return result
}

/** PK e UK assinalam participação, inclusive em chaves compostas. */
export function keyLabels(table: DiagramTable) {
  const indexes = table.indexes.filter(index => index.simple !== false)
  const primary = new Set(indexes.filter(index => index.primary).flatMap(index => index.columns))
  const unique = new Set(indexes.filter(index => index.unique && !index.primary).flatMap(index => index.columns))
  const foreign = new Set(table.foreignKeys.flatMap(fk => fk.columns))
  return (name: string) => [
    ...(primary.has(name) ? ['PK'] : []),
    ...(foreign.has(name) ? ['FK'] : []),
    ...(unique.has(name) ? ['UK'] : []),
  ]
}
