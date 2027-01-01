import assert from 'node:assert/strict'
import test from 'node:test'
import { editorBatchTests } from './editorBatch.mjs'
import { editorAssistanceTests } from './editorAssistance.mjs'

const java = [
  'class Fila {', '    void enviar(Pedido pedido) {', '        if (pedido.valido()) {',
  '            adicionar(pedido);', '        } else {', '            erro(pedido);', '        }', '    }', '}',
].join('\n')

export function editorCommandTests({ workspace, openFileTool, click, mockFiles }) {
  async function setup(t, files, mobile = false) {
    const page = await workspace(t, mobile ? 390 : 1440, mobile ? 844 : 900, mobile)
    const { errors, writes, versions, stored } = await mockFiles(page, files)
    t.after(() => assert.deepEqual(errors, []))
    const panel = await openFileTool(page)
    if (!mobile) await click(page, 'Fixar painel de ferramentas')
    const root = page.locator('#window-mad-editor')
    const edit = root.getByRole('textbox', { name: 'Editar texto' })
    const menu = page.getByRole('dialog', { name: 'Comandos de edição' })
    const option = name => menu.getByRole('option', { name, exact: true })
    const open = async name => {
      await click(panel, 'Abrir arquivo ' + name)
      await click(root, 'Editar')
      await edit.waitFor()
      await edit.press('Control+Home')
    }
    await open(Object.keys(files)[0])
    return {
      page, menu, root, edit, option, open, writes, versions, stored,
      search: menu.getByRole('combobox', { name: 'Buscar comando' }),
      footer: root.locator('footer:visible'),
      text: () => edit.locator('.cm-line').allTextContents(),
      selection: () => page.evaluate(() => String(window.getSelection())),
    }
  }

  editorBatchTests({ setup, click })
  editorAssistanceTests({ setup, click })

  test('Comandos do MadEditor preservam as quebras mistas ao mover, desfazer, refazer e salvar', async t => {
    const { edit, page, text, root, writes, footer } = await setup(t, { 'misto.txt': 'A\r\nB\nC' })
    const changed = root.getByRole('tab', { name: 'misto.txt' }).locator('.changed')
    await footer.getByText('Misto').waitFor()
    await edit.press('Alt+ArrowDown')
    await changed.waitFor()
    assert.deepEqual(await text(), ['B', 'A', 'C'])
    await edit.press('Control+z')
    assert.deepEqual(await text(), ['A', 'B', 'C'])
    assert.equal(await changed.count(), 0)
    await edit.press('Control+s')
    await edit.press('Control+Shift+z')
    assert.deepEqual(await text(), ['B', 'A', 'C'])
    await edit.press('Control+s')
    await changed.waitFor({ state: 'hidden' })
    assert.match(await footer.innerText(), /Ln 2, Col 1/)
    assert.deepEqual(writes.map(w => w.text), ['B\r\nA\nC'])
    await edit.press('Alt+l')
    await edit.press('Alt+Shift+ArrowDown')
    assert.deepEqual(await text(), ['B', 'A', 'A', 'C'])
    await page.keyboard.press('Control+z')
    assert.equal(await changed.count(), 0)
  })

  test('Comandos do MadEditor alternam perfis e percorrem o ramo, o if, o método e a classe sem alterar texto', async t => {
    const { edit, root, menu, search, option, footer, selection, page, text } = await setup(t, { 'Fila.java': java })
    await root.locator('.cm-foldGutter').waitFor()
    await edit.press('Control+g')
    const line = root.getByRole('spinbutton', { name: 'Número da linha' })
    await line.fill('4')
    await line.press('Enter')
    await edit.press('End')
    for (let i = 0; i < 3; i++) await edit.press('ArrowLeft')
    const original = await footer.innerText()
    await edit.press('F1')
    await search.waitFor()
    assert.match(await option('Duplicar linhas acima').innerText(), /Alt\+Shift\+↑/)
    await menu.getByLabel('Perfil de atalhos').selectOption('blocks')
    assert.match(await option('Duplicar linhas acima').innerText(), /Ctrl\+Alt\+↑/)
    assert.match(await option('Ampliar escopo').innerText(), /Alt\+Shift\+↑/)
    if (process.env.MH_CAPTURE_COMMANDS === '1') {
      await page.mouse.move(1, 1)
      await page.screenshot({ path: 'docs/documentos/comandos.png' })
    }
    await search.fill('escopo')
    await search.press('Enter')
    const block = java.slice(java.indexOf('if'), java.indexOf(' else'))
    assert.equal(await selection(), block)
    assert.match(await footer.innerText(), new RegExp('Sel ' + block.length))
    for (const larger of [java.slice(java.indexOf('if'), java.indexOf('\n    }\n}')), java.slice(java.indexOf('void'), -2), java, java]) {
      await page.keyboard.press('Alt+Shift+ArrowUp')
      assert.equal(await selection(), larger)
    }
    for (let i = 0; i < 5; i++) await page.keyboard.press('Alt+Shift+ArrowDown')
    assert.equal(await selection(), '')
    assert.equal(await footer.innerText(), original)
    assert.equal(await root.getByRole('tab').locator('.changed').count(), 0)
    await edit.press('Control+Alt+ArrowDown')
    assert.equal((await text())[4], '            adicionar(pedido);')
    await edit.press('Control+z')
    await page.reload()
    await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
    await click(page.getByRole('tabpanel', { name: 'Arquivos do projeto' }), 'Abrir arquivo Fila.java')
    await click(root, 'Editar')
    await click(root, 'Comandos de edição')
    assert.equal(await menu.getByLabel('Perfil de atalhos').inputValue(), 'blocks')
  })

  test('Comandos do MadEditor em PHP separam a expressão do escopo e mantêm a seleção por aba', async t => {
    const branch = 'if ($ok) { enviar($item); }'
    const doc = '<?php\n' + branch + ' else { sair(); }'
    const { root, edit, page, open, selection, text } = await setup(t, { 'fila.php': doc, 'outro.txt': 'outro' })
    await root.locator('.cm-foldGutter').waitFor()
    await edit.press('ArrowDown')
    for (let i = 0; i < branch.indexOf('item') + 1; i++) await edit.press('ArrowRight')
    await edit.press('Control+Alt+ArrowUp')
    assert.equal(await selection(), branch)
    await open('outro.txt')
    await edit.press('Control+Alt+ArrowUp')
    assert.deepEqual(await text(), ['outro'])
    await root.getByRole('tab', { name: 'fila.php' }).click()
    await edit.press('Control+Alt+ArrowDown')
    assert.equal(await selection(), '')
    await edit.press('Control+i')
    const word = await selection()
    assert.match(word, /^\$?item$/)
    await page.keyboard.press('Alt+Shift+d')
    assert.equal(await selection(), word)
    assert.deepEqual(await text(), doc.replace(word, word + word).split('\n'))
  })

  test('Comandos do MadEditor filtram por nome e atalho e aplicam operações pelo menu de contexto', async t => {
    const { page, edit, search, option, text, selection, menu, footer } = await setup(t, { 'rascunho.txt': 'mel de\nabelha' })
    await edit.locator('.cm-line').first().click({ button: 'right' })
    await search.fill('inexistente')
    await menu.getByText('Nenhum comando encontrado.').waitFor()
    await search.fill('alt+j')
    await search.press('Enter')
    assert.deepEqual(await text(), ['mel de abelha'])
    await edit.press('Home')
    for (let i = 0; i < 3; i++) await edit.press('Shift+ArrowRight')
    assert.match(await footer.innerText(), /Ln 1, Col 4 · Sel 3/)
    await edit.press('F1')
    await search.fill('duplicar selecao')
    await option('Duplicar seleção').click()
    assert.equal(await selection(), 'mel')
    assert.deepEqual(await text(), ['melmel de abelha'])
    await page.keyboard.press('Control+Shift+Enter')
    await page.keyboard.press('Control+Enter')
    assert.deepEqual(await text(), ['', '', 'melmel de abelha'])
    await edit.press('F1')
    await search.fill('mover')
    await search.press('ArrowDown')
    await search.press('Enter')
    assert.deepEqual(await text(), ['', 'melmel de abelha', ''])
    await edit.press('F1')
    await search.press('Escape')
    await menu.waitFor({ state: 'hidden' })
    assert.ok(await edit.evaluate(el => el === document.activeElement))
  })

  test('Comandos do MadEditor isolam o recuo por aba, convertem sob demanda e liberam Tab para navegação', async t => {
    const { root, edit, open, menu, option, footer, text } = await setup(t, { 'um.txt': 'a\n    b', 'dois.txt': '    c' })
    await click(footer, 'Espaços 4')
    await menu.getByLabel('Recuo deste arquivo').selectOption('tabs')
    await menu.getByLabel('Largura').selectOption('2')
    await click(menu, 'Fechar comandos')
    assert.deepEqual(await text(), ['a', '    b'])
    assert.equal(await root.getByRole('tab').locator('.changed').count(), 0)
    await click(root, 'Comandos de edição')
    await option('Converter recuos do arquivo').click()
    assert.deepEqual(await text(), ['a', '\t\tb'])
    await edit.press('Control+z')
    await open('dois.txt')
    await footer.getByText('Espaços 4').waitFor()
    await root.getByRole('tab', { name: 'um.txt' }).click()
    await click(footer, 'Tab 2')
    await menu.getByLabel('Recuo deste arquivo').selectOption('spaces')
    await click(menu, 'Fechar comandos')
    await edit.press('Control+Home')
    await edit.press('End')
    await edit.press('Tab')
    assert.deepEqual(await text(), ['a ', '    b'])
    await edit.press('Control+z')
    await edit.press('Control+a')
    await edit.press('Tab')
    assert.deepEqual(await text(), ['  a', '      b'])
    await edit.press('Shift+Tab')
    assert.deepEqual(await text(), ['a', '    b'])
    await edit.press('Control+m')
    await edit.press('Tab')
    assert.ok(await edit.evaluate(el => el !== document.activeElement))
    assert.deepEqual(await text(), ['a', '    b'])
  })

  test('Comandos do MadEditor no celular selecionam escopo e recuam um bloco por toque', async t => {
    const { page, root, menu, option, text, footer, edit } = await setup(t, { 'teste.py': 'if ok:\n    enviar()\nfim()' }, true)
    await root.locator('.cm-foldGutter').waitFor()
    const keyboard = root.getByRole('button', { name: 'Comandos de edição' })
    await keyboard.tap()
    await option('Ampliar escopo').waitFor()
    if (process.env.MH_CAPTURE_COMMANDS === '1') {
      await page.evaluate(() => document.fonts.ready)
      // Deixa o realce de toque do Chromium desaparecer antes da captura.
      await page.waitForTimeout(400)
      await page.screenshot({ path: 'docs/documentos/celular-comandos.png' })
    }
    assert.ok(await menu.evaluate(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().bottom <= innerHeight))
    await option('Ampliar escopo').tap()
    await footer.getByText(/Sel 19/).waitFor()
    await keyboard.tap()
    await option('Aumentar recuo').tap()
    assert.deepEqual(await text(), ['    if ok:', '        enviar()', 'fim()'])
    await keyboard.tap()
    await option('Mover linhas para baixo').tap()
    assert.deepEqual(await text(), ['fim()', '    if ok:', '        enviar()'])
    assert.ok(await edit.isVisible())
    assert.ok(await footer.evaluate(el => el.scrollWidth <= el.clientWidth))
  })
}
