import assert from 'node:assert/strict'
import test from 'node:test'
import { readFileSync } from 'node:fs'
import { groupIcons, scopes } from '../../resources/js/iconography/catalog.ts'
import { fileIconId } from '../../resources/js/iconography/fileTypes.ts'
import { documentFormat } from '../../resources/js/documents/documentFormats.ts'

const icons = JSON.parse(readFileSync(new URL('../../../definitions/iconography/icons.json', import.meta.url), 'utf8'))

test('os identificadores de ação são únicos e as fichas documentam os contextos de uso', () => {
  assert.ok(icons.length)
  assert.equal(new Set(icons.map(icon => icon.id)).size, icons.length)
  for (const icon of icons) {
    assert.match(icon.id, /^[a-z]+(?:-[a-z]+)*$/)
    assert.ok(Object.hasOwn(scopes, icon.scope))
    if (icon.identity) {
      assert.equal(icon.scope, 'madhive')
      assert.equal(icon.title, icon.category)
    }
    for (const key of ['title', 'symbol', 'category', 'use', 'avoid']) assert.ok(icon[key].trim(), icon.id + '.' + key)
    assert.ok(icon.examples.length && icon.examples.every(example => example.trim()), icon.id)
    if (icon.category === 'Tipos de arquivo') {
      assert.equal(icon.scope, 'general')
      assert.equal(icon.tone, undefined, icon.id)
      assert.ok(Array.isArray(icon.patterns), icon.id)
    } else if (icon.tone) assert.equal(icon.tone, 'danger')
  }
  assert.equal(icons.find(icon => icon.id === 'delete').tone, 'danger')
})

test('Uso geral respeita a ordem das funções e só apresenta significados reutilizáveis', () => {
  assert.equal(groupIcons([], 'general', '', '').size, 0)
  const general = icons.filter(icon => icon.scope === 'general')
  const results = groupIcons(icons, 'general', '', '  ')
  assert.deepEqual([...results.keys()], [...new Set(general.map(icon => icon.category))])
  for (const [category, entries] of results) {
    assert.deepEqual(entries, general.filter(icon => icon.category === category))
  }
  assert.deepEqual(results.get('Janelas e painéis').map(icon => icon.id),
    ['switch-windows', 'minimize', 'close', 'dock-left', 'dock-right'])
})

test('cada módulo tem uma identidade e os seus usos internos ficam separados', () => {
  const modules = icons.filter(icon => icon.scope === 'madhive')
  const groups = groupIcons(icons, 'madhive', '', '')
  assert.deepEqual(groups.get('Identidades dos módulos'), modules.filter(icon => icon.identity))
  assert.equal([...groups.values()].flat().length, modules.length)
  for (const category of new Set(modules.map(icon => icon.category))) {
    const results = groupIcons(icons, 'madhive', category, '')
    assert.equal(results.get('Identidade do módulo').length, 1)
    assert.deepEqual([...results.values()].flat(), modules.filter(icon => icon.category === category))
  }
})

test('um mesmo SVG pode representar conceitos distintos sem contaminar a pesquisa', () => {
  const matches = (scope, symbol) => [...groupIcons(icons, scope, '', symbol).values()].flat().map(icon => icon.id)
  assert.deepEqual(matches('general', 'Terminal'), ['platform-terminal', 'shell-script'])
  assert.deepEqual(matches('general', 'SquareTerminal'), ['shell-script'])
  assert.deepEqual(matches('madhive', 'Terminal'), ['executor'])
  assert.deepEqual(matches('general', 'executor'), [])
  assert.deepEqual(matches('madhive', 'terminal linux'), [])
  assert.deepEqual(matches('general', 'Monitor'), ['system', 'platform-desktop'])
  assert.deepEqual(matches('madhive', 'FolderTree'), ['project-files', 'dimension'])
  assert.deepEqual(matches('madhive', 'DefinitionCardIcon'), ['definition-cards', 'definition-entry', 'view-definition'])
})

test('enviar mensagem e entrar na pasta têm símbolos próprios em vez de setas genéricas', () => {
  const symbols = new Map(icons.map(icon => [icon.id, icon.symbol]))
  assert.equal(symbols.get('send'), 'Send')
  assert.equal(symbols.get('enter-folder'), 'FolderEnterIcon')
})

test('o caderno com a abelha identifica a janela do MadEditor e mantém o ícone da aba pelo tipo de arquivo', () => {
  const matches = groupIcons(icons, 'madhive', 'MadEditor', 'caderno abelha')
  const [editor] = matches.get('Identidade do módulo')
  assert.equal(editor.id, 'mad-editor')
  assert.equal(editor.symbol, 'MadEditorIcon')
  assert.equal(groupIcons(icons, 'general', '', editor.symbol).size, 0)
  assert.equal(fileIconId('mad-editor.svg'), 'svg-image')
})

test('Novo arquivo e Salvar como têm símbolos próprios e buscas distintas na categoria Ações', () => {
  const search = query => groupIcons(icons, 'general', 'Ações', query).get('Ações').map(({ id, symbol }) => [id, symbol])
  assert.deepEqual(search('novo arquivo'), [['new-document', 'FilePlus2']])
  assert.deepEqual(search('salvar como'), [['save-document-as', 'SavePlus']])
  assert.deepEqual(search('save-document'), [['save-document', 'Save'], ['save-document-as', 'SavePlus']])
})

test('Salvar todos identifica a gravação de várias abas pelo nome, pelo símbolo e pelo exemplo', () => {
  const action = icons.find(icon => icon.id === 'save-all-documents')
  assert.equal(action.title, 'Salvar todos')
  assert.equal(action.symbol, 'SaveAll')
  for (const query of ['salvar todos', 'SaveAll', 'varias abas']) {
    assert.deepEqual(groupIcons(icons, 'general', 'Ações', query).get('Ações'), [action])
  }
})

test('Salvar e fechar combina os sinais de salvar e encerrar a edição na mesma ficha', () => {
  const symbols = new Map(icons.map(icon => [icon.id, icon.symbol]))
  assert.equal(symbols.get('save-document'), 'Save')
  assert.equal(symbols.get('cancel-edit'), 'CircleX')
  assert.equal(symbols.get('save-and-close'), 'SaveAndCloseIcon')
  const matches = groupIcons(icons, 'general', 'Ações', 'disquete círculo X')
  assert.deepEqual(matches.get('Ações').map(icon => icon.id), ['save-and-close'])
})

test('as opções de leitura têm fichas próprias mesmo quando o desenho também identifica um tipo de arquivo', () => {
  for (const [title, id, symbol] of [
    ['Visualização', 'document-preview', 'Eye'],
    ['Formatado', 'document-formatted', 'ListIndentIncrease'],
    ['Raw', 'document-raw', 'CodeXml'],
    ['Hexadecimal', 'document-hex', 'Binary'],
  ]) {
    const matches = groupIcons(icons, 'general', 'Arquivos e pastas', title + ' ' + symbol).get('Arquivos e pastas')
    assert.deepEqual(matches.map(icon => [icon.id, icon.symbol]), [[id, symbol]])
  }
  assert.equal(fileIconId('dados.bin'), 'binary-file')
})

test('a busca combina categoria, nome, identificador, componente e exemplos, ignorando acentos', () => {
  const find = (term, category = '') => Array.from(groupIcons(icons, 'general', category, term).values()).flat().map(item => item.id)
  assert.deepEqual(find('  ACOES   TRASH2 '), ['delete'])
  assert.deepEqual(find('imagem remover'), ['delete'])
  assert.deepEqual(find('browse-folder', 'Arquivos e pastas'), ['browse-folder'])
  assert.deepEqual(find('browse-folder', 'Estados e avisos'), [])
  assert.deepEqual(find('recarregar'), ['refresh'])
  assert.ok(!find('fechar').includes('delete'))
  assert.ok(!find('Excluir', 'Janelas e painéis').length)
})

test('os 64 tipos têm símbolos distintos e todos os nomes de exemplo levam à própria ficha', () => {
  const files = icons.filter(icon => icon.category === 'Tipos de arquivo')
  assert.equal(files.length, 64)
  assert.equal(new Set(files.map(icon => icon.symbol)).size, files.length)
  const patterns = new Set()
  for (const icon of files) {
    for (const name of icon.examples) assert.equal(fileIconId(name), icon.id, name)
    assert.equal(icon.patterns.length === 0, icon.id === 'unknown-file')
    for (const pattern of icon.patterns) {
      const key = pattern.toLowerCase()
      assert.ok(key && !patterns.has(key), pattern)
      patterns.add(key)
      const name = pattern.replace('*', 'Exemplo')
      assert.equal(fileIconId(name), icon.id, name)
    }
  }
})

test('nomes reservados, máscaras e sufixos compostos têm precedência sobre a extensão simples', () => {
  for (const [name, id] of [
    ['package.json', 'dependency-manifest'], ['PACKAGE-LOCK.JSON', 'dependency-lock'],
    ['requirements.txt', 'dependency-manifest'], ['build.gradle.kts', 'build-file'],
    ['.env.example', 'environment-file'], ['.env.local.json', 'environment-file'],
    ['Dockerfile.dev', 'container-file'], ['outro.Dockerfile.dev', 'unknown-file'],
    ['servico.log.2', 'log-file'], ['login.BLADE.PHP', 'blade-template'],
    ['v2.schema.json', 'json-schema'], ['dados.json', 'json-data'],
    ['teste.spec.tsx', 'test-source'], ['app.test.mjs', 'test-source'],
    ['test_rotas.py', 'test-source'], ['meu_test_rotas.py', 'python-source'],
    ['ProjectTest.PHP', 'test-source'], ['pedido_test.java', 'test-source'],
    ['test.php', 'test-source'], ['contest.php', 'php-source'], ['latest.java', 'java-source'],
    ['texto.md.exe', 'binary-file'], ['final.PDF', 'pdf-document'],
  ]) assert.equal(fileIconId(name), id, name)
})

test('a identificação tem um ícone neutro para nomes ausentes ou sem correspondência', () => {
  for (const name of [null, undefined, '', '.', '...', 'sem-extensão', 'txt', 'nome.pdf ', 'desconhecido.xyz']) {
    assert.equal(fileIconId(name), 'unknown-file', String(name))
  }
})

test('a busca aceita nomes especiais e separa as extensões de outros padrões com o mesmo prefixo', () => {
  const find = term => [...groupIcons(icons, 'general', '', term).values()].flat().map(icon => icon.id)
  assert.deepEqual(find('.JS'), ['javascript-source'])
  assert.deepEqual(find('.ts'), ['typescript-source'])
  assert.deepEqual(find('.tsv'), ['delimited-data'])
  assert.deepEqual(find('.json'), ['json-data'])
  assert.deepEqual(find('.schema.json'), ['json-schema'])
  assert.deepEqual(find('extensao .ts'), [])
  assert.deepEqual(find('.vue tipos'), ['vue-component'])
  assert.deepEqual(find('.woff2'), ['font-file'])
  assert.deepEqual(find('package-lock.json'), ['dependency-lock'])
})

test('o ícone independe dos formatos disponíveis para leitura', () => {
  assert.equal(fileIconId('guia.mdown'), 'markdown-document')
  assert.equal(documentFormat('guia.mdown'), 'markdown')
  assert.equal(fileIconId('foto.png'), 'raster-image')
  assert.equal(documentFormat('foto.png'), 'image')
  assert.equal(fileIconId('requirements.txt'), 'dependency-manifest')
  assert.equal(documentFormat('requirements.txt'), 'text')
})
