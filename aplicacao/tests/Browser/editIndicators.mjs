import assert from 'node:assert/strict'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const tab = (root, name) => root.getByRole('tab', { name, exact: true })
const entry = root => root.getByRole('textbox', { name: 'Editar texto', exact: true })
const version = 'a'.repeat(64)

async function files(page) {
  const writes = []
  const entries = ['notas.txt', 'guia.txt'].map(name => ({ name, type: 'file', path: '' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({
    json: { entries, nextOffset: null, totals: { directories: 0, files: entries.length } },
  }))
  await page.route('**/api/projects/mh/files/preview', route => route.fulfill({
    headers: { 'X-Edit-Version': version }, json: { kind: 'text', text: 'Olá', encoding: 'utf-8' },
  }))
  await page.route('**/api/projects/mh/files/save', route => {
    const request = route.request()
    const { path, name, text, version } = request.postDataJSON()
    writes.push({ method: request.method(), path, name, text, version })
    return route.fulfill({
      headers: { 'X-Edit-Version': 'b'.repeat(64) }, json: { kind: 'text', text, encoding: 'utf-8' },
    })
  })
  return writes
}

async function indicator(control, dirty) {
  await control.waitFor()
  const dot = control.locator('.changed')
  await dot.waitFor({ state: dirty ? 'visible' : 'detached' })
  assert.equal(await control.getAttribute('aria-description'), dirty ? 'Alterações não salvas' : null)
  assert.equal((await control.getAttribute('title'))?.includes('Alterações não salvas'), dirty)
  if (!dirty) return
  const [color, red] = await dot.evaluate(el => {
    const style = getComputedStyle(el)
    const sample = document.createElement('span')
    sample.style.backgroundColor = style.getPropertyValue('--red')
    return [style.backgroundColor, sample.style.backgroundColor]
  })
  assert.ok(red)
  assert.equal(color, red)
}

async function write(page, editor, text) {
  const input = entry(editor)
  await input.press('Control+a')
  await page.keyboard.insertText(text)
  await editor.getByRole('status').filter({ hasText: 'Alterações não salvas' }).waitFor()
}

export function editIndicatorTests({ workspace, openFileTool, click }) {
  test('Edição no tablet sinaliza só o arquivo alterado, acompanha desfazer e refazer e volta à leitura ao salvar e fechar', async t => {
    const page = await workspace(t, 768, 1024, true)
    await page.evaluate(() => window.madHiveAppearance.save({ theme: 'dark' }))
    const writes = await files(page)
    const panel = await openFileTool(page)
    const editor = page.locator('#window-media-editor')
    const notes = tab(editor, 'notas.txt')
    const task = button(page, 'Ativar Media Editor')
    const shortcut = button(page, 'Media Editor')
    const check = async dirty => {
      await indicator(notes, dirty)
      await indicator(task, dirty)
      await indicator(shortcut, dirty)
    }
    await click(page, 'Fixar painel de ferramentas')
    await click(panel, 'Abrir arquivo notas.txt')
    await click(editor, 'Editar')
    await entry(editor).waitFor()
    await check(false)
    const text = 'Olá, equipe!'
    await write(page, editor, text)
    await check(true)
    await click(editor, 'Desfazer')
    await check(false)
    assert.equal(await entry(editor).textContent(), 'Olá')
    await click(editor, 'Refazer')
    await check(true)
    assert.equal(await entry(editor).textContent(), text)

    await click(panel, 'Abrir arquivo guia.txt')
    await indicator(tab(editor, 'guia.txt'), false)
    await check(true)
    await click(editor, 'Listar abas')
    const list = page.getByRole('dialog', { name: 'Abas abertas' })
    await indicator(button(list, 'notas.txt'), true)
    await indicator(button(list, 'guia.txt'), false)
    await click(list, 'notas.txt')
    assert.equal(await entry(editor).textContent(), text)
    assert.deepEqual(writes, [])
    await click(editor, 'Salvar e fechar')
    await button(editor, 'Editar').waitFor()
    await check(false)
    assert.equal(await notes.getAttribute('aria-selected'), 'true')
    assert.equal(await editor.getByRole('region', { name: 'Texto original' }).locator('pre').textContent(), text)
    assert.deepEqual(writes, [{ method: 'POST', path: '', name: 'notas.txt', text, version }])
  })

  test('Edição no celular mantém o rascunho e os pontos vermelhos na rotação e limpa os indicadores após salvar', async t => {
    const page = await workspace(t, 390, 844, true)
    await page.evaluate(() => window.madHiveAppearance.save({ theme: 'light' }))
    const writes = await files(page)
    const editor = page.locator('#window-media-editor')
    const bar = page.getByRole('navigation', { name: 'Navegação inferior' })
    const windows = button(bar, 'Janelas abertas')
    const shortcut = button(bar, 'Media Editor')
    const notes = tab(editor, 'notas.txt')
    await click(await openFileTool(page), 'Abrir arquivo notas.txt')
    await click(editor, 'Editar')
    const lines = [
      'Olá, equipe!', '', 'Notas da revisão', '',
      '• Conferir os títulos do guia.',
      '• Revisar os exemplos da busca.',
      '• Testar a leitura no celular.',
      '', 'Próximo passo', '',
      'Publicar o guia após a revisão.',
    ]
    await write(page, editor, lines[0])
    for (const line of lines.slice(1)) {
      await entry(editor).press('Enter')
      if (line) await page.keyboard.insertText(line)
    }
    await click(editor, 'Números de linha')
    await indicator(notes, true)
    await indicator(windows, true)
    await indicator(shortcut, true)
    if (process.env.MH_CAPTURE_EDIT === '1') {
      await page.mouse.move(1, 1)
      await page.evaluate(() => document.fonts.ready)
      await page.screenshot({ path: 'docs/documentos/celular-edicao.png', animations: 'disabled' })
    }
    await windows.tap()
    const sheet = page.locator('#window-sheet')
    await indicator(button(sheet, 'Media Editor'), true)
    await click(sheet, 'Media Editor')
    await page.setViewportSize({ width: 844, height: 390 })
    await indicator(button(page, 'Ativar Media Editor'), true)
    await indicator(button(page, 'Media Editor'), true)
    await page.setViewportSize({ width: 390, height: 844 })
    await indicator(windows, true)
    await indicator(shortcut, true)
    await indicator(notes, true)
    assert.deepEqual(writes, [])
    await click(editor, 'Salvar')
    await editor.getByText('Alterações salvas.', { exact: true }).waitFor()
    await entry(editor).waitFor()
    await indicator(notes, false)
    await indicator(windows, false)
    await indicator(shortcut, false)
    assert.deepEqual(writes, [{ method: 'POST', path: '', name: 'notas.txt', text: lines.join('\n'), version }])
  })

  test('Edição de Projetos sinaliza a janela na tarefa e no seletor móvel sem marcar o Media Editor', async t => {
    const page = await workspace(t, 768, 1024, true)
    await click(page, 'Abrir menu')
    await click(page, 'Configurações')
    await click(page, 'Projetos')
    const projects = page.locator('#window-projects')
    await button(projects, 'Recarregar').waitFor()
    const name = projects.getByLabel('Nome do projeto', { exact: true })
    const original = await name.inputValue()
    assert.equal(original, 'MadHive')
    await name.fill('MadHive em revisão')
    await indicator(button(page, 'Ativar Projetos'), true)
    await indicator(button(page, 'Media Editor'), false)
    await page.setViewportSize({ width: 390, height: 844 })
    const windows = button(page, 'Janelas abertas')
    await indicator(windows, true)
    await indicator(button(page, 'Media Editor'), false)
    await windows.tap()
    const sheet = page.locator('#window-sheet')
    await indicator(button(sheet, 'Projetos'), true)
    await click(sheet, 'Projetos')
    await name.fill(original)
    await indicator(windows, false)
    await page.setViewportSize({ width: 768, height: 1024 })
    await indicator(button(page, 'Ativar Projetos'), false)
  })
}
