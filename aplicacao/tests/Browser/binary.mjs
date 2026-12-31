import assert from 'node:assert/strict'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const data = Buffer.alloc(4101)
for (let index = 0; index < data.length; index++) data[index] = index % 256

async function listing(page, openFileTool, name, respond) {
  const requests = []
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
    entries: [{ name, type: 'file' }], nextOffset: null, totals: { directories: 0, files: 1 },
  } }))
  await page.route('**/api/projects/mh/files/preview', route => {
    const request = route.request().postDataJSON()
    requests.push(request)
    const offset = request.offset ?? 0
    return route.fulfill({ headers: { 'X-Preview-Version': 'v1' }, ...respond(request, requests.length) ?? {
      json: { kind: 'binary', offset, limit: 4096, size: data.length,
        bytes: data.subarray(offset, offset + 4096).toString('hex') },
    } })
  })
  return { panel: await openFileTool(page), requests }
}

export function binaryTests({ workspace, openFileTool }) {
  test('Inspeção hexadecimal mostra ASCII, aceita posição absoluta e bloqueia a mistura de versões', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, requests } = await listing(page, openFileTool, 'Teste.class', (_, count) =>
      count === 3 ? { status: 409, json: { message: 'O arquivo mudou.' } } : null)
    await button(panel, 'Abrir arquivo Teste.class').click()
    const hex = page.getByRole('region', { name: 'Inspeção hexadecimal' })
    await hex.getByText('@ABCDEFGHIJKLMNO').first().waitFor()
    const field = hex.getByRole('textbox', { name: 'Posição do byte' })
    await field.fill('4101')
    assert.ok(await button(hex, 'Ir').isDisabled())
    await field.fill('0x41')
    await field.press('Enter')
    await hex.locator('mark').filter({ hasText: /^A$/ }).waitFor()
    assert.equal(requests.length, 1)
    if (process.env.MH_CAPTURE_DOCUMENTS) await page.screenshot({ path: 'docs/documentos/desktop-hexadecimal.png', animations: 'disabled' })
    await field.fill('0x1004')
    await button(hex, 'Ir').click()
    await hex.getByText('00001000', { exact: true }).waitFor()
    assert.equal(await hex.locator('mark').first().innerText(), '04')
    assert.ok(await button(hex, 'Próxima').isDisabled())
    assert.equal(requests[1].asHex, true)
    assert.equal(requests[1].version, 'v1')
    assert.equal(requests[1].offset, 4096)
    await button(hex, 'Anterior').click()
    await page.getByRole('alert').filter({ hasText: /página anterior/ }).waitFor()
    assert.ok(await hex.getByText('00001000', { exact: true }).isVisible())
    await button(page.getByRole('tabpanel', { name: 'Teste.class', exact: true }), 'Atualizar').click()
    await hex.getByText('00000000', { exact: true }).waitFor()
    assert.equal(requests[3].version, undefined)
  })

  test('Inspeção manual reutiliza a aba de texto do arquivo desconhecido', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, requests } = await listing(page, openFileTool, 'amostra.xyz', input =>
      input.asText ? { json: { kind: 'text', text: 'Conteúdo' } } : null)
    await button(page, 'Fixar painel de ferramentas').click()
    await button(panel, 'amostra.xyz').click({ button: 'right' })
    await button(panel, 'Abrir como texto').click()
    const opened = page.getByRole('tabpanel', { name: 'amostra.xyz', exact: true })
    await opened.getByText('Conteúdo', { exact: true }).waitFor()
    await button(panel, 'amostra.xyz').click({ button: 'right' })
    await button(panel, 'Abrir em hexadecimal').click()
    await opened.getByRole('table', { name: 'Bytes por posição' }).waitFor()
    assert.equal(await page.locator('#window-media-editor').getByRole('tab').count(), 1)
    assert.equal(await page.locator('.document-window').count(), 1)
    assert.equal(requests.length, 2)
    assert.equal(requests[1].asText, undefined)
    assert.equal(requests[1].asHex, true)
  })

  test('Banco SQLite exibe o catálogo como texto, filtra, alterna modos e mantém o layout móvel', async t => {
    const page = await workspace(t, 390, 844, true)
    const entries = [
      { type: 'table', name: 'pedidos', owner: 'pedidos', definition: 'CREATE TABLE pedidos (id INTEGER)', truncated: false },
      { type: 'index', name: 'por_id', owner: 'pedidos', definition: 'CREATE INDEX por_id ON pedidos (id)', truncated: false },
      { type: 'view', name: 'resumo', owner: 'resumo', definition: '<img src=x onerror=alert()>', truncated: true },
    ]
    const { panel } = await listing(page, openFileTool, 'loja.sqlite', input => input.asHex ? null :
      { json: { kind: 'sqlite', entries, offset: 0, limit: 50, total: entries.length } })
    await button(panel, 'Abrir arquivo loja.sqlite').tap()
    const catalog = page.getByRole('region', { name: 'Catálogo SQLite' })
    await catalog.locator('summary').first().tap()
    await catalog.getByText('CREATE TABLE pedidos (id INTEGER)').waitFor()
    if (process.env.MH_CAPTURE_DOCUMENTS) await page.screenshot({ path: 'docs/documentos/mobile-sqlite.png', animations: 'disabled' })
    await catalog.getByRole('searchbox').fill('resumo')
    await catalog.locator('summary').tap()
    await catalog.getByText(entries[2].definition).waitFor()
    assert.equal(await catalog.locator('img').count(), 0)
    await button(page, 'Hexadecimal').tap()
    await page.getByRole('table', { name: 'Bytes por posição' }).waitFor()
    await page.getByText('00 01 02 03', { exact: true }).first().waitFor()
    const opened = page.getByRole('tabpanel', { name: 'loja.sqlite', exact: true })
    assert.ok(await opened.locator('.document-window').evaluate(el => el.scrollWidth <= el.clientWidth))
    await button(opened, 'SQLite').tap()
    await catalog.getByText('resumo', { exact: true }).waitFor()
  })

  test('Inspeção de um pacote inválido continua disponível pelo botão Hexadecimal', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel } = await listing(page, openFileTool, 'arquivo.zip', input => input.asHex ? null :
      { status: 415, json: { message: 'Pacote incompatível.' } })
    await button(panel, 'Abrir arquivo arquivo.zip').click()
    await page.getByText('Pacote incompatível.').waitFor()
    await button(page, 'Hexadecimal').click()
    await page.getByRole('table', { name: 'Bytes por posição' }).waitFor()
    assert.equal(await page.getByText('Pacote incompatível.').count(), 0)
  })
}
