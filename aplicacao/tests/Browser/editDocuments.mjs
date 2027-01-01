import assert from 'node:assert/strict'
import test from 'node:test'
import { editorCommandTests } from './editorCommands.mjs'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const editor = page => page.locator('#window-mad-editor')
const edit = page => editor(page).getByRole('textbox', { name: 'Editar texto' })
const pending = page => page.getByRole('dialog', { name: 'Alterações não salvas' })
const code = 'export class Produto {\r\n  constructor(nome) { this.nome = nome; }\r\n\r\n  precoFinal(valor, taxa) {\r\n    return valor * (1 + taxa);\r\n  }\r\n}\r\n'
const initial = {
  'Produto.js': code, 'Guia.md': '# Apresentação\n\nO texto original.', 'notas.txt': 'Primeira linha',
  'sem.txt': '', 'antigo.txt': 'Somente leitura', 'marca.txt': '\uFEFFum\r\ndois\ntrês\r',
}

async function mockFiles(page, files = initial) {
  const writes = []
  const stored = new Map(Object.entries(files))
  const errors = []
  const versions = new Map()
  const entries = Array.from(stored.keys(), name => ({ name, type: 'file', path: '' }))
  page.on('pageerror', err => errors.push(err.message))
  function response(route, name) {
    const text = stored.get(name)
    const headers = name === 'antigo.txt' ? {} : { 'X-Edit-Version': versions.get(name) ?? 'a'.repeat(64) }
    const json = name.endsWith('.md')
      ? { kind: 'markdown', text, html: '<h1 data-document-heading="titulo" data-source-line="1" data-source-end="1">' + text.split('\n')[0].slice(2) + '</h1>' }
      : { kind: 'text', text }
    return route.fulfill({ headers, json })
  }
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({
    json: { entries, nextOffset: null, totals: { directories: 0, files: entries.length } },
  }))
  await page.route('**/api/projects/mh/files/preview', route => response(route, route.request().postDataJSON().name))
  await page.route('**/api/projects/mh/files/save', route => {
    const request = route.request()
    const body = request.postDataJSON()
    writes.push(body)
    const { name, version, text } = body
    if (version !== (versions.get(name) ?? 'a'.repeat(64))) {
      return route.fulfill({ status: 409, json: { message: 'O arquivo mudou no disco.' } })
    }
    assert.equal(request.headers()['x-csrf-token'], 'test-token')
    assert.equal(request.method(), 'POST')
    versions.set(name, String(writes.length).padStart(64, '0'))
    stored.set(name, (stored.get(name).startsWith('\uFEFF') ? '\uFEFF' : '') + text)
    return response(route, name)
  })
  return { writes, errors, versions, stored }
}

async function capture(page, name) {
  if (process.env.MH_CAPTURE_EDIT !== '1') return
  await page.mouse.move(1, 1)
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: 'docs/documentos/' + name + '.png', animations: 'disabled' })
}

export function editDocumentTests({ workspace, openFileTool, click }) {
  editorCommandTests({ workspace, openFileTool, click, mockFiles })

  async function setup(t) {
    const page = await workspace(t, 1440, 900)
    const files = await mockFiles(page)
    t.after(() => assert.deepEqual(files.errors, []))
    const panel = await openFileTool(page)
    await click(page, 'Fixar painel de ferramentas')
    const open = name => click(panel, 'Abrir arquivo ' + name)
    const start = async (name, text) => {
      await open(name)
      await click(editor(page), 'Editar')
      await edit(page).waitFor()
      if (text !== undefined) {
        await edit(page).press('Control+a')
        await page.keyboard.insertText(text)
      }
    }
    return { page, panel, open, start, ...files }
  }

  test('MadEditor reúne ações à esquerda e mostra dicas nos ícones das barras de ferramentas e abas', async t => {
    const { page, open, writes } = await setup(t)
    await open('notas.txt')
    await open('Produto.js')
    const root = editor(page)
    const tools = root.locator('.document-tools:visible')
    const tabs = root.locator('.editor-tabs')
    const tip = page.getByRole('tooltip')
    async function icons(bar, names) {
      for (const name of names) await button(bar, name).waitFor()
      const actions = bar.getByRole('button')
      assert.equal(await bar.getByRole('button', { name: /\S/ }).count(), await actions.count())
      for (const action of await actions.all()) {
        const text = (await action.innerText()).trim()
        const label = await action.getAttribute('aria-label')
        assert.equal(text, label === 'Listar abas' ? '2' : '', label)
        assert.ok(await action.locator('svg').first().isVisible(), await action.getAttribute('aria-label'))
      }
    }
    async function checkMode(left, expected, hidden) {
      const structure = button(tools.locator('.commands'), 'Estrutura')
      await structure.locator('svg').waitFor()
      await hover(tools, 'Estrutura')
      const bounds = await tools.boundingBox()
      for (const name of expected) {
        const box = await button(tools.locator(left), name).boundingBox()
        assert.ok(box.x + box.width / 2 < bounds.x + bounds.width / 2, name)
      }
      for (const name of hidden) assert.equal(await button(tools, name).count(), 0, name)
    }
    async function hover(bar, name) {
      const action = button(bar, name)
      await action.hover()
      await tip.filter({ hasText: name }).waitFor()
      assert.ok(await action.isVisible())
      await page.mouse.move(1, 1)
      await tip.waitFor({ state: 'hidden' })
    }
    const readActions = ['Atualizar', 'Baixar']
    const editActions = ['Desfazer', 'Refazer']
    await checkMode('.read-actions', readActions, editActions)
    await icons(tabs, ['Novo arquivo', 'Salvar todos', 'Listar abas'])
    await icons(tools, ['Editar', 'Formatado', 'Raw', 'Salvar como'])
    await hover(tools, 'Atualizar')
    await button(tools, 'Atualizar').press('Tab')
    await tip.filter({ hasText: 'Baixar' }).waitFor()
    await page.keyboard.press('Escape')
    await tip.waitFor({ state: 'hidden' })
    await click(tools, 'Editar')
    await edit(page).waitFor()
    await checkMode('.edit-actions', editActions, readActions)
    await icons(tools, ['Salvar', 'Salvar como', 'Salvar e fechar', 'Cancelar edição'])
    await edit(page).press('Control+End')
    await page.keyboard.insertText('// Alteração')
    await hover(tools, 'Salvar')
    await hover(tabs, 'Salvar todos')
    const close = button(tools, 'Salvar e fechar')
    assert.ok(await close.locator('svg.mh-save-and-close circle').count())
    await close.hover()
    await page.mouse.down()
    try {
      await tip.filter({ hasText: 'Salvar e fechar a edição' }).waitFor()
    } finally {
      await page.mouse.up()
    }
    assert.ok(await edit(page).isVisible())
    assert.deepEqual(writes, [])
  })

  test('MadEditor no celular mostra a dica acima do dedo e só executa o toque curto seguinte', async t => {
    const page = await workspace(t, 390, 844, true)
    const { writes, errors } = await mockFiles(page)
    const root = editor(page)
    await click(await openFileTool(page), 'Abrir arquivo notas.txt')
    await button(root, 'Editar').tap()
    await edit(page).waitFor()
    const tab = root.getByRole('tab', { name: 'notas.txt', exact: true })
    const dirty = tab.locator('.changed')
    const tip = page.getByRole('tooltip')
    const client = await page.context().newCDPSession(page)
    async function hold(action, name) {
      await action.scrollIntoViewIfNeeded()
      const box = await action.boundingBox()
      const point = { x: box.x + box.width / 2, y: box.y + box.height / 2 }
      const count = writes.length
      await client.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [point] })
      try {
        await new Promise(resolve => setTimeout(resolve, 550))
        await tip.filter({ hasText: name }).waitFor()
        const hint = await tip.boundingBox()
        assert.ok(hint.y >= 0 && hint.y + hint.height < point.y, name)
        assert.ok(hint.x >= 0 && hint.x + hint.width <= page.viewportSize().width, name)
        if (name === 'Salvar e fechar') await capture(page, 'celular-dica-edicao')
      } finally {
        await client.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
      }
      // Aguarda o clique de compatibilidade gerado pelo Chromium ao soltar, sem atrasar o próximo toque.
      await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
      assert.equal(writes.length, count, name)
      assert.ok(await edit(page).isVisible(), name)
      assert.equal(await tab.getAttribute('aria-selected'), 'true')
      assert.equal(await root.getByRole('tab').count(), 1)
      assert.equal(await pending(page).count(), 0)
    }
    try {
      await hold(button(root, 'Salvar'), 'Salvar')
      for (const [bar, name, text] of [
        ['.document-tools', 'Salvar', 'Primeira edição'],
        ['.editor-tabs', 'Salvar todos', 'Segunda edição'],
      ]) {
        await edit(page).press('Control+a')
        await page.keyboard.insertText(text)
        await dirty.waitFor()
        if (!writes.length) await hold(button(root, 'Salvar e fechar'), 'Salvar e fechar')
        const action = button(root.locator(bar), name)
        await hold(action, name)
        assert.ok(await dirty.isVisible())
        assert.ok(await action.isEnabled())
        await action.tap()
        await dirty.waitFor({ state: 'detached' })
        assert.equal(writes.at(-1).text, text)
      }
      const cancel = button(root, 'Cancelar edição')
      await hold(cancel, 'Cancelar edição')
      await cancel.tap()
      await button(root, 'Editar').waitFor()
      assert.equal(await tab.getAttribute('aria-selected'), 'true')
      assert.deepEqual(writes.map(item => item.text), ['Primeira edição', 'Segunda edição'])
      assert.deepEqual(errors, [])
    } finally {
      await client.detach()
    }
  })

  test('MadEditor permite Salvar todos em leitura, na ordem das abas, sem trocar seus modos', async t => {
    const { page, start, open, writes } = await setup(t)
    const root = editor(page)
    const tab = name => root.getByRole('tab', { name, exact: true })
    const saveAll = button(root, 'Salvar todos')
    await start('notas.txt')
    assert.ok(await saveAll.isDisabled())
    await start('Guia.md', '# Revisão')
    await start('sem.txt')
    await tab('notas.txt').click()
    await edit(page).press('Control+a')
    await page.keyboard.insertText('Primeiro na lista')
    await open('antigo.txt')
    await root.getByText('Somente leitura', { exact: true }).waitFor()
    assert.ok(await saveAll.isEnabled())
    const [create, save, strip] = await Promise.all([
      button(root, 'Novo arquivo').boundingBox(), saveAll.boundingBox(),
      root.getByRole('tablist', { name: 'Arquivos abertos' }).boundingBox(),
    ])
    const center = box => box.y + box.height / 2
    assert.ok(Math.abs(center(save) - center(create)) < 5 && Math.abs(center(save) - center(strip)) < 5)
    assert.ok(Math.abs(save.x - create.x) < save.width + create.width)
    const task = button(page, 'Ativar MadEditor').locator('.changed')
    await task.waitFor()
    let release
    const firstSave = new Promise(resolve => { release = resolve })
    await page.route('**/api/projects/mh/files/save', async route => {
      await firstSave
      return route.fallback()
    }, { times: 1 })
    try {
      const started = page.waitForRequest('**/api/projects/mh/files/save')
      await saveAll.click()
      assert.equal((await started).postDataJSON().name, 'notas.txt')
      assert.ok(await saveAll.isDisabled())
      assert.equal(await tab('antigo.txt').getAttribute('aria-selected'), 'true')
      await page.keyboard.press('Control+Alt+s')
      assert.deepEqual(writes, [])
    } finally {
      release()
    }
    await task.waitFor({ state: 'detached' })
    assert.deepEqual(writes.map(({ name, text }) => [name, text]), [
      ['notas.txt', 'Primeiro na lista'], ['Guia.md', '# Revisão'],
    ])
    assert.equal(await root.getByRole('tab').count(), 4)
    assert.equal(await root.getByRole('tab').locator('.changed').count(), 0)
    assert.equal(await tab('antigo.txt').getAttribute('aria-selected'), 'true')
    assert.ok(await root.getByText('Somente leitura', { exact: true }).isVisible())
    assert.ok(await saveAll.isDisabled())
    for (const { name, text } of writes) {
      await tab(name).click()
      assert.equal(await edit(page).textContent(), text)
      assert.ok(await button(root, 'Salvar').isDisabled())
    }
    await tab('sem.txt').click()
    await edit(page).waitFor()
    assert.ok(await saveAll.isDisabled())
  })

  test('MadEditor interrompe Ctrl+Alt+S no conflito e retoma somente as abas ainda alteradas', async t => {
    const { page, start, versions, writes, stored } = await setup(t)
    const root = editor(page)
    const tab = name => root.getByRole('tab', { name, exact: true })
    await start('notas.txt', 'já salvo')
    await start('Guia.md', '# Conservar')
    await start('sem.txt', 'aguardando')
    versions.set('Guia.md', 'd'.repeat(64))
    await edit(page).press('Control+Alt+s')
    await root.getByRole('alert').filter({ hasText: 'Guia.md' }).filter({ hasText: 'O arquivo mudou no disco.' }).waitFor()
    assert.equal(await tab('sem.txt').getAttribute('aria-selected'), 'true')
    assert.equal(await edit(page).textContent(), 'aguardando')
    assert.deepEqual(writes.map(item => item.name), ['notas.txt', 'Guia.md'])
    assert.equal(stored.get('notas.txt'), 'já salvo')
    assert.equal(stored.get('Guia.md'), initial['Guia.md'])
    assert.equal(stored.get('sem.txt'), '')
    assert.equal(await tab('notas.txt').locator('.changed').count(), 0)
    assert.equal(await tab('Guia.md').locator('.changed').count(), 1)
    assert.equal(await tab('sem.txt').locator('.changed').count(), 1)
    await tab('notas.txt').click()
    assert.equal(await edit(page).textContent(), 'já salvo')
    await click(root, 'Ver arquivo')
    assert.equal(await tab('Guia.md').getAttribute('aria-selected'), 'true')
    assert.equal(await button(root, 'Ver arquivo').count(), 0)
    assert.equal(await edit(page).textContent(), '# Conservar')
    versions.delete('Guia.md')
    await click(root, 'Salvar todos')
    await tab('sem.txt').locator('.changed').waitFor({ state: 'detached' })
    assert.deepEqual(writes.map(item => item.name), ['notas.txt', 'Guia.md', 'Guia.md', 'sem.txt'])
    assert.equal(stored.get('Guia.md'), '# Conservar')
    assert.equal(stored.get('sem.txt'), 'aguardando')
    assert.equal(await tab('Guia.md').getAttribute('aria-selected'), 'true')
    assert.ok(await button(root, 'Salvar todos').isDisabled())
  })

  test('Edição do código usa a fonte original, atualiza a estrutura e salva versões sucessivas na mesma aba', async t => {
    const { page, open, writes, stored } = await setup(t)
    await page.evaluate(() => window.madHiveAppearance.save({ theme: 'dark' }))
    await open('Produto.js')
    const root = editor(page)
    assert.equal(await button(root, 'Formatado').getAttribute('aria-pressed'), 'true')
    assert.equal(await edit(page).count(), 0)
    assert.ok((await button(root, 'Editar').boundingBox()).x < (await button(root, 'Formatado').boundingBox()).x)
    await click(root, 'Editar')
    await edit(page).waitFor()
    for (const name of ['Editar', 'Raw', 'Formatado', 'Atualizar']) assert.equal(await button(root, name).count(), 0)
    assert.ok(await button(root, 'Salvar').isDisabled())
    await click(root, 'Números de linha')
    await edit(page).press('Control+End')
    const addition = 'export function subtotal(itens) { return itens.length; }'
    await page.keyboard.insertText(addition)
    await click(root, 'Estrutura')
    await root.getByRole('treeitem', { name: /subtotal/ }).waitFor()
    await root.locator('.cm-content .tok-keyword').first().waitFor()
    await capture(page, 'desktop-edicao')
    await edit(page).press('Control+s')
    await root.getByText('Alterações salvas.', { exact: true }).waitFor()
    assert.equal(writes[0].text, code + addition)
    await click(root, 'Buscar no texto')
    const find = root.getByRole('searchbox', { name: 'Buscar no texto' })
    await find.fill('taxa')
    await find.press('Escape')
    await click(root, 'Ir para linha')
    const line = root.getByRole('spinbutton', { name: 'Número da linha' })
    await line.fill('1')
    await line.press('Enter')
    await edit(page).press('Control+End')
    await page.keyboard.insertText('  ')
    await click(root, 'Salvar e fechar')
    await button(root, 'Editar').waitFor()
    assert.equal(writes[1].version, '1'.padStart(64, '0'))
    assert.equal(stored.get('Produto.js'), code + addition + '  ')
    await click(root, 'Raw')
    // O DOM do leitor representa CRLF por LF. As duas gravações acima preservam os bytes originais.
    assert.equal(await root.getByRole('region', { name: 'Texto original' }).locator('pre').textContent(), stored.get('Produto.js').replaceAll('\r\n', '\n'))
    assert.equal(await root.getByRole('tab').count(), 1)
  })

  test('Edição do Markdown restaura a prévia salva e só descarta alterações posteriores com confirmação', async t => {
    const { page, start, writes } = await setup(t)
    await start('Guia.md', '# Atualizado')
    const root = editor(page)
    await click(root, 'Estrutura')
    await root.getByRole('treeitem', { name: 'Atualizado' }).waitFor()
    await click(root, 'Salvar')
    await root.getByText('Alterações salvas.').waitFor()
    await edit(page).press('End')
    await page.keyboard.insertText(' depois')
    await click(root, 'Cancelar edição')
    await click(pending(page), 'Cancelar')
    assert.match(await edit(page).innerText(), /depois/)
    await click(root, 'Cancelar edição')
    await click(pending(page), 'Descartar')
    await root.getByRole('article').getByRole('heading', { name: 'Atualizado', exact: true }).waitFor()
    assert.equal(writes.length, 1)
  })

  test('Edição protege uma aba, o projeto, a sessão e a troca de leitor até resolver o rascunho', async t => {
    const { page, start, writes, panel } = await setup(t)
    await start('sem.txt', '  rascunho  ')
    for (const action of ['Fechar sem.txt', 'Fechar projeto', 'Sair']) {
      await click(page, action)
      await pending(page).getByText('sem.txt').waitFor()
      await page.keyboard.press('Escape')
      await pending(page).waitFor({ state: 'hidden' })
      assert.equal(await edit(page).textContent(), '  rascunho  ')
    }
    await button(panel, 'sem.txt').click({ button: 'right' })
    await click(page, 'Abrir em hexadecimal')
    await click(pending(page), 'Cancelar')
    assert.ok(await edit(page).isVisible())
    assert.equal(await page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }))), true)
    await click(page, 'Fechar sem.txt')
    await click(pending(page), 'Salvar')
    await editor(page).getByText('Nenhum arquivo aberto').waitFor()
    assert.deepEqual(writes.map(item => item.text), ['  rascunho  '])
    assert.equal(await page.evaluate(() => window.dispatchEvent(new Event('beforeunload', { cancelable: true }))), true)
  })

  test('Edição não fecha a janela se um arquivo mudou e mantém os demais rascunhos após gravação parcial', async t => {
    const { page, start, versions, writes, stored } = await setup(t)
    await start('notas.txt', 'nota salva')
    await start('Guia.md', '# Manter')
    await start('sem.txt', 'outro rascunho')
    versions.set('Guia.md', 'd'.repeat(64))
    await click(page, 'Fechar MadEditor')
    const dialog = pending(page)
    await dialog.getByText('Guia.md').waitFor()
    await capture(page, 'salvar-abas')
    await click(dialog, 'Salvar todos')
    await dialog.getByRole('alert').filter({ hasText: 'O arquivo mudou no disco.' }).waitFor()
    await click(dialog, 'Cancelar')
    assert.equal(stored.get('notas.txt'), 'nota salva')
    assert.equal(stored.get('Guia.md'), initial['Guia.md'])
    const tab = name => editor(page).getByRole('tab', { name, exact: true })
    assert.equal(await tab('notas.txt').locator('.changed').count(), 0)
    assert.equal(await tab('Guia.md').locator('.changed').count(), 1)
    assert.equal(await edit(page).textContent(), 'outro rascunho')
    await tab('Guia.md').click()
    assert.equal(await edit(page).textContent(), '# Manter')
    await click(page, 'Fechar MadEditor')
    await dialog.getByRole('checkbox', { name: 'Descartar Guia.md' }).check()
    await click(dialog, 'Confirmar escolhas')
    await editor(page).waitFor({ state: 'detached' })
    assert.deepEqual(writes.map(item => item.name), ['notas.txt', 'Guia.md', 'sem.txt'])
    assert.equal(stored.get('sem.txt'), 'outro rascunho')
    await click(page, 'MadEditor')
    await editor(page).getByRole('article').getByText('Apresentação').waitFor()
    assert.equal(await editor(page).getByRole('tab').count(), 3)
  })

  test('Edição preserva BOM e quebras mistas, recusa a edição sem versão e mantém o texto se a sessão expira', async t => {
    const { page, open, start, stored } = await setup(t)
    await open('antigo.txt')
    await editor(page).getByText('Somente leitura').waitFor()
    assert.equal(await button(editor(page), 'Editar').count(), 0)
    await start('marca.txt')
    await edit(page).press('Control+Home')
    await page.keyboard.insertText('ABC')
    await page.route('**/api/projects/mh/files/save', route => route.fulfill({ status: 419 }), { times: 1 })
    await click(editor(page), 'Salvar e fechar')
    await editor(page).getByRole('alert').filter({ hasText: 'A sessão expirou' }).waitFor()
    assert.match(await edit(page).textContent(), /^ABCum/)
    await click(editor(page), 'Salvar e fechar')
    await button(editor(page), 'Editar').waitFor()
    assert.equal(stored.get('marca.txt'), '\uFEFFABCum\r\ndois\ntrês\r')
  })

  test('Edição bloqueia remoção e renomeação no explorador enquanto o usuário mantiver a edição', async t => {
    const { page, panel, start, writes } = await setup(t)
    const requests = []
    page.on('request', request => {
      if (request.method() === 'POST' && /\/files(?:\/rename)?$/.test(request.url())) requests.push(request.url())
    })
    await start('notas.txt', 'pendência')
    await click(panel, 'notas.txt')
    await click(panel, 'Renomear')
    const rename = page.getByRole('dialog', { name: 'Renomear' })
    await rename.getByRole('textbox', { name: 'Novo nome' }).fill('outras.txt')
    await click(rename, 'Renomear')
    await click(pending(page), 'Cancelar')
    await rename.waitFor()
    await page.keyboard.press('Escape')
    await rename.waitFor({ state: 'hidden' })
    await click(panel, 'Excluir')
    const deletion = page.getByRole('dialog', { name: /^Excluir/ })
    await click(deletion, 'Excluir permanentemente')
    await click(pending(page), 'Cancelar')
    await deletion.waitFor()
    await page.keyboard.press('Escape')
    assert.deepEqual(requests, [])
    assert.equal(await edit(page).textContent(), 'pendência')
    assert.equal(writes.length, 0)
  })

  test('Edição impede duplo envio e fechamento durante a gravação de um texto vazio', async t => {
    const { page, start, writes } = await setup(t)
    let complete
    const response = new Promise(resolve => { complete = resolve })
    await page.route('**/api/projects/mh/files/save', async route => {
      await response
      return route.fallback()
    })
    await start('notas.txt')
    await edit(page).press('Control+a')
    await edit(page).press('Backspace')
    await edit(page).press('Control+s')
    await editor(page).getByText('Salvando…').first().waitFor()
    assert.ok(await button(page, 'Fechar MadEditor').isDisabled())
    assert.ok(await button(editor(page), 'Salvar e fechar').isDisabled())
    assert.ok(await button(editor(page), 'Salvar todos').isDisabled())
    await page.keyboard.press('Control+s')
    await click(page, 'Fechar notas.txt')
    assert.equal(await pending(page).count(), 0)
    complete()
    await editor(page).getByText('Alterações salvas.').waitFor()
    assert.equal(writes.length, 1)
    assert.equal(writes[0].text, '')
    await click(editor(page), 'Salvar e fechar')
    await editor(page).getByText('Este arquivo está vazio.').waitFor()
    assert.equal(writes.length, 1)
  })
}
