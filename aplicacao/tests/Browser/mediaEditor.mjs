import assert from 'node:assert/strict'
import test from 'node:test'

const names = ['README.md', 'notas.txt', 'cliente.xml', 'eventos.log', 'itens.json', 'site.html',
  'cores.css', 'precos.csv', 'tarefas.ts', 'Catalogo.js']
const code = `export class Catalogo {
  constructor(produtos) { this.produtos = produtos; }
  buscar(termo) {
    const consulta = termo.trim().toLowerCase();
    return this.produtos.filter(produto => produto.nome.toLowerCase().includes(consulta));
  }
  emEstoque() { return this.produtos.filter(produto => produto.quantidade > 0); }
  total() {
    return this.produtos.reduce((soma, produto) => soma + produto.preco * produto.quantidade, 0);
  }
}`

async function files(page) {
  const reads = []
  const entries = names.map(name => ({ name, type: 'file', path: '' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({
    json: { entries, nextOffset: null, totals: { directories: 0, files: entries.length } },
  }))
  await page.route('**/api/projects/mh/files/preview', route => {
    const { name } = route.request().postDataJSON()
    reads.push(name)
    const json = name === 'README.md' ? { kind: 'markdown', html: '<p>Introdução</p>', text: 'Introdução' }
      : { kind: 'text', text: ({
        'Catalogo.js': code, 'cliente.xml': '<cliente/>', 'itens.json': '[{"id":1}]', 'site.html': '<p>Site</p>',
        'cores.css': 'body { color: red }', 'precos.csv': 'Item,Preço\nA,5', 'tarefas.ts': 'const id: number = 1',
      })[name] ?? 'Pesquisa em ' + name }
    return route.fulfill({ headers: { 'X-Edit-Version': 'a'.repeat(64) }, json })
  })
  return reads
}

async function capture(page, name) {
  if (process.env.MH_CAPTURE_EDITOR !== '1') return
  await page.mouse.move(1, 1)
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: 'docs/documentos/' + name + '.png', animations: 'disabled' })
}

export function mediaEditorTests({ workspace, openFileTool, systemBack, openWindow, click }) {
  test('Media Editor mantém dez arquivos em uma tarefa, preserva a leitura e restaura somente as abas mantidas', async t => {
    const page = await workspace(t, 1440, 900)
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    const reads = await files(page)
    const panel = await openFileTool(page)
    await click(page, 'Fixar painel de ferramentas')
    const editor = page.locator('#window-media-editor')
    const strip = editor.getByRole('tablist', { name: 'Arquivos abertos' })
    const selected = strip.getByRole('tab', { selected: true })
    const tasks = page.locator('.window-tasks button')
    for (const name of names) {
      await click(panel, 'Abrir arquivo ' + name)
      await editor.getByRole('tabpanel', { name, exact: true }).waitFor()
    }
    await click(editor, 'Estrutura')
    await click(editor, 'Números de linha')
    assert.equal(await tasks.count(), 1)
    assert.equal(await strip.getByRole('tab').count(), 10)
    assert.equal(await selected.innerText(), 'Catalogo.js')
    assert.ok(await strip.evaluate(el => el.scrollLeft > 0 && el.scrollHeight === el.clientHeight))
    await page.evaluate(() => window.madHiveAppearance.save({ theme: 'dark' }))
    await capture(page, 'desktop-editor')
    await selected.focus()
    await page.keyboard.press('Home')
    await editor.getByRole('article').getByText('Introdução').waitFor()
    await page.keyboard.press('ArrowRight')
    await click(editor, 'Buscar no texto')
    const search = editor.getByRole('searchbox', { name: 'Buscar no texto' })
    await search.fill('Pesquisa')
    await selected.focus()
    await page.keyboard.press('End')
    assert.equal(await selected.innerText(), 'Catalogo.js')
    assert.equal(await editor.getByRole('button', { name: 'Estrutura', exact: true }).getAttribute('aria-expanded'), 'true')
    assert.equal(await editor.getByRole('button', { name: 'Números de linha' }).getAttribute('aria-pressed'), 'true')
    await click(page, 'Media Editor')
    await click(panel, 'Abrir arquivo Catalogo.js')
    await click(editor, 'Listar abas')
    const filter = page.getByRole('searchbox', { name: 'Filtrar abas' })
    await filter.fill('inexistente')
    await page.getByText('Nenhuma aba encontrada.').waitFor()
    await filter.fill('NOTAS')
    await filter.press('Enter')
    assert.equal(await search.inputValue(), 'Pesquisa')
    await openWindow(page, 'Projetos')
    assert.equal(await tasks.count(), 2)
    await click(page, 'Media Editor')
    assert.equal(await search.inputValue(), 'Pesquisa')
    assert.deepEqual(reads, names)
    await click(editor, 'Fechar notas.txt')
    assert.equal(await selected.innerText(), 'Catalogo.js')
    await click(page, 'Fechar Media Editor')
    assert.equal(await tasks.count(), 1)
    assert.equal(await page.locator('.document-window').count(), 0)
    await click(page, 'Media Editor')
    await editor.getByRole('button', { name: 'Formatado' }).waitFor()
    assert.equal(await strip.getByRole('tab').count(), 9)
    assert.equal(await selected.innerText(), 'Catalogo.js')
    assert.equal(await editor.locator('.document-window').count(), 1)
    assert.deepEqual(reads, [...names, 'Catalogo.js'])
    await click(page, 'Fechar Media Editor')
    await click(panel, 'Abrir arquivo README.md')
    await editor.getByRole('article').getByText('Introdução').waitFor()
    assert.equal(await strip.getByRole('tab').count(), 9)
    assert.equal(await selected.innerText(), 'README.md')
    await click(page, 'Fechar Media Editor')
    await click(page, 'Fechar projeto')
    await click(page, 'Media Editor')
    await click(editor, 'Escolher projeto')
    await page.locator('#project-selector .projects button').click()
    await click(editor, 'Abrir arquivos do projeto')
    await panel.waitFor()
    assert.equal(await editor.getByRole('tab').count(), 0)
    assert.deepEqual(errors, [])
  })

  test('Media Editor no celular abre pelo caderno, mantém a aba na rotação e respeita Voltar na lista e nas abas', async t => {
    const page = await workspace(t, 390, 844, true)
    await page.evaluate(() => window.madHiveAppearance.save({ theme: 'light' }))
    const reads = await files(page)
    const editor = page.locator('#window-media-editor')
    const current = editor.getByRole('tab', { selected: true })
    await click(page, 'Media Editor')
    await click(editor, 'Escolher projeto')
    await page.locator('#project-selector .projects button').click()
    for (const name of names.slice(0, 3)) {
      if (await editor.getByRole('button', { name: 'Abrir arquivos do projeto' }).isVisible()) {
        await click(editor, 'Abrir arquivos do projeto')
      } else {
        await click(page, 'Ferramentas')
        await click(page, 'Arquivos do projeto')
      }
      await click(page, 'Abrir arquivo ' + name)
      await editor.getByRole('tabpanel', { name, exact: true }).waitFor()
    }
    await click(page, 'Media Editor')
    await click(editor, 'Listar abas')
    const list = page.getByRole('dialog', { name: 'Abas abertas' })
    await list.waitFor()
    await capture(page, 'celular-editor')
    await systemBack(page)
    await list.waitFor({ state: 'hidden' })
    assert.equal(await current.innerText(), 'cliente.xml')
    await page.setViewportSize({ width: 844, height: 390 })
    await page.locator('.bottom-bar').waitFor({ state: 'hidden' })
    assert.equal(await current.innerText(), 'cliente.xml')
    await page.setViewportSize({ width: 390, height: 844 })
    await page.locator('.bottom-bar').waitFor()
    await systemBack(page)
    assert.equal(await current.innerText(), 'notas.txt')
    assert.ok(await current.evaluate(el => el === document.activeElement))
    await systemBack(page)
    assert.equal(await current.innerText(), 'README.md')
    await systemBack(page)
    await editor.waitFor({ state: 'hidden' })
    await click(page, 'Media Editor')
    await current.focus()
    for (let i = 0; i < 3; i++) await page.keyboard.press('Delete')
    assert.ok(await editor.getByRole('button', { name: 'Abrir arquivos do projeto' }).evaluate(el => el === document.activeElement))
    assert.deepEqual(reads, names.slice(0, 3))
  })
}
