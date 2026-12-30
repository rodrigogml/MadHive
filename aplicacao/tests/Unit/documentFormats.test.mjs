import assert from 'node:assert/strict'
import test from 'node:test'
import { documentFormat, withMarkdownAsText } from '../../resources/js/documents/documentFormats.ts'
import { useDocumentWindows } from '../../resources/js/documents/useDocumentWindows.ts'

test('o leitor usa apenas a extensão final, sem diferenciar maiúsculas e minúsculas', () => {
  for (const name of ['', 'pdf', 'texto.', 'foto.png', 'documento.docx', 'README.md.exe', 'nota.txt ', 'x.constructor']) {
    assert.equal(documentFormat(name), undefined)
  }
  assert.equal(documentFormat('versão.1.Pdf'), 'pdf')
  assert.equal(documentFormat('Ação.TXT'), 'text')
  assert.equal(documentFormat('README.MD'), 'markdown')
  assert.equal(documentFormat('guia.Markdown'), 'markdown')
  assert.equal(documentFormat('requirements.txt'), 'text')
})

test('a cópia TXT preserva bytes, nomes de origem e ordem dos demais arquivos', async () => {
  const markdown = new File(['\uFEFF# Ação\r\n🐝'], 'notas.MD', { type: 'text/markdown', lastModified: 123 })
  const text = new File(['outras notas'], 'notas.txt', { type: 'text/plain' })
  const empty = new File([], 'vazio.Markdown')
  const files = [markdown, text, empty]
  const copies = await withMarkdownAsText(files, new AbortController().signal)
  assert.deepEqual(copies.map(file => file.name), ['notas.MD.txt', 'notas.txt', 'vazio.Markdown.txt'])
  assert.equal(copies[0].type, 'text/plain')
  assert.equal(copies[0].lastModified, 123)
  assert.deepEqual(await copies[0].bytes(), await markdown.bytes())
  assert.equal(copies[1], text)
  assert.equal(copies[2].size, 0)
  assert.equal(files[0], markdown)
  assert.equal(markdown.name, 'notas.MD')
  assert.equal(markdown.type, 'text/markdown')
})

test('não oferece TXT sem Markdown, com dados inválidos ou após o cancelamento', async () => {
  const signal = new AbortController().signal
  const valid = new File(['# Teste'], 'guia.md')
  assert.equal(await withMarkdownAsText([], signal), undefined)
  assert.equal(await withMarkdownAsText([new File(['texto'], 'nota.md.exe')], signal), undefined)
  for (const invalid of ['a\0b', Uint8Array.of(0x80), Uint8Array.of(0xc3)]) {
    const binary = new File([invalid], 'binário.md', { type: 'text/plain' })
    assert.equal(await withMarkdownAsText([valid, binary], signal), undefined)
  }
  assert.equal(await withMarkdownAsText([valid], AbortSignal.abort()), undefined)
})

test('reativar usa a mesma instância e somente um novo vínculo pede outra rolagem', () => {
  const { register, documents } = useDocumentWindows()
  const file = { path: 'docs', name: 'Guia de uso #1.md' }
  const original = register('mh', file, 'markdown')
  assert.match(original, /^document-\d+$/)
  const target = { ...file, fragment: 'introdução' }
  assert.equal(register('mh', target, 'markdown'), original)
  const first = documents.get(original)
  assert.equal(first.heading.fragment, 'introdução')
  assert.equal(register('mh', file, 'markdown'), original)
  assert.equal(documents.get(original), first)
  assert.equal(register('mh', target, 'markdown'), original)
  assert.notEqual(documents.get(original).heading, first.heading)
  assert.equal(documents.size, 1)
  assert.notEqual(register('mh', { ...file, path: '' }, 'markdown'), original)
  assert.notEqual(register('mh', { ...file, name: 'Outro.txt' }, 'text'), original)
  assert.notEqual(register('segundo', file, 'markdown'), original)
  assert.equal(documents.size, 4)
  documents.delete(original)
  assert.notEqual(register('mh', file, 'markdown'), original)
})
