import { databaseRequest, profilePath, readCatalog, type DbSchema } from './databaseApi'
import { diagramKey, qualified, type DiagramTable, type DiagramLayout } from './diagram/model'

export type Identity = Pick<DiagramTable, 'schema' | 'name'>
export type Scope = 'selection' | 'schema' | 'neighbors'
export type Observation = { items: DiagramTable[]; version: string; warnings: string[] }
export type Snapshot = Observation & {
  name: string; scope: Scope; schema: string; selection: Identity[]; observedAt: string
  origin: { name: string; host: string; port: number; engine: string }
}
export type DiagramView = { id: string; name: string; created_at: string }
export type Restore = { snapshot: Snapshot; current: Observation; layout: DiagramLayout }

export const identity = ({ schema, name }: Identity) => ({ schema, name })
export function metadata<T>(target: DbSchema, operation: 'snapshot' | 'restore' | 'views' | 'forget' | 'export',
  data: object, signal: AbortSignal) {
  return databaseRequest<T>(profilePath(target.id) + '/' + operation, 'POST',
    { ...data, schema: target.schema, projectId: target.projectId, revision: target.revision }, signal)
}

export function neighbors(table: DiagramTable, visible: Identity[]) {
  const included = new Set(visible.map(diagramKey))
  const result = new Map<string, Identity>()
  for (const { schema, table: name } of [...table.foreignKeys, ...table.referencedBy]) {
    const key = diagramKey({ schema, name })
    if (!included.has(key)) result.set(key, { schema, name })
  }
  return [...result.values()]
}

/** Sem seleção explícita, percorre as páginas do esquema em ordem. Não lê linhas de dados. */
export async function inspect(target: DbSchema, selection: Identity[] | undefined, signal: AbortSignal): Promise<Observation> {
  const items = new Map<string, DiagramTable>()
  const warnings = new Set<string>()
  let version = ''
  async function page(schema: string, objects?: string[], offset = 0) {
    signal.throwIfAborted()
    const result = await readCatalog<Observation & { nextOffset: number | null }>(target,
      'diagram', { schema, objects, offset, limit: 100 }, signal)
    result.items.forEach(table => items.set(diagramKey(table), table))
    result.warnings.forEach(w => warnings.add(w))
    version = result.version
    return result.nextOffset
  }
  if (!selection) {
    let offset: number | null = 0
    do {
      offset = await page(target.schema, undefined, offset)
    } while (offset !== null && offset < 1000)
    if (offset !== null) warnings.add('Recorte limitado aos primeiros 1.000 objetos. Use a seleção para inspecionar outros.')
  } else {
    const groups = new Map<string, Set<string>>()
    for (const { name, schema } of selection) {
      if (!groups.has(schema)) groups.set(schema, new Set())
      groups.get(schema)!.add(name)
    }
    for (const [schema, names] of groups) {
      const list = [...names]
      for (let i = 0; i < list.length; i += 100) await page(schema, list.slice(i, i + 100))
    }
  }
  return { items: [...items.values()], version, warnings: [...warnings] }
}

/** Não deduz remoção de um objeto que a leitura atual deixou de mostrar. */
export function differences(snapshot: Snapshot, current: DiagramTable[]) {
  const changes: string[] = []
  const previous = new Map(snapshot.items.map(t => [diagramKey(t), t]))
  const seen = new Set(current.map(diagramKey))
  for (const item of snapshot.selection) {
    if (!seen.has(diagramKey(item))) changes.push(qualified(item) + ' · fora do recorte ou sem visibilidade')
  }
  for (const table of current) {
    const before = previous.get(diagramKey(table))
    const name = qualified(table)
    if (!before) {
      changes.push(name + ' · novo no recorte')
      continue
    }
    if (before.type !== table.type) changes.push(name + ' · tipo de objeto alterado')
    function compare(label: string, old: { name: string }[], fresh: { name: string }[]) {
      const a = new Map(old.map(item => [item.name, JSON.stringify(item)]))
      for (const field of fresh) {
        if (!a.has(field.name)) changes.push(name + ' · ' + label + ' nova · ' + field.name)
        else if (a.get(field.name) !== JSON.stringify(field)) changes.push(name + ' · ' + label + ' alterada · ' + field.name)
        a.delete(field.name)
      }
      a.forEach((_, key) => changes.push(name + ' · ' + label + ' ausente nesta leitura · ' + key))
    }
    compare('coluna', before.columns, table.columns)
    compare('definição de índice', before.indexes, table.indexes)
    compare('chave estrangeira', before.foreignKeys, table.foreignKeys)
    if (JSON.stringify(before.referencedBy) !== JSON.stringify(table.referencedBy)) changes.push(name + ' · referências recebidas alteradas')
  }
  return changes
}
