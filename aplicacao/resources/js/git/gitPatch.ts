export type PatchHunk = { id: number; title: string; body: string }
export type PatchFile = { path: string; header: string; hunks: PatchHunk[] }

/** Mantém a grafia e as quebras do patch. Apenas o servidor decide se pode ser aplicado. */
export function splitPatch(text: string): PatchFile[] {
  let id = 0
  return text.split(/(?=^diff --git )/m).map(section => {
    const [header, ...parts] = section.split(/(?=^@@ )/m)
    const path = /^\+\+\+ b\/([^\t\n]+)/m.exec(header)?.[1] ?? /^--- a\/([^\t\n]+)/m.exec(header)?.[1]
    if (!path || !parts.length) throw new Error('Selecione um patch unificado de texto com caminhos a/ e b/.')
    const hunks = parts.map(body => {
      const range = /^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/.exec(body)
      if (!range || ++id > 2000) throw new Error('Confira os trechos do patch. O limite é de 2.000 trechos.')
      const title = 'L' + range[1] + ' → L' + range[3] + ' · −' + (body.match(/^-/gm)?.length ?? 0)
        + ' +' + (body.match(/^\+/gm)?.length ?? 0)
      return { id, body, title }
    })
    return { path, header, hunks }
  })
}

/** A seleção parcial deixa de representar os blobs inteiros identificados pelo cabeçalho index. */
export function selectedPatch(files: PatchFile[], selected: ReadonlySet<number>) {
  return files.map(({ header, hunks }) => {
    const kept = hunks.filter(hunk => selected.has(hunk.id))
    if (!kept.length) return ''
    const prefix = kept.length === hunks.length ? header : header.replace(/^index [^\n]+\n/m, '')
    return prefix + kept.map(hunk => hunk.body).join('')
  }).join('')
}

/** Um único trecho, sem cabeçalhos nem preenchimento de linhas que o patch não transporta. */
export function hunkSides(hunk: PatchHunk) {
  const before: string[] = []
  const after: string[] = []
  let previous = ''
  for (const line of hunk.body.split(/(?<=\n)/).slice(1)) {
    if (line.startsWith('\\ ')) {
      if (previous !== '+' && before.length) before[before.length - 1] = before.at(-1)!.replace(/\n$/, '')
      if (previous !== '-' && after.length) after[after.length - 1] = after.at(-1)!.replace(/\n$/, '')
      continue
    }
    previous = line[0]
    if (previous === '-' || previous === ' ') before.push(line.slice(1))
    if (previous === '+' || previous === ' ') after.push(line.slice(1))
  }
  return { before: before.join(''), after: after.join('') }
}
