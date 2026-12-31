import registry from '../../document-formats.json' with { type: 'json' }

export const documentFormats = {
  text: { extensions: registry.text, label: 'Texto' },
  markdown: { extensions: registry.markdown, label: 'Markdown' },
  pdf: { extensions: registry.pdf, label: 'PDF' },
}

export type DocumentFormat = keyof typeof documentFormats
export type DocumentTarget = { path: string; name: string; fragment?: string; asText?: boolean }

const extensions = new Map((Object.keys(documentFormats) as DocumentFormat[]).flatMap(kind =>
  documentFormats[kind].extensions.map(extension => [extension, kind] as const)))
const textNames = new Set(registry.names)
const binary = new Set(registry.binary)
const blockedNames = new Set(registry.blockedNames)
const blockedCopies = registry.blockedNames.map(name => name + '.')
const blockedExtensions = new Set(registry.blockedExtensions)

/**
 * Só o comando explícito permite solicitar texto desconhecido. Nomes sensíveis, inclusive
 * cópias como chave.pem.txt, ficam fora das duas opções. O servidor revalida o acesso e os bytes.
 */
export function documentFormat(name: string | null | undefined, asText = false): DocumentFormat | undefined {
  if (!name || name === '.' || name === '..') return
  const file = name.toLowerCase()
  if (blockedNames.has(file) || registry.blockedPrefixes.some(prefix => file.startsWith(prefix))) return
  const suffixes = file.split('.').slice(1)
  if (suffixes.some(part => blockedExtensions.has(part))) return
  const extension = suffixes.at(-1) ?? ''
  if (binary.has(extension)) return
  if (textNames.has(file)) return 'text'
  if (blockedCopies.some(prefix => file.startsWith(prefix))) return
  const format = extensions.get(extension)
  if (asText && format === 'pdf') return
  if (format) return format
  if (asText || /^dockerfile\.[^.]+$/.test(file) || /\.log\.\d+$/.test(file)) return 'text'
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
