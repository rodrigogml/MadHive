import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import registry from '../../resources/document-formats.json' with { type: 'json' }
import { analyzeTable } from '../../resources/js/documents/analysis/data.ts'
import { documentFormat, withMarkdownAsText } from '../../resources/js/documents/documentFormats.ts'
import { useDocumentWindows } from '../../resources/js/documents/useDocumentWindows.ts'

test('o leitor reconhece os nomes convencionais, os padrões compostos e a extensão final sem distinguir a caixa', () => {
  for (const name of ['texto.', 'nota.txt ', 'x.constructor']) {
    assert.equal(documentFormat(name), undefined)
  }
  assert.equal(documentFormat('versão.1.Pdf'), 'pdf')
  assert.equal(documentFormat('README.MD'), 'markdown')
  assert.equal(documentFormat('guia.Markdown'), 'markdown')
  for (const name of [
    'Ação.TXT', 'requirements.txt', 'Dockerfile', 'Dockerfile.dev', 'Makefile', '.gitignore', 'LICENSE',
    'login.BLADE.PHP', 'projeto.d.ts', 'build.js.map', 'app.LOG', 'app.log.11', 'api.tsx', 'origem.html',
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

function rows(file) {
  const csv = readFileSync(new URL('../../docs/documentos/' + file, import.meta.url), 'utf8')
  const [header, ...data] = analyzeTable(csv, 'csv').table
  return data.map(values => Object.fromEntries(header.map((column, i) => [column, values[i]])))
}

test('os 57 sufixos de texto da auditoria abrem diretamente, inclusive em maiúsculas', () => {
  const texts = rows('lacunas-de-leitura.csv').filter(row => row.Diagnóstico === 'Manual · texto provável')
  assert.equal(texts.length, 57)
  for (const { Extensão: suffix } of texts) {
    const name = 'Exemplo' + suffix.toUpperCase()
    assert.equal(documentFormat(name), 'text', name)
    assert.equal(documentFormat('chave.pem' + suffix), undefined, suffix)
  }
})

test('a cobertura concilia o inventário inteiro e garante uma rota de leitura para cada grupo elegível', () => {
  const inventory = rows('inventario-extensoes.csv')
  const report = rows('cobertura-extensoes.csv')
  const bySuffix = new Map(report.map(row => [row.Extensão, row]))
  assert.equal(inventory.length, 420)
  assert.equal(bySuffix.size, report.length)
  for (const { Extensão: suffix, Arquivos: total } of inventory) {
    const item = bySuffix.get(suffix)
    assert.equal(item?.Base, total, suffix)
    const eligible = ['Específico', 'Texto', 'Parcial', 'Hexadecimal', 'Vazio']
    const sum = columns => columns.reduce((count, key) => count + Number(item[key]), 0)
    const groups = [...eligible, 'Restrito', 'Precaução', 'Nome inválido', 'Erro']
    assert.equal(sum(groups), Number(item.Atual), suffix)
    assert.equal(sum(groups.map(key => key + ' fora')), Number(item['Fora dos filtros']), suffix)
    if (sum(eligible)) {
      assert.ok(Number(item.Amostras) > 0, suffix)
      assert.doesNotMatch(item['Resultado PHP'], /Falha/, suffix)
    }
    if (suffix === '(ponto final)' || suffix.startsWith('[')) continue
    const name = suffix === '(sem extensão)' ? 'Exemplo' : 'Exemplo' + suffix
    const blocked = registry.blockedExtensions.includes(suffix.slice(1))
    assert.equal(!!documentFormat(name), !blocked, suffix)
    assert.equal(documentFormat(name, false, true), blocked ? undefined : 'binary', suffix)
    if (Number(item.Específico)) {
      assert.ok(['markdown', 'pdf', 'archive', 'spreadsheet', 'image', 'media', 'font', 'sqlite'].includes(documentFormat(name)), suffix)
    }
  }
})

test('o detector cobre os 82 sufixos da auditoria e preserva opções manuais e bloqueios', () => {
  const audited = rows('lacunas-de-leitura.csv')
  const mixed = audited.filter(row => row.Diagnóstico === 'Manual · texto e hexadecimal estimados')
  const bytes = audited.filter(row => row.Diagnóstico === 'Manual · só hexadecimal estimado')
  assert.equal(mixed.length, 7)
  assert.equal(bytes.length, 70)
  const remaining = audited.filter(row => row['Abertura por sufixo'] === 'Manual'
    && ['Só vazios no censo anterior', 'Sem teste por precaução'].includes(row.Diagnóstico))
  assert.equal(remaining.length, 5)
  const automatic = [...mixed, ...bytes, ...remaining]
  assert.deepEqual([...registry.auto].sort(), automatic.map(row => row.Extensão.slice(1)).sort())
  for (const { Extensão: suffix } of automatic) {
    const name = 'amostra' + suffix.toUpperCase()
    assert.equal(documentFormat(name), 'auto', name)
    assert.equal(documentFormat(name, true), 'text', name)
    assert.equal(documentFormat(name, false, true), 'binary', name)
    assert.equal(documentFormat('chave.pem' + suffix), undefined, suffix)
  }
  assert.equal(documentFormat('.phpunit.result.cache'), 'text')
  assert.equal(documentFormat('config.worktree'), 'auto')
  assert.equal(documentFormat('dados.db-journal'), 'binary')
})

test('nomes sem extensão entram na detecção após os nomes convencionais e as restrições', () => {
  for (const name of ['pdf', 'anotações', 'Relatório de visitas', '.avulso', 'd96aab5bfbe7']) {
    assert.equal(documentFormat(name), 'auto', name)
    assert.equal(documentFormat(name, true), 'text', name)
    assert.equal(documentFormat(name, false, true), 'binary', name)
  }
  assert.equal(documentFormat('README'), 'text')
  assert.equal(documentFormat('.gitignore'), 'text')
  assert.equal(documentFormat('.oculto.PDF'), 'pdf')
})

test('a abertura manual continua disponível para extensões desconhecidas sem restrição', () => {
  for (const name of [
    'exemplo.xyz', 'dockerfile.dev.xyz', '.avulso.xyz', 'logs.log.teste', 'amostra.6', 'x.uniqueid47', 'config.worktree.xyz',
  ]) {
    assert.equal(documentFormat(name), undefined, name)
    assert.equal(documentFormat(name, true), 'text', name)
    assert.equal(documentFormat(name, false, true), 'binary', name)
  }
  assert.equal(documentFormat('manual.pdf', true), undefined)
  for (const name of [
    null, undefined, '', '.', '..', '.env', '.ENV.example', '.env.local.json', 'chave.key.txt', 'id_rsa',
    'id_ed25519.pub', 'credentials.json', '.netrc', '.git-credentials.txt', 'cofre.kdbx', 'credencial.p12',
    'tokens', 'tokens.json', 'tokens.css.bak', 'tokens.css.txt',
  ]) {
    assert.equal(documentFormat(name), undefined, String(name))
    assert.equal(documentFormat(name, true), undefined, String(name))
    assert.equal(documentFormat(name, false, true), undefined, String(name))
  }
})

test('as regras de leitura automática, segredos e binários não se sobrepõem', () => {
  for (const name of registry.names) assert.equal(documentFormat(name), 'text', name)
  for (const format of ['text', 'pdf', 'markdown', 'image', 'media', 'font', 'sqlite', 'spreadsheet', 'archive', 'binary']) {
    for (const ext of registry[format]) assert.equal(documentFormat('arquivo.' + ext), format, ext)
  }
  for (const ext of [...registry.blockedExtensions, ...registry.binary, ...registry.image, ...registry.media,
    ...registry.font, ...registry.archive, ...registry.spreadsheet, ...registry.sqlite]) {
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
  assert.equal(register('mh', { ...target, asText: undefined, asHex: true }, 'binary'), manual)
  assert.equal(documents.get(manual).format, 'binary')
  assert.equal(documents.get(manual).asText, undefined)
})
