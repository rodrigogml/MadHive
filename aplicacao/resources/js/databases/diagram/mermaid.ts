import { diagramKey, keyLabels, qualified, relations, type DiagramTable } from './model'

// Nomes do banco são dados. Não aceitar diretivas, marcas HTML, quebras de linha ou escapes Mermaid.
const label = (text: string) => text.replace(/[^\p{L}\p{M}\p{N}_. -]/gu, '_')
const token = (name: string, prefix: string) => /^[a-z][a-z0-9_]*$/i.test(name)
  && !/^(?:class|classdef|style|direction|end|erDiagram|PK|FK|UK|one|only|many|to|or|zero)$/i.test(name)
  ? name : prefix + name.replace(/[^a-z0-9_]/gi, '_')

/** O Mermaid ER não representa cardinalidade desconhecida. Guardar essas ligações em comentários. */
export function exportMermaid(tables: DiagramTable[]): string {
  const ids = new Map(tables.map((table, i) => [diagramKey(table), 'T' + (i + 1)]))
  const lines = ['erDiagram']
  for (const table of tables) {
    const keys = keyLabels(table)
    const name = ids.get(diagramKey(table)) + '["' + label(qualified(table)) + '"]'
    if (!table.columns.length) {
      lines.push('    ' + name)
      continue
    }
    lines.push('    ' + name + ' {')
    const used = new Set<string>()
    table.columns.forEach((field, i) => {
      const type = token(field.type.split(/[^a-z0-9_]/i, 1)[0], 'sql_')
      let key = token(field.name, 'c' + (i + 1) + '_')
      while (used.has(key)) key += '_'
      used.add(key)
      lines.push('        ' + [type, key, keys(field.name).join(', '),
        key === field.name ? '' : '"' + label(field.name) + '"'].filter(Boolean).join(' '))
    })
    lines.push('    }')
  }
  for (const { from, to, fk, fromCount, toCount } of relations(tables)) {
    const child = ids.get(diagramKey(from))
    const parent = ids.get(diagramKey(to))
    const pairs = fk.columns.map((name, i) => label(name) + ' para ' + label(fk.references[i] ?? '')).join(', ')
    const caption = '"' + label(fk.name) + ' (' + pairs + ')"'
    if (toCount === '?' || fromCount === '?') {
      lines.push('    %% Cardinalidade incompleta ' + child + ' para ' + parent + ' ' + caption)
      continue
    }
    const identifying = from.indexes.some(index => index.primary && fk.columns.every(name => index.columns.includes(name)))
    const edge = (fromCount === '0..1' ? '|o' : '}o') + (identifying ? '--' : '..') + (toCount === '1' ? '||' : 'o|')
    lines.push('    ' + child + ' ' + edge + ' ' + parent + ' : ' + caption)
  }
  return lines.join('\n') + '\n'
}
