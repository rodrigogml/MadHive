import { scanMatches, type SearchOptions, type SearchRange, type SearchResult } from './editorSearchScan.ts'

export { scanMatches, type SearchMatch, type SearchOptions, type SearchRange, type SearchResult } from './editorSearchScan.ts'

/** Interrompe regex demoradas sem bloquear a edição nem devolver um lote parcial. */
export async function searchDocument(
  text: string, options: SearchOptions, ranges?: SearchRange[], replacement?: string, signal?: AbortSignal,
): Promise<SearchResult> {
  if (signal?.aborted || !options.term) return { matches: [] }
  if (!options.regex) return scanMatches(text, options, ranges, replacement)
  let worker: Worker | undefined
  let timer: ReturnType<typeof setTimeout> | undefined
  let result: SearchResult
  const events = new AbortController()
  try {
    result = await new Promise<SearchResult>((resolve, reject) => {
      worker = new Worker(new URL('./editorSearch.worker.ts', import.meta.url), { type: 'module' })
      worker.onmessage = event => resolve(event.data)
      worker.onerror = event => { event.preventDefault(); reject() }
      timer = setTimeout(() => resolve({ matches: [], error: 'Busca demorada. Simplifique a expressão regular.' }), 2000)
      signal?.addEventListener('abort', () => resolve({ matches: [] }), { signal: events.signal })
      // A seleção e as opções podem vir de referências reativas que o navegador não consegue clonar.
      const scope = ranges?.map(({ from, to }) => ({ from, to }))
      worker.postMessage([text, { ...options }, scope, replacement] satisfies Parameters<typeof scanMatches>)
    })
  } catch {
    result = { matches: [], error: 'Busca por expressão regular indisponível.' }
  } finally {
    events.abort()
    clearTimeout(timer)
    worker?.terminate()
  }
  return result
}
