type DbColumn = { name: string; type: string; binary: boolean }

export type DbStructure = {
  type: 'table' | 'view'
  engine: string | null
  comment: string
  columns: (DbColumn & {
    nullable: boolean; default: string | null; comment: string; extra: string; ordinal: number
  })[]
  indexes: { name: string; primary: boolean; unique: boolean; type: string; columns: string[] }[]
  foreignKeys: {
    name: string; columns: string[]; schema: string; table: string; references: string[]
    onUpdate: string; onDelete: string
  }[]
  ddl: string | null
}

export type DbFilter = {
  column: string
  operator: 'eq' | 'contains' | 'null' | 'notNull' | 'lt' | 'gt'
  value?: string
}
export type DbOrder = { sort: string; dir: 'asc' | 'desc' }
export type DbValue = string | null | { truncated: true; value: string | null; bytes: number; binary: boolean }
export type DbRows = {
  columns: DbColumn[]
  rows: DbValue[][]
  stable: boolean
  limited: boolean
  nextCursor: string | null
}
