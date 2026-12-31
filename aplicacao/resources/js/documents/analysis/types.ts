/** Coordenadas UTF-16 na fonte original. Todos os intervalos têm fim exclusivo. */
export type Span = { from: number; to: number }
export type LayoutEdit = Span & { insert: string }
export type HighlightSpan = Span & { style: string }
export type OutlineItem = Span & {
  label: string
  kind: string
  foldFrom?: number
  foldTo?: number
  anchor?: string
}
export type Analysis = {
  blocks: OutlineItem[]
  edits: LayoutEdit[]
  error?: string
  preview?: string
  table?: string[][]
}
export type Fold = Span & { id: number; label: string; start: number }
export type DocumentMode = 'raw' | 'formatted' | 'preview'
export type AnalyzedDocument = Analysis & { highlights: HighlightSpan[]; formatted: boolean }
