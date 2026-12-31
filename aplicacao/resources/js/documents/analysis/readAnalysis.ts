import { readerLanguage } from './language.ts'
import { createLayout, type Layout } from './layout.ts'
import type { AnalyzedDocument } from './types'
import type { DocumentContent } from '../documentsApi'

export type Reading = AnalyzedDocument & { layout?: Layout }
function fallback(error?: string): Reading {
  return { blocks: [], highlights: [], edits: [], formatted: false, error }
}

/** O limite também vale para a análise de uma única linha minificada. Nenhum trecho parcial é interpretado. */
export async function readAnalysis(name: string, content: DocumentContent, signal: AbortSignal): Promise<Reading> {
  const language = readerLanguage(name)
  if (!language || content.kind === 'pdf' || !content.text || signal.aborted) return fallback()
  if ((content.kind === 'text' && content.page) || content.text.length > 524_288) {
    return fallback(content.kind === 'markdown' ? undefined : 'Arquivo grande. Leitura em Raw sem formatação ou estrutura.')
  }
  const text = content.text
  let worker: Worker | undefined
  let timer: number | undefined
  let reading: Reading
  const listener = new AbortController()
  try {
    const result = await new Promise<AnalyzedDocument>((resolve, reject) => {
      worker = new Worker(new URL('./reader.worker.ts', import.meta.url), { type: 'module' })
      worker.onmessage = message => resolve(message.data)
      worker.onerror = event => { event.preventDefault(); reject() }
      timer = window.setTimeout(reject, 6000)
      signal.addEventListener('abort', reject, { signal: listener.signal })
      worker.postMessage({ text, language })
    })
    const layout = result.formatted ? createLayout(text, result.edits) : undefined
    reading = { ...result, layout }
  } catch {
    reading = fallback('Análise indisponível ou demorada. Exibindo o texto original.')
  } finally {
    listener.abort()
    clearTimeout(timer)
    worker?.terminate()
  }
  return reading
}
