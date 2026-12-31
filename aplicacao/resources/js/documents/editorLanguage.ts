import type { LanguageSupport } from '@codemirror/language'
import { readerLanguage } from './analysis/language.ts'

export function editorIndent(name: string, text: string) {
  const sample = text.slice(0, 8192).match(/^(?:\t| {2,8}(?=\S))/m)
  if (sample) return sample[0]
  return /^(?:java|php|python|rust)$/.test(readerLanguage(name) ?? '') ? '    ' : '  '
}

/** Cada gramática só é solicitada ao editar um arquivo do tipo correspondente. */
export async function editorLanguage(name: string): Promise<LanguageSupport | undefined> {
  const language = readerLanguage(name)
  switch (language) {
    case 'javascript': case 'typescript': case 'jsx': case 'tsx':
      return (await import('@codemirror/lang-javascript')).javascript({
        typescript: language === 'typescript' || language === 'tsx',
        jsx: language === 'jsx' || language === 'tsx',
      })
    case 'python': return (await import('@codemirror/lang-python')).python()
    case 'java': return (await import('@codemirror/lang-java')).java()
    case 'php': return (await import('@codemirror/lang-php')).php()
    case 'cpp': return (await import('@codemirror/lang-cpp')).cpp()
    case 'rust': return (await import('@codemirror/lang-rust')).rust()
    case 'html': case 'vue': return (await import('@codemirror/lang-html')).html()
    case 'svg': case 'xsd': case 'xml': return (await import('@codemirror/lang-xml')).xml()
    case 'json': case 'jsonl': return (await import('@codemirror/lang-json')).json()
    case 'css': return (await import('@codemirror/lang-css')).css()
    case 'yaml': return (await import('@codemirror/lang-yaml')).yaml()
    case 'markdown': {
      const { markdown, markdownLanguage } = await import('@codemirror/lang-markdown')
      return markdown({ base: markdownLanguage })
    }
  }
}
