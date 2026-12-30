export const documentFormats = {
  text: { extensions: ['txt'], label: 'Texto' },
  markdown: { extensions: ['md', 'markdown'], label: 'Markdown' },
  pdf: { extensions: ['pdf'], label: 'PDF' },
}

export type DocumentFormat = keyof typeof documentFormats
export type DocumentTarget = { path: string; name: string; fragment?: string }

const extensions = new Map((Object.keys(documentFormats) as DocumentFormat[]).flatMap(kind =>
  documentFormats[kind].extensions.map(extension => [extension, kind] as const)))

/** A extensão oferece a abertura. O servidor verifica o conteúdo antes de entregá-lo. */
export function documentFormat(name: string) {
  const dot = name.lastIndexOf('.')
  return dot < 0 ? undefined : extensions.get(name.slice(dot + 1).toLowerCase())
}

/** Valida o texto por blocos, sem manter uma segunda versão do documento inteiro na memória. */
async function isUtf8Text(file: File, signal: AbortSignal) {
  try {
    const reader = file.stream().pipeThrough(new TextDecoderStream('utf-8', { fatal: true }), { signal }).getReader()
    while (true) {
      const { done, value } = await reader.read()
      if (done) return true
      if (value.includes('\0')) {
        await reader.cancel()
        return false
      }
    }
  } catch {
    return false
  }
}

/** Preserva os bytes e a ordem do lote. Só oferece a alternativa se todo Markdown for texto UTF-8. */
export async function withMarkdownAsText(files: File[], signal: AbortSignal): Promise<File[] | undefined> {
  const copies = files.slice()
  let changed = false
  for (const [index, file] of files.entries()) {
    if (documentFormat(file.name) !== 'markdown') continue
    if (!await isUtf8Text(file, signal)) return
    copies[index] = new File([file], file.name + '.txt', { type: 'text/plain', lastModified: file.lastModified })
    changed = true
  }
  return changed ? copies : undefined
}
