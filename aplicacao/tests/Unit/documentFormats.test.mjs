import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import registry from '../../resources/document-formats.json' with { type: 'json' }
import { documentFormat, withMarkdownAsText } from '../../resources/js/documents/documentFormats.ts'
import { useDocumentWindows } from '../../resources/js/documents/useDocumentWindows.ts'

test('o leitor reconhece os nomes convencionais, os padrões compostos e a extensão final sem distinguir a caixa', () => {
  for (const name of ['pdf', 'texto.', 'foto.png', 'documento.docx', 'README.md.exe', 'nota.txt ', 'x.constructor']) {
    assert.equal(documentFormat(name), undefined)
  }
  assert.equal(documentFormat('versão.1.Pdf'), 'pdf')
  assert.equal(documentFormat('README.MD'), 'markdown')
  assert.equal(documentFormat('guia.Markdown'), 'markdown')
  for (const name of [
    'Ação.TXT', 'requirements.txt', 'Dockerfile', 'Dockerfile.dev', 'Makefile', '.gitignore', 'LICENSE',
    'login.BLADE.PHP', 'projeto.d.ts', 'build.js.map', 'app.LOG', 'app.log.3', 'api.tsx', 'origem.html',
    'ícone.svg', 'dados.csv', 'projeto.xsd', 'module.rs', '.editorconfig',
  ]) assert.equal(documentFormat(name), 'text', name)
})

test('o registro cobre as etapas de texto do inventário e recusa os sufixos restritos mesmo por pedido explícito', () => {
  const inventory = readFileSync(new URL('../../docs/documentos/inventario-extensoes.csv', import.meta.url), 'utf8')
  for (const row of inventory.split(/\r?\n/)) {
    const suffix = row.split(',', 1)[0]
    const name = 'Exemplo' + suffix
    if (/,S(?:2|3|4–5) · Texto,/.test(row)) {
      assert.equal(documentFormat(name), suffix === '.mdown' ? 'markdown' : 'text', name)
    } else if (row.includes(',Restrito,')) {
      assert.equal(documentFormat(name, true), undefined, name)
    }
  }
})

test('a abertura manual inclui apenas os desconhecidos sem restrição, com ou sem extensão', () => {
  for (const name of ['anotações', 'exemplo.xyz', 'dockerfile.dev.local', '.avulso', 'logs.log.teste']) {
    assert.equal(documentFormat(name), undefined, name)
    assert.equal(documentFormat(name, true), 'text', name)
  }
  assert.equal(documentFormat('manual.pdf', true), undefined)
  for (const name of [
    null, undefined, '', '.', '..', '.env', '.ENV.example', '.env.local.json', 'chave.key.txt', 'id_rsa',
    'id_ed25519.pub', 'credentials.json', '.netrc', '.git-credentials.txt', 'cofre.kdbx', 'credencial.p12',
    'Dockerfile.zip', 'programa.exe', 'imagem.png', 'foto.jpg', 'notas.txt.gz', 'origem.sqlite',
    'tokens', 'tokens.json', 'tokens.css.bak', 'tokens.css.txt',
  ]) {
    assert.equal(documentFormat(name), undefined, String(name))
    assert.equal(documentFormat(name, true), undefined, String(name))
  }
})

test('as regras de leitura automática, segredos e binários não se sobrepõem', () => {
  for (const name of registry.names) assert.equal(documentFormat(name), 'text', name)
  for (const format of ['text', 'pdf', 'markdown']) {
    for (const ext of registry[format]) assert.equal(documentFormat('arquivo.' + ext), format, ext)
  }
  for (const ext of [...registry.blockedExtensions, ...registry.binary]) {
    assert.equal(documentFormat('arquivo.' + ext, true), undefined, ext)
  }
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

test('a abertura manual conserva a opção ao reativar o documento e não afeta os outros arquivos', () => {
  const { register, documents } = useDocumentWindows()
  const target = { path: 'docs', name: 'anotações', asText: true }
  const manual = register('mh', target, 'text')
  const automatic = register('mh', { path: 'docs', name: 'log.txt' }, 'text')
  assert.equal(register('mh', target, 'text'), manual)
  assert.equal(documents.get(manual).asText, true)
  assert.equal(documents.get(automatic).asText, undefined)
})
