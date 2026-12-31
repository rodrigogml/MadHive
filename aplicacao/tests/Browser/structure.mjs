import assert from 'node:assert/strict'
import test from 'node:test'

const button = (page, name) => page.getByRole('button', { name, exact: true })
const click = (page, name) => button(page, name).click()
const area = page => page.getByRole('region', { name: /^Texto (original|formatado)$/ })
const text = page => area(page).locator('pre').textContent()
const item = (page, name) => page.getByRole('treeitem', { name, exact: true })
const selected = (page, line) => area(page).locator('.line-highlight[data-line="' + line + '"]').waitFor()
const catalog = 'class Catalogo{constructor(produtos){this.produtos=produtos;}'
  + 'disponiveis(limite){return this.produtos.filter(item => item.estoque >= limite);}'
  + 'resumo(produto){if(produto.estoque > 0){return "Disponível";}else{return "Esgotado";}}'
  + 'total(){return this.produtos.reduce((soma, item) => soma + item.preco, 0);}}'

export function structureTests({ workspace, openFileTool }) {
  async function open(t, name, value, mobile = false) {
    const page = await workspace(t, mobile ? 390 : 1440, mobile ? 844 : 900, mobile)
    const errors = []
    page.on('pageerror', reason => errors.push(reason.message))
    t.after(() => assert.deepEqual(errors, []))
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), mobile ? 'light' : 'dark')
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
      entries: [{ name, type: 'file' }], nextOffset: null, totals: { directories: 0, files: 1 },
    } }))
    await page.route('**/api/projects/mh/files/preview', route => route.fulfill({ json: {
      kind: 'text', text: value, encoding: 'utf-8',
    } }))
    await click(await openFileTool(page), 'Abrir arquivo ' + name)
    await page.getByRole('tabpanel', { name, exact: true }).waitFor()
    return page
  }

  test('Estrutura no celular exibe a dica ao segurar e só abre a árvore no toque curto', async t => {
    const page = await open(t, 'Catalogo.js', catalog, true)
    const toggle = button(page, 'Estrutura')
    const box = await toggle.boundingBox()
    const point = { x: box.x + box.width / 2, y: box.y + box.height / 2 }
    const client = await page.context().newCDPSession(page)
    const tip = page.getByRole('tooltip', { name: 'Estrutura' })
    await client.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [point] })
    try {
      await tip.waitFor()
      const hint = await tip.boundingBox()
      assert.ok(hint.y + hint.height < point.y)
    } finally {
      await client.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
      await client.detach()
    }
    await tip.waitFor({ state: 'hidden' })
    assert.equal(await toggle.getAttribute('aria-expanded'), 'false')
    await toggle.tap()
    await page.getByRole('tree').waitFor()
    assert.equal(await toggle.getAttribute('aria-expanded'), 'true')
  })

  for (const device of ['desktop', 'celular']) {
    test('Estrutura de classes navega, recolhe e retoma o bloco em ambos os modos no ' + device, async t => {
      const mobile = device === 'celular'
      const page = await open(t, 'Catalogo.js', catalog, mobile)
      await area(page).waitFor()
      assert.equal(await button(page, 'Formatado').getAttribute('aria-pressed'), 'true')
      const formatted = await text(page)
      assert.match(formatted, /class Catalogo \{\n  constructor\(produtos\) \{\n    this.produtos = produtos;/)
      await page.waitForFunction(() => [...CSS.highlights.keys()].filter(name => name.startsWith('document-syntax-')).length >= 3)
      await click(page, 'Números de linha')
      await click(page, 'Estrutura')
      const method = item(page, 'resumo(produto)')
      assert.equal(await method.getAttribute('aria-level'), '2')
      const branch = item(page, 'if (produto.estoque > 0)')
      assert.equal(await branch.getAttribute('aria-level'), '3')
      await method.click()
      await selected(page, 8)
      assert.equal(await page.getByRole('tree').isVisible(), !mobile)
      assert.equal(await area(page).evaluate(el => el === document.activeElement), true)
      if (mobile) await click(page, 'Estrutura')
      await page.getByRole('tree').waitFor()
      if (process.env.MH_CAPTURE_DOCUMENTS) {
        await page.evaluate(() => document.fonts.ready)
        await page.mouse.move(0, 0)
        await page.screenshot({ path: 'docs/documentos/' + device + '-estrutura.png', animations: 'disabled' })
      }
      await branch.click()
      await selected(page, 9)
      await click(page, 'Recolher resumo(produto)')
      assert.doesNotMatch(await text(page), /Esgotado/)
      await click(page, 'Mostrar caracteres ocultos')
      await area(page).locator('[data-generated]').first().waitFor()
      await click(page, 'Buscar no texto')
      await page.getByRole('searchbox', { name: 'Buscar no texto' }).fill('Esgotado')
      await page.getByText('1 de 1', { exact: true }).waitFor()
      await page.waitForFunction(() => CSS.highlights.get('document-match')?.size)
      assert.equal(await text(page), formatted)
      await click(page, 'Raw')
      await selected(page, 1)
      assert.equal(await text(page), catalog)
      await area(page).locator('[data-generated]').first().waitFor({ state: 'detached' })
      await click(page, 'Formatado')
      await selected(page, 12)
      await click(page, 'Mostrar caracteres ocultos')
      await page.setViewportSize({ width: mobile ? 320 : 1060, height: 720 })
      assert.equal(await text(page), formatted)
      assert.ok(await page.locator('.document-tools').evaluate(el => el.scrollWidth <= el.clientWidth))
      await area(page).press('Control+a')
      const copy = await area(page).locator('pre').evaluate(pre => {
        const data = new DataTransfer()
        pre.dispatchEvent(new ClipboardEvent('copy', { clipboardData: data, cancelable: true, bubbles: true }))
        return data.getData('text/plain')
      })
      assert.equal(copy, formatted)
    })
  }

  test('Estrutura acompanha a rolagem posterior à seleção e preserva a posição ao minimizar', async t => {
    const file = Array.from({ length: 100 }, (_, i) => 'function tarefa' + i + '(){return ' + i + ';}').join('\n')
    const page = await open(t, 'tarefas.js', file)
    await click(page, 'Estrutura')
    await item(page, 'function tarefa1()').click()
    await selected(page, 4)
    await area(page).evaluate(el => el.scrollTo(0, el.scrollHeight))
    const position = () => area(page).evaluate(el => el.scrollTop)
    const bottom = await position()
    assert.ok(bottom > 1000)
    await click(page, 'Minimizar MadEditor')
    await click(page, 'Ativar MadEditor')
    await page.getByRole('tabpanel', { name: 'tarefas.js', exact: true }).waitFor()
    assert.equal(await position(), bottom)
    await click(page, 'Raw')
    await page.waitForFunction(() => Number(document.querySelector('.line-highlight')?.dataset.line) > 85)
    assert.ok(await position() > 0)
    assert.equal(await text(page), file)
  })

  test('Estrutura JSON Schema expande os ancestrais, filtra e atualiza as posições por versão', async t => {
    const properties = Array.from({ length: 16 }, (_, i) => '"campo' + i + '":{"type":"string"}')
    const original = '{"properties":{' + properties.join(',') + '},"required":["campo1"]}'
    const page = await open(t, 'exemplo.schema.json', original)
    await click(page, 'Estrutura')
    await click(page, 'Recolher blocos')
    assert.equal(await text(page), '{…}')
    await click(page, 'Recolher árvore')
    assert.equal(await page.getByRole('treeitem').count(), 1)
    const input = page.getByRole('searchbox', { name: 'Filtrar estrutura' })
    await input.fill('campo12')
    await item(page, 'campo12').click()
    await selected(page, 39)
    assert.match(await text(page), /"campo12": \{…\}/)
    await input.fill('')
    assert.equal(await item(page, 'campo12').isVisible(), true)
    await click(page, 'Expandir blocos')
    assert.match(await text(page), /"campo12": \{\n      "type": "string"/)
    await click(page, 'Raw')
    assert.equal(await text(page), original)
    await page.route('**/api/projects/mh/files/preview', route => route.fulfill({
      json: { kind: 'text', text: '{"novo":true}' },
    }), { times: 1 })
    await click(page, 'Atualizar')
    await item(page, 'novo').waitFor()
    assert.equal(await item(page, 'campo12').count(), 0)
    assert.equal(await area(page).locator('.line-highlight').count(), 0)
    assert.equal(await text(page), '{"novo":true}')
  })

  test('Estrutura JSONL navega por registros e volta ao registro original', async t => {
    const page = await open(t, 'eventos.jsonl', '{"acao":"abrir"}\n{"acao":"salvar"}')
    await click(page, 'Estrutura')
    await item(page, 'Registro 2').click()
    await selected(page, 4)
    await click(page, 'Raw')
    await selected(page, 2)
  })

  test('Estrutura de CSV trata aspas e conteúdo ativo como células de texto', async t => {
    const value = 'nome;valor\r\n"Uma\nlinha";"=1+1"\r\nÚltima;"<img src=x>"'
    const page = await open(t, 'relatório.csv', value)
    const table = page.getByRole('table', { name: 'relatório.csv' })
    await table.waitFor()
    assert.equal(await table.locator('img').count(), 0)
    assert.deepEqual(await table.locator('td').allTextContents(), ['nome', 'valor', 'Uma\nlinha', '=1+1', 'Última', '<img src=x>'])
    await click(page, 'Estrutura')
    await item(page, '3 · Última').click()
    await table.locator('tr.selected').waitFor()
    await click(page, 'Raw')
    await selected(page, 4)
    assert.equal(await text(page), value.replaceAll('\r\n', '\n'))
  })

  test('Formatado recua para Raw com aviso para código inválido e análise acima do limite', async t => {
    for (const value of ['function x( {', 'x'.repeat(524289)]) {
      const page = await open(t, 'incompleto.js', value)
      await page.locator('.analysis-warning').waitFor()
      assert.equal(await text(page), value)
      assert.equal(await button(page, 'Formatado').count(), 0)
      await click(page, 'Fechar aviso')
      assert.equal(await page.locator('.analysis-warning').count(), 0)
    }
  })
}
