import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const click = (root, name) => button(root, name).click()
const article = page => page.locator('.markdown-viewer:visible')
const source = page => page.getByRole('region', { name: 'Texto original' })
const tasks = page => page.locator('.window-tasks button')
const editor = page => page.locator('#window-media-editor')
const tab = (page, name) => editor(page).getByRole('tab', { name, exact: true })
const documentPanel = (page, name) => editor(page).getByRole('tabpanel', { name, exact: true })
const tabList = page => page.getByRole('dialog', { name: 'Abas abertas', exact: true })

async function assertEditorIcon(root) {
  const icon = root.locator('svg.mh-media-editor')
  await icon.waitFor()
  assert.equal(await icon.getAttribute('fill'), 'currentColor')
  assert.ok(await icon.evaluate(svg => getComputedStyle(svg).fill === getComputedStyle(svg).color))
}

async function restoreEditor(page) {
  await click(page, 'Minimizar Media Editor')
  await editor(page).waitFor({ state: 'hidden' })
  if (page.viewportSize().width < 640) {
    await click(page, 'Janelas abertas')
    await click(page.locator('#window-sheet'), 'Media Editor')
  } else await click(page, 'Ativar Media Editor')
  await editor(page).waitFor()
}

const guide = `# Guia do projeto

Esta pasta reúne os documentos do projeto. Consulte o [manual em PDF](manual.pdf) ou leia as [notas da equipe](notas.txt).

> [!TIP]
> Use o botão **Raw** para consultar o Markdown original.

## Documentos

| Documento | Conteúdo |
| --- | --- |
| [Guia de navegação](docs/Guia.md#navegação) | Atalhos e gestos |
| [Notas da equipe](notas.txt) | Decisões do projeto |
| [Manual](manual.pdf) | Material de referência |

## Próximos passos

- [x] Conferir os documentos
- [ ] Ler as [orientações](#orientações)

![Menu do projeto](menu.png)

## Orientações

Consulte o responsável pelo projeto em caso de dúvida.
`

// A marcação é produzida pelo conversor do servidor, inclusive links e imagens inertes.
function markdown(path, text) {
  const html = execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    echo (new App\Project\Service\ProjectMarkdownRenderer($argv[1]))->convert(stream_get_contents(STDIN));
  `, path], { input: text, encoding: 'utf8' })
  return { kind: 'markdown', text, html }
}

async function documents(page) {
  const reads = []
  const files = new Map([
    ['Guia.md', markdown('', guide)],
    ['docs/Guia.md', markdown('docs', '# Guia de navegação\n\n' + 'Introdução.\n\n'.repeat(50) + '## Navegação\n\n[Início](../Guia.md)')],
    ['notas.txt', { kind: 'text', text: 'Primeira linha\r\n\tAção <b>sem HTML</b>\n\n' + 'Decisão registrada.\n'.repeat(100) }],
    ['requirements.txt', { kind: 'text', text: 'pytest' }],
  ])
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  const entries = ['Guia.md', 'manual.pdf', 'notas.txt', 'menu.png', 'requirements.txt'].map(name => ({ name, type: 'file' }))
  await page.route('**/api/projects/mh/files?**', route => {
    const search = new URL(route.request().url()).searchParams.get('q')
    const matches = search ? ['', 'docs'].map(path => ({ name: 'Guia.md', path, type: 'file' })) : entries
    return route.fulfill({ json: { entries: matches, nextOffset: null, totals: { directories: 0, files: matches.length } } })
  })
  await page.route('**/api/projects/mh/files/preview', route => {
    const request = route.request()
    assert.equal(request.method(), 'POST')
    assert.equal(request.headers()['x-csrf-token'], 'test-token')
    const { path, name } = request.postDataJSON()
    const key = path ? path + '/' + name : name
    reads.push(key)
    if (key === 'menu.png') return route.fulfill({ path: 'docs/conhecimento/menu.png' })
    if (key === 'manual.pdf') return route.fulfill({ path: 'tests/Fixtures/documents.pdf', contentType: 'application/pdf' })
    const json = files.get(key)
    return json ? route.fulfill({ json }) : route.fulfill({ status: 404, json: { message: 'Arquivo indisponível.' } })
  })
  return { files, reads, errors }
}

async function capture(page, name) {
  if (!process.env.MH_CAPTURE_DOCUMENTS) return
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: 'docs/documentos/' + name + '.png', animations: 'disabled' })
}

export function documentTests({ workspace, openFileTool, systemBack, assertFileIcon }) {
  test('Estrutura do Markdown usa as âncoras de títulos repetidos também no Raw', async t => {
    const page = await workspace(t, 1440, 900)
    const { files, errors } = await documents(page)
    const text = '# Notas\r\n\r\n## Revisão\r\n\r\nPrimeira\r\n\r\n## Revisão\r\n\r\nSegunda'
    files.set('Guia.md', markdown('', text))
    await click(await openFileTool(page), 'Abrir arquivo Guia.md')
    await click(page, 'Estrutura')
    const items = page.getByRole('treeitem', { name: 'Revisão', exact: true })
    assert.equal(await items.count(), 2)
    await items.last().click()
    await article(page).locator('[data-document-heading="revisão-1"]:focus').waitFor()
    await click(page, 'Raw')
    await source(page).locator('.line-highlight[data-line="7"]').waitFor()
    await click(page, 'Recolher Notas')
    assert.doesNotMatch(await source(page).locator('pre').textContent(), /Primeira/)
    await items.first().click()
    await source(page).locator('.line-highlight[data-line="3"]').waitFor()
    assert.match(await source(page).locator('pre').textContent(), /Primeira/)
    await click(page, 'Visualização')
    await article(page).locator('[data-document-heading="revisão"]:focus').waitFor()
    assert.deepEqual(errors, [])
  })

  test('Texto original preserva seleção, busca e cópia com ¶, quebras mistas e tabulações', async t => {
    const page = await workspace(t, 1440, 900)
    const { files, errors } = await documents(page)
    const original = 'Ação  \r\n\tduas\u00a0palavras\u200b\n3\ração'
    files.set('notas.txt', { kind: 'text', text: original })
    const panel = await openFileTool(page)
    await click(panel, 'Abrir arquivo notas.txt')
    const area = source(page)
    await area.waitFor()
    const marks = button(page, 'Mostrar caracteres ocultos')
    assert.equal(await marks.getAttribute('aria-pressed'), 'false')
    await marks.press('Space')
    await area.locator('[data-mark=TAB]').waitFor()
    const signs = () => area.locator('[data-mark]').evaluateAll(items => items.map(item => item.dataset.mark))
    const expected = ['SPACE', 'SPACE', 'CRLF', 'TAB', 'NBSP', 'ZWSP', 'LF', 'CR']
    assert.deepEqual(await signs(), expected)
    const copy = () => area.locator('pre').evaluate(pre => {
      const data = new DataTransfer()
      pre.dispatchEvent(new ClipboardEvent('copy', { clipboardData: data, cancelable: true, bubbles: true }))
      return data.getData('text/plain')
    })
    await area.press('Control+a')
    assert.equal(await copy(), original)
    await area.locator('pre').evaluate(pre => window.getSelection().setBaseAndExtent(pre.firstChild, 4, pre.firstChild, 12))
    assert.equal(await copy(), '  \r\n\tduas')
    await click(page, 'Quebrar linhas')
    await restoreEditor(page)
    await area.locator('[data-mark=TAB]').waitFor()
    assert.equal(await marks.getAttribute('aria-pressed'), 'true')
    assert.deepEqual(await signs(), expected)
    await page.keyboard.press('Control+f')
    const search = page.getByRole('searchbox', { name: 'Buscar no texto' })
    await search.fill('·')
    await page.getByText('Nenhum resultado', { exact: true }).waitFor()
    await search.fill('ação')
    const found = () => page.evaluate(() => [...CSS.highlights.get('document-match')][0].toString())
    await page.getByText('1 de 2', { exact: true }).waitFor()
    assert.equal(await found(), 'Ação')
    await search.press('Enter')
    await page.getByText('2 de 2', { exact: true }).waitFor()
    assert.equal(await found(), 'ação')
    await search.press('Shift+Enter')
    assert.equal(await found(), 'Ação')
    await search.press('Control+g')
    const line = page.getByRole('spinbutton', { name: 'Número da linha' })
    await line.fill('5')
    await line.press('Enter')
    await page.getByText('Linha não encontrada.').waitFor()
    await line.fill('4')
    await line.press('Enter')
    await area.locator('.line-highlight[data-line="4"]').waitFor()
    assert.equal(await area.locator('.numbers span').last().textContent(), '4')
    await line.press('Escape')
    assert.equal(await line.isVisible(), false)
    assert.equal(await area.isVisible(), true)
    assert.deepEqual(errors, [])
  })

  test('Texto original mantém a posição após rolar além da busca e mostra o terminador final', async t => {
    const page = await workspace(t, 1280, 800)
    const { files, errors } = await documents(page)
    files.set('notas.txt', { kind: 'text', text: 'Introdução\n' + 'Exemplo\n'.repeat(300) })
    await click(await openFileTool(page), 'Abrir arquivo notas.txt')
    const area = source(page)
    await area.waitFor()
    await click(page, 'Mostrar caracteres ocultos')
    await click(page, 'Buscar no texto')
    await page.getByRole('searchbox', { name: 'Buscar no texto' }).fill('Introdução')
    await page.getByText('1 de 1', { exact: true }).waitFor()
    await area.evaluate(el => el.scrollTo(0, 1200))
    await restoreEditor(page)
    assert.equal(await area.evaluate(el => el.scrollTop), 1200)
    await click(page, 'Ir para linha')
    await page.getByRole('spinbutton', { name: 'Número da linha' }).fill('301')
    await click(page, 'Ir')
    await area.locator('.line-highlight[data-line="301"]').waitFor()
    await page.waitForFunction(() => document.querySelector('.numbers span:last-child')?.textContent === '301')
    assert.equal(await area.locator('[data-mark="LF"]').count(), await area.locator('.numbers span').count())
    assert.deepEqual(errors, [])
  })

  for (const [device, width, height] of [['celular', 390, 844], ['tablet', 768, 1024], ['desktop', 1440, 900]]) {
    test('Texto original em código com busca, marcas e numeração no ' + device, async t => {
      const page = await workspace(t, width, height, device !== 'desktop')
      const { files, errors } = await documents(page)
      const name = 'relatorio.py'
      const text = [
        'from pathlib import Path', '', '',
        'def contar_linhas(pasta):',
        '    arquivos = pasta.glob("*.txt")',
        '    for arquivo in arquivos:',
        '        with arquivo.open(encoding="utf-8") as entrada:',
        '            linhas = sum(1 for linha in entrada if linha.strip())',
        '        print(f"{arquivo.name} — {linhas} linhas")', '', '',
        'if __name__ == "__main__":',
        '    contar_linhas(Path("documentos"))', '',
      ].join('\r\n')
      files.set(name, { kind: 'text', text, encoding: 'utf-8' })
      await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
        entries: [{ name, type: 'file' }], nextOffset: null, totals: { directories: 0, files: 1 },
      } }))
      await page.evaluate(theme => window.madHiveAppearance.save({ theme }), device === 'desktop' ? 'dark' : 'light')
      const panel = await openFileTool(page)
      await click(panel, 'Abrir arquivo ' + name)
      const area = source(page)
      await click(page, 'Raw')
      await area.waitFor()
      await click(page, 'Números de linha')
      await click(page, 'Mostrar caracteres ocultos')
      await click(page, 'Buscar no texto')
      await page.getByRole('searchbox', { name: 'Buscar no texto' }).fill('contar_linhas')
      await page.getByText('1 de 2', { exact: true }).waitFor()
      await area.locator('[data-mark="CRLF"]').first().waitFor()
      assert.equal(await area.locator('pre').textContent(), text.replaceAll('\r\n', '\n'))
      if (width > 640) assert.equal(await area.locator('[data-mark="CRLF"]').count(), 13)
      assert.equal(await page.locator('.document-tools, .navigate, .statusbar, .text-viewer')
        .evaluateAll(items => items.every(item => item.scrollWidth <= item.clientWidth)), true)
      await capture(page, device + '-texto')
      await click(page, 'Próxima ocorrência')
      await page.getByText('2 de 2', { exact: true }).waitFor()
      assert.deepEqual(errors, [])
    })
  }

  test('Documentos preservam o ícone de cada arquivo nas abas e o do Media Editor na tarefa única nos dois temas', async t => {
    const page = await workspace(t, 1440, 900)
    const { errors } = await documents(page)
    const panel = await openFileTool(page)
    await click(page, 'Fixar painel de ferramentas')
    const files = [
      ['Guia.md', 'markdown-document'],
      ['manual.pdf', 'pdf-document'],
      ['notas.txt', 'text-document'],
      ['requirements.txt', 'dependency-manifest'],
    ]
    for (const [name] of files) {
      await click(panel, 'Abrir arquivo ' + name)
      await documentPanel(page, name).waitFor()
      assert.equal(await tab(page, name).getAttribute('aria-selected'), 'true')
    }
    await source(page).getByText('pytest').waitFor()
    await editor(page).getByRole('heading', { name: 'Media Editor', exact: true }).waitFor()
    assert.equal(await tasks(page).count(), 1)
    assert.equal(await editor(page).getByRole('tab').count(), files.length)
    for (const theme of ['light', 'dark']) {
      await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
      await assertEditorIcon(editor(page).locator('.window-header'))
      await assertEditorIcon(button(page, 'Ativar Media Editor'))
      for (const [name, id] of files) {
        await assertFileIcon(button(panel, name), id)
        await assertFileIcon(tab(page, name), id)
      }
      await click(editor(page), 'Listar abas')
      for (const [name, id] of files) await assertFileIcon(button(tabList(page), name), id)
      await page.keyboard.press('Escape')
      await tabList(page).waitFor({ state: 'hidden' })
    }
    assert.deepEqual(errors, [])
  })

  test('Documentos preservam seleção, leitura, vínculos e abas homônimas no painel fixado', async t => {
    const page = await workspace(t, 1440, 900)
    const { reads, errors } = await documents(page)
    const panel = await openFileTool(page)
    await click(page, 'Fixar painel de ferramentas')
    const row = button(panel, 'Guia.md')
    await row.click()
    assert.deepEqual(reads, [])
    await click(panel, 'Selecionar itens')
    await row.dblclick()
    assert.equal(await tasks(page).count(), 0)
    await click(panel, 'Selecionar itens')
    await row.dblclick()
    await article(page).locator('.markdown-alert-tip').waitFor()
    assert.equal(await panel.isVisible(), true)
    assert.equal(await button(panel, 'Abrir arquivo menu.png').count(), 1)
    const image = article(page).getByAltText('Menu do projeto')
    await image.scrollIntoViewIfNeeded()
    await page.waitForFunction(() => document.querySelector('.markdown-body img')?.naturalWidth > 0)
    await article(page).evaluate(el => el.scrollTo(0, 0))
    await article(page).getByRole('link', { name: 'orientações' }).click()
    await page.locator('[data-document-heading="orientações"]:focus').waitFor()
    assert.equal(await tasks(page).count(), 1)
    await article(page).evaluate(el => el.scrollTo(0, 0))
    await article(page).getByRole('link', { name: 'Guia de navegação' }).click()
    await page.locator('[data-document-heading="navegação"]:focus').waitFor()
    assert.ok(await article(page).evaluate(el => el.scrollTop > 0))
    assert.equal(await tasks(page).count(), 1)
    assert.equal(await editor(page).getByRole('tab').count(), 2)
    assert.equal(await tab(page, 'Guia.md').getAttribute('aria-selected'), 'false')
    assert.equal(await tab(page, 'docs/Guia.md').getAttribute('aria-selected'), 'true')
    await restoreEditor(page)
    await documentPanel(page, 'docs/Guia.md').waitFor()
    await tab(page, 'Guia.md').click()
    await click(page, 'Raw')
    assert.equal(await source(page).locator('pre').textContent(), guide)
    await row.press('Enter')
    assert.equal(await source(page).isVisible(), true)
    assert.equal(await editor(page).getByRole('tab').count(), 2)
    await click(page, 'Visualização')
    assert.deepEqual(reads, ['Guia.md', 'menu.png', 'docs/Guia.md'])
    await click(editor(page), 'Listar abas')
    await tabList(page).getByRole('searchbox').fill('DOCS/')
    assert.equal(await button(tabList(page), 'Guia.md').count(), 0)
    await click(tabList(page), 'docs/Guia.md')
    assert.ok(await article(page).evaluate(el => el.scrollTop > 0))
    await click(page, 'Fechar projeto')
    assert.equal(await tasks(page).count(), 0)
    assert.equal(await page.locator('.document-window').count(), 0)
    assert.deepEqual(errors, [])
  })

  test('Documentos em texto mantêm a leitura até Atualizar e permitem baixar o original', async t => {
    const page = await workspace(t, 1440, 900)
    const { reads, files, errors } = await documents(page)
    const panel = await openFileTool(page)
    await button(panel, 'notas.txt').click({ button: 'right' })
    await click(panel, 'Abrir')
    const text = source(page)
    await text.waitFor()
    assert.equal(await panel.isVisible(), false)
    assert.equal(await text.locator('b').count(), 0)
    assert.ok((await text.textContent()).includes('\tAção <b>sem HTML</b>'))
    await click(page, 'Números de linha')
    await text.locator('.numbers span').first().waitFor()
    const positions = await text.locator('.numbers span').evaluateAll(rows => rows.slice(0, 5).map(row => row.offsetTop))
    assert.equal(positions.length, 5)
    assert.ok(positions.slice(1).every((y, index) => y > positions[index]))
    await click(page, 'Quebrar linhas')
    await text.evaluate(el => el.scrollTo(0, 500))
    files.delete('notas.txt')
    await restoreEditor(page)
    assert.equal(await text.evaluate(el => el.scrollTop), 500)
    assert.deepEqual(reads, ['notas.txt'])
    await click(page, 'Atualizar')
    await page.getByText(/A versão anterior permanece aberta/).waitFor()
    assert.ok((await text.textContent()).includes('Primeira linha'))
    files.set('notas.txt', { kind: 'text', text: '' })
    await click(page, 'Tentar novamente')
    await page.getByText('Este arquivo está vazio.').waitFor()
    await page.route('**/api/projects/mh/files/download', route => {
      assert.deepEqual(route.request().postDataJSON(), { path: '', items: ['notas.txt'] })
      return route.fulfill({ body: 'última versão' })
    })
    const downloaded = page.waitForEvent('download')
    await click(page, 'Baixar')
    assert.equal(await readFile(await (await downloaded).path(), 'utf8'), 'última versão')
    await click(page, 'Fechar notas.txt')
    await editor(page).getByRole('heading', { name: 'Nenhum arquivo aberto' }).waitFor()
    assert.equal(await editor(page).getByRole('tab').count(), 0)
    assert.equal(await editor(page).locator('.document-window').count(), 0)
    assert.equal(await tasks(page).count(), 1)
    await click(page, 'Fechar Media Editor')
    assert.equal(await tasks(page).count(), 0)
    assert.deepEqual(errors, [])
  })

  test('Documentos recusados permitem baixar, tentar novamente e fechar sem deixar respostas em outra aba', async t => {
    const page = await workspace(t, 1440, 900)
    const { files, errors } = await documents(page)
    const panel = await openFileTool(page)
    const endpoint = '**/api/projects/mh/files/preview'
    await page.route(endpoint, route => route.fulfill({ status: 413, json: { message: 'Acima do limite de leitura.' } }), { times: 1 })
    await click(panel, 'Abrir arquivo notas.txt')
    const opened = documentPanel(page, 'notas.txt')
    await opened.getByText('Acima do limite de leitura.').waitFor()
    assert.ok(await button(opened, 'Baixar').isEnabled())
    await click(opened, 'Tentar novamente')
    await source(page).waitFor()
    const started = page.waitForRequest(endpoint)
    const aborted = page.waitForEvent('requestfailed', request => request.url().endsWith('/files/preview'))
    let delayed
    await page.route(endpoint, route => { delayed = route }, { times: 1 })
    await click(opened, 'Atualizar')
    await started
    await click(page, 'Fechar notas.txt')
    await aborted
    await delayed.fulfill({ json: { kind: 'text', text: 'Leitura encerrada' } })
    files.set('notas.txt', { kind: 'text', text: 'Versão mais recente' })
    await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
    await button(panel, 'notas.txt').press('Enter')
    await source(page).getByText('Versão mais recente').waitFor()
    assert.equal(await tasks(page).count(), 1)
    assert.deepEqual(errors, [])
  })

  test('Documentos no celular abrem por toque duplo e retomam a pesquisa e a aba anterior', async t => {
    const page = await workspace(t, 390, 844, true)
    const { reads, errors } = await documents(page)
    const panel = await openFileTool(page)
    await click(panel, 'Buscar arquivos')
    await panel.getByRole('searchbox').fill('Guia')
    await panel.getByLabel('Local da busca').selectOption('project')
    const target = button(panel, 'docs/Guia.md')
    await target.tap()
    await assertFileIcon(target, 'markdown-document')
    assert.deepEqual(reads, [])
    await target.tap()
    await article(page).getByRole('heading', { name: 'Guia de navegação' }).waitFor()
    assert.equal(await panel.isVisible(), false)
    await click(page, 'Ferramentas')
    await click(page, 'Arquivos do projeto')
    assert.equal(await panel.getByRole('searchbox').inputValue(), 'Guia')
    assert.equal(await target.getAttribute('aria-pressed'), 'true')
    await click(panel, 'Abrir arquivo Guia.md')
    await article(page).locator('table').waitFor()
    await systemBack(page)
    await article(page).getByRole('heading', { name: 'Guia de navegação' }).waitFor()
    await click(page, 'Janelas abertas')
    const windows = page.locator('#window-sheet')
    await assertEditorIcon(button(windows, 'Media Editor'))
    assert.equal(await windows.locator('.choice').count(), 1)
    await click(windows, 'Media Editor')
    await documentPanel(page, 'docs/Guia.md').waitFor()
    await click(editor(page), 'Listar abas')
    for (const path of ['Guia.md', 'docs/Guia.md']) {
      await assertFileIcon(button(tabList(page), path), 'markdown-document')
    }
    await button(tabList(page), 'Guia.md').tap()
    await article(page).locator('table').waitFor()
    await page.setViewportSize({ width: 844, height: 390 })
    await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
    const tablet = page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
    assert.equal(await tablet.getByRole('searchbox').inputValue(), 'Guia')
    assert.equal(await button(tablet, 'docs/Guia.md').getAttribute('aria-pressed'), 'true')
    await page.setViewportSize({ width: 390, height: 844 })
    await article(page).locator('table').waitFor()
    await click(page, 'Ferramentas')
    await click(page, 'Arquivos do projeto')
    assert.equal(await panel.getByRole('searchbox').inputValue(), 'Guia')
    assert.equal(await target.getAttribute('aria-pressed'), 'true')
    assert.equal(reads.filter(path => path.endsWith('.md')).length, 2)
    assert.deepEqual(errors, [])
  })

  for (const [device, width, height] of [['celular', 390, 844], ['tablet', 768, 1024], ['desktop', 1440, 900]]) {
    test('Documentos em Markdown e PDF no ' + device + ' preservam zoom e página em ambos os temas', async t => {
      const page = await workspace(t, width, height, width < 1024)
      const { errors, reads } = await documents(page)
      const panel = await openFileTool(page)
      if (width === 1440) await click(page, 'Fixar painel de ferramentas')
      await click(panel, 'Abrir arquivo Guia.md')
      await article(page).getByRole('heading', { name: 'Guia do projeto' }).waitFor()
      for (const theme of ['light', 'dark']) {
        await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
        assert.equal(await article(page).evaluate(el => el.scrollWidth <= el.clientWidth), true)
        const task = article(page).getByRole('checkbox').first()
        assert.ok(await task.isDisabled())
        assert.ok((await task.boundingBox()).width < 24)
        await capture(page, device + '-' + theme)
      }
      await click(page, 'Raw')
      await click(page, 'Números de linha')
      await source(page).locator('.numbers span').first().waitFor()
      assert.equal(await page.locator('.document-tools').evaluate(el => el.scrollWidth <= el.clientWidth), true)
      await capture(page, device + '-raw')
      await click(page, 'Visualização')
      await article(page).getByRole('link', { name: 'manual em PDF' }).click()
      const pdf = page.getByRole('region', { name: 'Páginas do PDF' })
      const current = page.getByRole('spinbutton', { name: 'Página atual' })
      await pdf.getByText('MadHive PDF - Pagina 1', { exact: true }).waitFor()
      const backgrounds = () => pdf.evaluate(scroll => [
        scroll.closest('.stage'), scroll.closest('.pdf-body'), scroll.querySelector('.page'),
      ].map(element => getComputedStyle(element).backgroundColor))
      const [darkStage, darkReader] = await backgrounds()
      assert.equal(darkReader, darkStage)
      assert.ok(await pdf.locator('canvas').count() < 12)
      assert.equal(await page.locator('.pdf-tools').evaluate(el => el.scrollWidth <= el.clientWidth), true)
      await click(page, 'Próxima página')
      assert.equal(await current.inputValue(), '2')
      await current.fill('8')
      await current.press('Enter')
      await pdf.getByText('MadHive PDF - Pagina 8', { exact: true }).waitFor()
      await click(page, 'Aumentar zoom')
      const zoom = page.locator('.pdf-tools span').last()
      const previous = await zoom.textContent()
      await tab(page, 'Guia.md').click()
      await article(page).waitFor()
      await tab(page, 'manual.pdf').click()
      assert.equal(await current.inputValue(), '8')
      assert.equal(await zoom.textContent(), previous)
      await restoreEditor(page)
      await documentPanel(page, 'manual.pdf').waitFor()
      assert.equal(await current.inputValue(), '8')
      assert.equal(await zoom.textContent(), previous)
      await click(page, 'Ajustar à largura')
      await page.evaluate(() => window.madHiveAppearance.save({ theme: 'light' }))
      await pdf.locator('.page[data-page-number="8"] canvas').first().waitFor()
      assert.deepEqual(await backgrounds(), ['rgb(240, 242, 245)', 'rgb(247, 248, 250)', 'rgb(255, 255, 255)'])
      await capture(page, device + '-pdf')
      if (device === 'desktop') {
        await page.route('**/api/projects/mh/files/preview', route =>
          route.fulfill({ body: '%PDF-1.7\n', contentType: 'application/pdf' }), { times: 1 })
        await click(documentPanel(page, 'manual.pdf'), 'Atualizar')
        await page.getByText(/A versão anterior continua aberta/).waitFor()
        assert.equal(await current.inputValue(), '8')
        await pdf.getByText('MadHive PDF - Pagina 8', { exact: true }).waitFor()
      }
      await click(page, 'Fechar manual.pdf')
      await article(page).waitFor()
      assert.equal(await tab(page, 'Guia.md').getAttribute('aria-selected'), 'true')
      assert.equal(reads.filter(path => path === 'manual.pdf').length, 1)
      assert.deepEqual(errors, [])
    })
  }
}
