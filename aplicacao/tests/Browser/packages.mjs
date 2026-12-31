import assert from 'node:assert/strict'
import test from 'node:test'

const version = 'a'.repeat(64)
const button = (root, name) => root.getByRole('button', { name, exact: true })

async function packageFile(page, openFileTool, name, respond) {
  const reads = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  page.on('request', request => {
    if (request.url().includes('externo.invalid')) errors.push('Requisição externa')
  })
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
    entries: [{ name, type: 'file' }], nextOffset: null, totals: { directories: 0, files: 1 },
  } }))
  await page.route('**/api/projects/mh/files/preview', route => {
    const options = route.request().postDataJSON()
    reads.push(options)
    return route.fulfill({ headers: { 'X-Preview-Version': version }, ...respond(options) })
  })
  const panel = await openFileTool(page)
  await button(panel, 'Abrir arquivo ' + name).click()
  return { reads, errors, tabPanel: page.getByRole('tabpanel', { name, exact: true }) }
}

export function packageTests({ workspace, openFileTool }) {
  test('Pacotes listam entradas protegidas, filtram a página e navegam sem abrir os itens', async t => {
    const page = await workspace(t, 1440, 900)
    const entries = [
      { name: 'ações/', size: 0, packed: 0, directory: true, encrypted: false },
      { name: 'ações/arquivo.txt', size: 2048, packed: 1024, directory: false, encrypted: true },
      { name: '<img src="https://externo.invalid/x">', size: 6, packed: 6, directory: false, encrypted: false },
    ]
    const { reads, errors, tabPanel } = await packageFile(page, openFileTool, 'anexo.JAR', ({ offset = 0 }) => ({
      json: { kind: 'archive', offset, total: entries.length, limit: 2, entries: entries.slice(offset, offset + 2) },
    }))
    const viewer = tabPanel.getByRole('region', { name: 'Conteúdo do pacote' })
    await viewer.getByText('Protegido').waitFor()
    assert.equal(await viewer.getByText('2 KiB').count(), 1)
    assert.equal(await button(viewer, 'Anterior').isDisabled(), true)
    const search = viewer.getByRole('searchbox', { name: 'Filtrar nesta página' })
    await search.fill('ARQUIVO')
    assert.equal(await viewer.getByRole('rowheader').count(), 1)
    await search.fill('ausente')
    await viewer.getByText('Nenhum resultado nesta página.').waitFor()
    assert.equal(reads.length, 1)
    await button(viewer, 'Próxima').press('Enter')
    await viewer.getByText(entries[2].name, { exact: true }).waitFor()
    assert.equal(await viewer.locator('img,a').count(), 0)
    assert.equal(await search.inputValue(), '')
    assert.equal(await button(viewer, 'Próxima').isDisabled(), true)
    await button(viewer, 'Anterior').click()
    await viewer.getByText('ações/arquivo.txt').waitFor()
    assert.deepEqual(reads.map(item => item.offset ?? 0), [0, 2, 0])
    assert.equal(reads[1].version, version)
    assert.deepEqual(errors, [])
  })

  test('Pacotes exibem valores de planilhas no celular e preservam a aba quando a leitura falha', async t => {
    const page = await workspace(t, 390, 844, true)
    const sheets = ['Resumo', 'Ações', 'Vazia']
    const { reads, errors, tabPanel } = await packageFile(page, openFileTool, 'relatório.xlsm', ({ sheet = 0, offset = 0 }) => {
      if (sheet && offset) return { status: 409, json: { message: 'A planilha mudou. Atualize a leitura.' } }
      const rows = sheet === 2 ? [] : sheet === 0 ? [{ number: 9, cells: ['Resumo', '12.50'] }] : [
        { number: 88, cells: ['<a href="https://externo.invalid/">Link</a>', '=1+2'] },
        { number: 90, cells: ['Última', '3'] },
      ]
      return { json: {
        kind: 'spreadsheet', offset, total: rows.length, limit: 1, sheets, sheet,
        columns: ['A', 'XFD'], rows: rows.slice(offset, offset + 1),
      } }
    })
    const viewer = tabPanel.getByRole('region', { name: 'Valores da planilha' })
    const select = viewer.getByRole('combobox', { name: 'Aba da planilha' })
    await viewer.getByText('12.50', { exact: true }).waitFor()
    await select.selectOption({ label: 'Vazia' })
    await viewer.getByText('A aba está vazia.').waitFor()
    await select.selectOption({ label: 'Ações' })
    await viewer.getByRole('rowheader', { name: '88' }).waitFor()
    assert.equal(await viewer.getByRole('columnheader', { name: 'XFD' }).count(), 1)
    assert.equal(await viewer.locator('a').count(), 0)
    assert.equal(await viewer.evaluate(node => node.scrollWidth <= node.clientWidth + 1), true)
    await button(viewer, 'Próxima').tap()
    await page.getByRole('alert').filter({ hasText: 'planilha mudou' }).waitFor()
    assert.equal(await select.inputValue(), '1')
    assert.equal(await viewer.getByText('=1+2', { exact: true }).count(), 1)
    assert.deepEqual(reads.map(item => [item.sheet ?? 0, item.offset ?? 0]), [[0, 0], [2, 0], [1, 0], [1, 1]])
    assert.deepEqual(errors, [])
  })
}
