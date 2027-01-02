import { diagramKey, keyLabels, targetKey, type DiagramLayout, type DiagramTable, type Position, type Relation } from './model'

export const width = 260
export const header = 46
export const line = 26
const gap = 124
const spacing = 56

export function cardsFor(tables: DiagramTable[], fields: DiagramLayout['fields']) {
  const ids = new Set(tables.map(diagramKey))
  return tables.map(table => {
    const labels = keyLabels(table)
    const neighbors = new Set([...table.foreignKeys, ...table.referencedBy].map(targetKey))
    const references = new Set(table.referencedBy.flatMap(fk => fk.columns))
    const rows = fields === 'none' ? [] : table.columns.flatMap(({ name, type, nullable }) => {
      const keys = labels(name)
      if (fields === 'keys' && !keys.length && !references.has(name)) return []
      return [{ name, type, nullable, keys }]
    })
    return {
      table, key: diagramKey(table), labels, rows, height: header + line * rows.length + (rows.length ? 10 : 2),
      // Reabrir campos depois de reorganizar não deve sobrepor a fileira seguinte.
      expandedHeight: header + line * table.columns.length + 10,
      neighbors: [...neighbors].filter(id => ids.has(id)),
      outside: [...neighbors].filter(id => !ids.has(id)).length,
    }
  })
}
export type Card = ReturnType<typeof cardsFor>[number]
export type Node = Card & Position

// Percorre vizinhos antes de iniciar outro grupo. O caminho alterna o sentido das fileiras
// para preservar a proximidade inclusive ao passar da última coluna para a linha seguinte.
function connected(cards: Card[]) {
  const catalog = new Map(cards.map(card => [card.key, card]))
  const queue: Card[] = []
  let index = 0
  for (const first of [...cards].sort((a, b) => a.neighbors.length - b.neighbors.length
    || a.table.foreignKeys.length - b.table.foreignKeys.length)) {
    if (!catalog.delete(first.key)) continue
    queue.push(first)
    while (index < queue.length) {
      for (const id of queue[index++].neighbors) {
        const next = catalog.get(id)
        if (next) {
          queue.push(next)
          catalog.delete(id)
        }
      }
    }
  }
  return queue
}

export function arrange(cards: Card[], existing: Position[], reset = false): Position[] {
  const previous = new Map(existing.map(place => [diagramKey(place), place]))
  const saved = new Map<string, Position>()
  const occupied: { x: number; y: number; height: number }[] = []
  for (const card of cards) {
    const place = previous.get(card.key)
    if (place && (!reset || place.pinned)) {
      saved.set(card.key, place)
      occupied.push({ x: place.x, y: place.y, height: card.expandedHeight })
    }
  }
  const columns = Math.max(2, Math.round(Math.sqrt(cards.length * 0.75)))
  const pending = connected(cards).filter(card => !saved.has(card.key))
  let y = 0
  let index = 0
  for (let row = 0; index < pending.length; row++) {
    let height = 0
    for (let i = 0; i < columns && index < pending.length; i++) {
      const x = (row % 2 ? columns - 1 - i : i) * (width + gap)
      const card = pending[index]
      if (occupied.some(box => Math.abs(box.x - x) < width + 24 && y + card.expandedHeight + 16 > box.y
        && y < box.y + box.height + 16)) continue
      saved.set(card.key, { schema: card.table.schema, name: card.table.name, x, y, pinned: false })
      height = Math.max(height, card.expandedHeight)
      index++
    }
    y += height + spacing
  }
  return cards.map(card => saved.get(card.key)!)
}

function port(node: Node, field: string) {
  const row = node.rows.findIndex(item => item.name === field)
  return node.y + (row < 0 ? header / 2 : header + 5 + (row + .5) * line)
}

/** Um único traçado por FK, inclusive em chaves compostas. Os pares completos aparecem na ficha. */
export function connectors(edges: Relation[], nodes: Node[]) {
  const catalog = new Map(nodes.map(node => [node.key, node]))
  const lanes = new Map<string, number>()
  return edges.map(edge => {
    const source = catalog.get(diagramKey(edge.from))!
    const target = catalog.get(diagramKey(edge.to))!
    const beside = Math.abs(source.x - target.x) >= width + 84
    const fromSide = source.x > target.x && beside ? -1 : 1
    const toSide = beside ? -fromSide : 1
    const x1 = source.x + (fromSide === 1 ? width : 0)
    const x2 = target.x + (toSide === 1 ? width : 0)
    const y1 = port(source, edge.fk.columns[0])
    let y2 = port(target, edge.fk.references[0])
    if (y1 === y2 && !beside) y2 += 16
    const pair = JSON.stringify([source.key, target.key])
    const lane = lanes.get(pair) ?? 0
    lanes.set(pair, lane + 1)
    const mid = beside ? (x1 + x2) / 2 + (lane % 4) * 5 : Math.max(x1, x2) + 48 + (lane % 4) * 6
    // Enlaces distantes usam o corredor entre fileiras em vez de cruzar uma tabela intermediária.
    const far = beside && Math.abs(x1 - x2) >= width + gap
    const aisle = Math.min(source.y, target.y) - 20 - (lane % 4) * 4
    const path = far
      ? ['M', x1, y1, 'H', x1 + 52 * fromSide, 'V', aisle, 'H', x2 + 52 * toSide, 'V', y2, 'H', x2]
      : ['M', x1, y1, 'H', mid, 'V', y2, 'H', x2]
    return {
      edge, path: path.join(' '),
      ends: [
        { x: x1 + 23 * fromSide, y: y1, count: edge.fromCount },
        { x: x2 + 23 * toSide, y: y2, count: edge.toCount },
      ],
      left: Math.min(x1, x2) - gap, right: Math.max(x1, x2) + gap,
      top: far ? aisle : Math.min(y1, y2), bottom: Math.max(y1, y2),
    }
  })
}
