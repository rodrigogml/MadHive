/** Primeiro índice que atende ao critério crescente no intervalo [start, end). */
export function firstIndex(start: number, end: number, accepts: (index: number) => boolean) {
  while (start < end) {
    const middle = Math.floor((start + end) / 2)
    if (accepts(middle)) end = middle
    else start = middle + 1
  }
  return start
}

/**
 * Mantém as posições UTF-16 da origem e do texto exibido. O navegador precisa de LF para
 * apresentar CR isolado como quebra. Cada CRLF ocupa uma única posição na apresentação.
 */
export function textPositions(original: string) {
  const text = original.replace(/\r\n?/g, '\n')
  const pairs = new Uint32Array(original.length - text.length)
  let pair = 0
  for (let i = original.indexOf('\r\n'); i !== -1; i = original.indexOf('\r\n', i + 2)) pairs[pair++] = i

  // O terminador final pertence à última linha. Não acrescenta outra linha numerada.
  let count = text.length ? 1 : 0
  for (let i = 0; i + 1 < text.length; i++) if (text[i] === '\n') count++
  const lines = new Uint32Array(count)
  let line = 1
  for (let i = 0; i + 1 < text.length; i++) if (text[i] === '\n') lines[line++] = i + 1

  function originalOffset(offset: number) {
    return offset + firstIndex(0, pairs.length, i => pairs[i] - i >= offset)
  }

  // Uma busca só por CR ou LF também deve realçar a quebra inteira de um par.
  function displayOffset(offset: number, end = false) {
    return offset - firstIndex(0, pairs.length, i => pairs[i] >= offset - (end ? 1 : 0))
  }

  function markAt(offset: number) {
    switch (text[offset]) {
      case ' ': return 'SPACE'
      case '\t': return 'TAB'
      case '\u00a0': return 'NBSP'
      case '\u200b': return 'ZWSP'
      case '\n': {
        const pos = originalOffset(offset)
        if (original[pos] === '\n') return 'LF'
        return original[pos + 1] === '\n' ? 'CRLF' : 'CR'
      }
    }
  }

  return { text, lines, originalOffset, displayOffset, markAt }
}

/** Nós curtos tornam o custo de medir um caractere independente do tamanho da linha. */
export function textChunks(text: string) {
  const starts: number[] = []
  for (let start = 0; start < text.length;) {
    starts.push(start)
    start += 1024
    if (text.charCodeAt(start) >= 0xdc00 && text.charCodeAt(start) <= 0xdfff) start++
  }
  return starts
}
