import type { EditorDiff } from './editorDiff'

/**
 * Números negativos identificam remoções, positivos identificam adições. Sem seleção
 * explícita, transfere o trecho inteiro. Os recortes preservam os terminadores de cada versão.
 */
export function composeChange(diff: EditorDiff, before: string | null, after: string | null, chunk: number,
  selection: ReadonlySet<number>, reverse: boolean): string | null {
  const left = before ?? ''
  const right = after ?? ''
  const destination = reverse ? right : left
  const { a, b } = diff
  const pieces: string[] = []
  let start = 0
  for (let i = 0; i < diff.chunks.length; i++) {
    if (!selection.size && i !== chunk) continue
    const { fromA, toA, fromB, toB } = diff.chunks[i]
    pieces.push(destination.slice(start, reverse ? b[fromB] : a[fromA]))
    start = reverse ? b[toB] : a[toA]
    if (!selection.size) {
      pieces.push(reverse ? left.slice(a[fromA], a[toA]) : right.slice(b[fromB], b[toB]))
      break
    }
    // Pareia substituições como na revisão. Trocar a primeira de duas linhas
    // consecutivas não deve deslocá-la para depois da segunda.
    for (let j = fromA, k = fromB; j < toA || k < toB; j++, k++) {
      if (j < toA && selection.has(-j - 1) === reverse) pieces.push(left.slice(a[j], a[j + 1]))
      if (k < toB && selection.has(k + 1) !== reverse) pieces.push(right.slice(b[k], b[k + 1]))
    }
  }
  pieces.push(destination.slice(start))
  const text = pieces.join('')
  return text === '' && (reverse ? before : after) === null ? null : text
}

/** O textarea normaliza as quebras de linha. Recupera os separadores existentes até onde for possível. */
export function withOriginalEndings(original: string, edited: string) {
  const breaks = original.match(/\r\n?|\n/g) ?? []
  let index = 0
  return edited.replace(/\n/g, () => breaks[index++] ?? breaks[0] ?? '\n')
}
