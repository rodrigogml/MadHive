import assert from 'node:assert/strict'
import test from 'node:test'

const preview = '**/api/projects/mh/files/preview'
const button = (root, name) => root.getByRole('button', { name, exact: true })
const click = (root, name) => button(root, name).click()
const source = page => page.getByRole('region', { name: 'Texto original' })
const encoding = page => page.getByRole('combobox', { name: 'Codificação do texto' })

// A linha 3 e sua primeira ocorrência de “transição” atravessam a borda entre os dois primeiros trechos.
const parts = ['Início 🐝\r\nsegunda\ntran', 'sição\r\nquarta\r\nquinta\n', 'sexta\nsétima\n', 'oitava\nTRANSIÇÃO final']
const size = Buffer.byteLength(parts.join(''))
const sections = parts.map((text, index) => {
  const start = Buffer.byteLength(parts.slice(0, index).join(''))
  return { kind: 'text', encoding: 'utf-8', text, page: { start, end: start + Buffer.byteLength(text), size, version: 'v1' } }
})

async function files(page, names) {
  const entries = names.map(name => ({ name, type: 'file' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({
    json: { entries, nextOffset: null, totals: { files: entries.length, directories: 0 } },
  }))
}

async function expectSection(page, from, to = from) {
  const expected = parts.slice(from, to + 1).join('').replaceAll('\r\n', '\n')
  await page.getByTitle('Bytes ' + (sections[from].page.start + 1) + ' a ' + sections[to].page.end + ' de ' + size).waitFor()
  assert.equal(await source(page).locator('pre').textContent(), expected)
}

export function documentSectionTests({ workspace, openFileTool }) {
  async function openLog(t, phone = false) {
    const page = await workspace(t, phone ? 390 : 1440, phone ? 844 : 900, phone)
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    t.after(() => assert.deepEqual(errors, []))
    await files(page, ['app.log'])
    const reads = []
    await page.route(preview, route => {
      const { path, name, paged, offset, before, version } = route.request().postDataJSON()
      assert.equal(name, 'app.log')
      assert.equal(path, '')
      assert.equal(paged, true)
      if (reads.length) assert.equal(version, 'v1')
      assert.ok(before === undefined || offset === undefined)
      const index = sections.findIndex(({ page }) => before === undefined ? page.start === (offset ?? 0) : page.end === before)
      assert.ok(index >= 0, 'A posição precisa corresponder a um limite de trecho em bytes')
      reads.push(before === undefined ? { offset: offset ?? 0 } : { before })
      return route.fulfill({ json: sections[index] })
    })
    await click(await openFileTool(page), 'Abrir arquivo app.log')
    await expectSection(page, 0)
    return { page, reads }
  }

  test('Leitor por trechos navega pelos botões e localiza uma linha absoluta depois de ir ao fim', async t => {
    const { page, reads } = await openLog(t)
    assert.ok(await button(page, 'Trecho anterior').isDisabled())
    await click(page, 'Próximo trecho')
    await expectSection(page, 1)
    await click(page, 'Trecho anterior')
    await expectSection(page, 0)
    await click(page, 'Números de linha')
    await click(page, 'Fim do arquivo')
    await expectSection(page, 3)
    assert.ok(await button(page, 'Próximo trecho').isDisabled())
    await page.getByText(/Linhas do trecho/).waitFor()
    await click(page, 'Ir para linha')
    const line = page.getByRole('spinbutton', { name: 'Número da linha' })
    await line.fill('5')
    await line.press('Enter')
    await source(page).locator('.line-highlight[data-line="5"]').waitFor()
    await expectSection(page, 1)
    await source(page).locator('.numbers').getByText('5', { exact: true }).waitFor()
    assert.deepEqual(await source(page).locator('.numbers span').allTextContents(), ['3', '4', '5'])
    await click(page, 'Início do arquivo')
    await expectSection(page, 0)
    assert.deepEqual(reads, [
      { offset: 0 }, { offset: sections[0].page.end }, { before: sections[1].page.start }, { before: size },
      { offset: 0 }, { offset: sections[0].page.end }, { offset: 0 },
    ])
  })

  test('Leitor por trechos busca nos dois sentidos e destaca uma ocorrência dividida no celular', async t => {
    const { page, reads } = await openLog(t, true)
    await click(page, 'Buscar no texto')
    const search = page.getByRole('searchbox', { name: 'Buscar no texto' })
    await search.fill('transição')
    await search.press('Enter')
    await expectSection(page, 0, 1)
    const highlighted = () => page.evaluate(() => [...CSS.highlights.get('document-match')].map(range => range.toString()))
    assert.deepEqual(await highlighted(), ['transição'])
    await click(page, 'Próxima ocorrência')
    await expectSection(page, 3)
    assert.deepEqual(await highlighted(), ['TRANSIÇÃO'])
    await search.press('Shift+Enter')
    await expectSection(page, 0, 1)
    assert.deepEqual(await highlighted(), ['transição'])
    assert.deepEqual(reads.slice(-3), [
      { before: sections[3].page.start }, { before: sections[2].page.start }, { before: sections[1].page.start },
    ])
  })

  test('Leitor por trechos cancela a busca e preserva o trecho quando a versão muda no servidor', async t => {
    const { page } = await openLog(t)
    await click(page, 'Buscar no texto')
    const search = page.getByRole('searchbox', { name: 'Buscar no texto' })
    await search.fill('inexistente')
    let delayed
    await page.route(preview, route => { delayed = route }, { times: 1 })
    const aborted = page.waitForEvent('requestfailed', request => request.url().endsWith('/files/preview'))
    await search.press('Enter')
    await click(page, 'Cancelar leitura')
    await aborted
    await delayed.fulfill({ json: sections[1] })
    await expectSection(page, 0)
    assert.equal(await page.getByRole('alert').count(), 0)
    await search.press('Escape')
    const message = 'O arquivo mudou. Use Atualizar para retomar a leitura.'
    await page.route(preview, route => {
      assert.equal(route.request().postDataJSON().version, 'v1')
      return route.fulfill({ status: 409, json: { message } })
    }, { times: 1 })
    await click(page, 'Próximo trecho')
    await page.getByRole('alert').getByText(message).waitFor()
    await expectSection(page, 0)
    await page.route(preview, route => {
      assert.equal(route.request().postDataJSON().version, undefined)
      return route.fulfill({ json: { kind: 'text', text: 'Log reiniciado', encoding: 'utf-8' } })
    }, { times: 1 })
    await click(page, 'Atualizar')
    await source(page).getByText('Log reiniciado').waitFor()
    assert.equal(await page.getByRole('alert').count(), 0)
  })

  test('Leitor por trechos oferece codificação após 415 ambíguo e mantém o seletor oculto para binários', async t => {
    const page = await workspace(t, 1440, 900)
    await files(page, ['preços.csv', 'binário.txt'])
    await page.route(preview, route => {
      const { name, encoding } = route.request().postDataJSON()
      if (name === 'binário.txt') return route.fulfill({ status: 415, json: { message: 'Conteúdo binário.' } })
      if (!encoding) return route.fulfill({ status: 415, json: { code: 'encoding', message: 'Escolha a codificação.' } })
      assert.equal(encoding, 'windows-1252')
      return route.fulfill({ json: { kind: 'text', text: 'Preço: 9 €', encoding } })
    })
    const panel = await openFileTool(page)
    await click(page, 'Fixar painel de ferramentas')
    await click(panel, 'Abrir arquivo preços.csv')
    await page.getByRole('alert').getByText('Escolha a codificação.').waitFor()
    await encoding(page).selectOption('windows-1252')
    await source(page).getByText('Preço: 9 €').waitFor()
    assert.equal(await encoding(page).inputValue(), 'windows-1252')
    await click(page, 'Fechar preços.csv')
    assert.equal(await page.getByRole('tab', { name: 'preços.csv', exact: true }).count(), 0)
    await click(panel, 'Abrir arquivo binário.txt')
    await page.getByRole('alert').getByText('Conteúdo binário.').waitFor()
    assert.equal(await encoding(page).count(), 0)
    assert.equal(await source(page).count(), 0)
    assert.ok(await button(page.getByRole('tabpanel', { name: 'binário.txt', exact: true }), 'Baixar').isEnabled())
  })
}
