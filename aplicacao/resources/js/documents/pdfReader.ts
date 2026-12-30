import { AnnotationEditorType, AnnotationMode, GlobalWorkerOptions, getDocument } from 'pdfjs-dist'
import workerUrl from 'pdfjs-dist/build/pdf.worker.mjs?worker&url'
import { EventBus, PDFViewer } from 'pdfjs-dist/web/pdf_viewer.mjs'

GlobalWorkerOptions.workerSrc = workerUrl

// O Vite altera os nomes na publicação. O PDF só pode solicitar recursos do próprio pacote.
const assets = import.meta.glob<string>([
  '/node_modules/pdfjs-dist/cmaps/*.bcmap',
  '/node_modules/pdfjs-dist/standard_fonts/*.{pfb,ttf}',
  '/node_modules/pdfjs-dist/wasm/{jbig2,openjpeg}.wasm',
], { eager: true, query: '?url&no-inline', import: 'default' })
const urls = new Map(Object.entries(assets).map(([path, url]) => [path.slice(path.lastIndexOf('/') + 1), url]))

class PdfAssets {
  async fetch({ filename }: { filename: string }) {
    const url = urls.get(filename)
    if (!url) throw new Error('Recurso de PDF desconhecido.')
    const response = await fetch(url)
    if (!response.ok) throw new Error('Recurso de PDF indisponível.')
    return new Uint8Array(await response.arrayBuffer())
  }
}

/** O worker assume a propriedade da cópia. Os bytes recebidos continuam disponíveis na janela. */
export function openPdf(data: Uint8Array) {
  return getDocument({ data: data.slice(), enableXfa: false, BinaryDataFactory: PdfAssets })
}

/** A fila do PDF.js prioriza as páginas à vista e mantém um cache limitado de páginas próximas. */
export function createPdfViewer(container: HTMLDivElement, signal: AbortSignal) {
  const eventBus = new EventBus()
  const options = {
    container, eventBus, abortSignal: signal,
    annotationMode: AnnotationMode.DISABLE, annotationEditorMode: AnnotationEditorType.DISABLE,
    enableAutoLinking: false, enablePermissions: true, enableSelectionRendering: false,
    maxCanvasPixels: 8 * 1024 * 1024,
  }
  const viewer = new PDFViewer(options)
  signal.addEventListener('abort', () => {
    viewer.setDocument(null)
    void viewer.l10n?.destroy()
  }, { once: true })
  return { viewer, eventBus }
}
