import { parser as css } from '@lezer/css'
import { parser as html } from '@lezer/html'
import { parser as xml } from '@lezer/xml'
import { parser as markdown, GFM } from '@lezer/markdown'
import { parser as yaml } from '@lezer/yaml'
import { classHighlighter, highlightTree } from '@lezer/highlight'
import { analyzeCode, codeParser } from './code.ts'
import { analyzeMarkup } from './markup.ts'
import { analyzeJson, analyzeTable } from './data.ts'
import { analyzeStyle, configStructure, yamlStructure } from './style.ts'
import type { Analysis, AnalyzedDocument, HighlightSpan } from './types'

/** Só o worker carrega as gramáticas. A interface recebe intervalos e texto, nunca código executável. */
function analyze(text: string, language: string): AnalyzedDocument {
  if (language === 'json' || language === 'jsonl') return analyzeJson(text, language === 'jsonl')
  if (['csv', 'tsv', 'psv'].includes(language)) {
    return { ...analyzeTable(text, language), highlights: [], formatted: false }
  }
  if (language === 'config') return { ...configStructure(text), edits: [], formatted: false }
  const isMarkup = ['html', 'xml', 'xsd', 'svg'].includes(language)
  const parser = language === 'html' || language === 'vue' ? html : isMarkup ? xml
    : language === 'markdown' ? markdown.configure(GFM) : language === 'css' ? css
    : language === 'yaml' ? yaml : codeParser(language)
  const tree = parser.parse(text)
  const highlights: HighlightSpan[] = []
  highlightTree(tree, classHighlighter, (from, to, style) => highlights.push({ from, to, style }))
  if (language === 'markdown' || language === 'yaml' || language === 'vue') {
    const blocks = language === 'yaml' ? yamlStructure(text, tree) : []
    return { blocks, edits: [], highlights, formatted: false }
  }
  try {
    const analysis: Analysis = isMarkup ? analyzeMarkup(text, language, tree)
      : language === 'css' ? analyzeStyle(text, tree) : analyzeCode(text, language, tree)
    return { ...analysis, highlights, formatted: !analysis.error }
  } catch (reason) {
    if (reason instanceof RangeError) throw reason
    return { blocks: [], edits: [], highlights, formatted: false,
      error: 'Não foi possível formatar a sintaxe com segurança. Exibindo o texto original.' }
  }
}

export function analyzeSource(text: string, language: string): AnalyzedDocument {
  try {
    const result = analyze(text, language)
    if (result.blocks.length > 4000 || result.highlights.length > 60_000 || result.edits.length > 60_000) throw new RangeError()
    return result
  } catch (reason) {
    const message = reason instanceof RangeError ? 'O arquivo excede os limites de complexidade.'
      : 'Não foi possível interpretar a sintaxe com segurança.'
    return { blocks: [], edits: [], highlights: [], formatted: false, error: message + ' Exibindo o texto original.' }
  }
}
