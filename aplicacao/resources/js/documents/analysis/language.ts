const languages = new Map<string, string>()
for (const [language, extensions] of Object.entries({
  javascript: 'js mjs cjs', typescript: 'ts mts cts', jsx: 'jsx', tsx: 'tsx',
  python: 'py pyw pyi', java: 'java', php: 'php phtml', cpp: 'c h cc hh cpp hpp cxx hxx', rust: 'rs',
  html: 'htm html', xml: 'xml xsl xslt xhtml wsdl xaml rss atom', svg: 'svg', xsd: 'xsd',
  json: 'json geojson ipynb map webmanifest', jsonl: 'jsonl ndjson',
  markdown: 'md markdown mdown', css: 'css', yaml: 'yaml yml', config: 'toml ini cfg properties',
  vue: 'vue', csv: 'csv', tsv: 'tsv', psv: 'psv',
})) for (const extension of extensions.split(' ')) languages.set(extension, language)

export function readerLanguage(name: string) {
  const file = name.toLowerCase()
  if (!file.includes('.')) return
  if (file.endsWith('.blade.php')) return 'vue'
  if (file === 'composer.lock') return 'json'
  return languages.get(file.slice(file.lastIndexOf('.') + 1))
}
