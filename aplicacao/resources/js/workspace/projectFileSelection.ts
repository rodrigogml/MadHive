import type { FileEntry, FileResult } from './projectFilesApi'

type Location = Pick<FileEntry, 'name' | 'path'>

export function entryKey({ path, name }: Location) {
  return path ? path + '/' + name : name
}

export function selectedFolder(path: string, keys: Set<string>) {
  while (path && !keys.has(path)) path = path.slice(0, Math.max(0, path.lastIndexOf('/')))
  return path
}

/** Em buscas recursivas, a operação na pasta já inclui seus descendentes. */
export function topLevelEntries(entries: FileEntry[]) {
  const folders = new Set(entries.filter(entry => entry.type === 'directory').map(entryKey))
  return entries.filter(entry => !selectedFolder(entry.path, folders))
}

export function selectionInput(items: Location[]) {
  const path = items[0].path
  return items.every(item => item.path === path)
    ? { path, items: items.map(item => item.name) }
    : { entries: items.map(({ path, name }) => ({ path, name })) }
}

const sizes = ['B', 'KiB', 'MiB', 'GiB', 'TiB']
const amount = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 })
const date = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' })

export function fileSize(bytes: number) {
  let unit = 0
  while (bytes >= 1024 && unit < sizes.length - 1) {
    bytes /= 1024
    unit++
  }
  return amount.format(bytes) + ' ' + sizes[unit]
}

export function modifiedDate(time: number | null) {
  return time == null ? 'Data indisponível' : date.format(time * 1000)
}

/** Cada linha representa um resultado confirmado, mesmo quando a conexão se interrompe no meio do lote. */
export async function readOperationStream(body: ReadableStream<Uint8Array>, onResult: (item: FileResult) => void) {
  const reader = body.getReader()
  const decoder = new TextDecoder()
  let pending = ''
  try {
    while (true) {
      const { done, value } = await reader.read()
      if (done) break
      const lines = (pending + decoder.decode(value, { stream: true })).split('\n')
      pending = lines.pop()!
      for (const line of lines) if (line.trim()) onResult(JSON.parse(line))
    }
    pending += decoder.decode()
    if (pending.trim()) onResult(JSON.parse(pending))
  } finally {
    reader.releaseLock()
  }
}
