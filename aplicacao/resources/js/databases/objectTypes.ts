export type DbColumn = { name: string; type: string; binary: boolean }

/** Nos dois sentidos da relação, columns pertence ao objeto aberto. */
export type DbRelation = {
  name: string; columns: string[]; schema: string; table: string; references: string[]
  onUpdate: string; onDelete: string
}

export type DbExtras = {
  sections: { title: string; columns: string[]; rows: (string | null)[][]; partial: boolean }[]
  warnings: string[]
}

export type DbStructure = {
  type: 'table' | 'view'
  engine: string | null
  comment: string
  columns: (DbColumn & {
    nullable: boolean; default: string | null; comment: string; extra: string; ordinal: number
    generation: string | null; collation: string | null
  })[]
  indexes: {
    name: string; primary: boolean; unique: boolean; type: string; columns: string[]; visible: boolean | null; simple?: boolean
    parts: { name: string | null; expression: string | null; prefix: number | null; dir: 'asc' | 'desc' | null }[]
  }[]
  foreignKeys: DbRelation[]
  referencedBy: DbRelation[]
  warnings: string[]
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
