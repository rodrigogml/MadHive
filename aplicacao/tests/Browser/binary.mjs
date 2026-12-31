import assert from 'node:assert/strict'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const data = Buffer.alloc(4101)
for (let index = 0; index < data.length; index++) data[index] = index % 256

async function listing(page, openFileTool, names, respond) {
  const requests = []
  const entries = (Array.isArray(names) ? names : [names]).map(name => ({ name, type: 'file' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
    entries, nextOffset: null, totals: { directories: 0, files: entries.length },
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
  test('Detecção de conteúdo abre sufixos binários e arquivos sem extensão por duplo clique', async t => {
    const page = await workspace(t, 1440, 900)
    const files = [
      'copia.SAV', 'registro.uniqueid46', 'relatorio', '.avulso',
      'estado.journal', 'vazio.hit', 'amostra.uncertain', 'resultado.OUT', 'exemplo.worktree',
    ]
    const blocked = ['chave.pem.bak', 'token', '.env.worktree']
    const { panel, requests } = await listing(page, openFileTool, [...files, ...blocked], ({ name }) => {
      if (name === 'relatorio') return { path: 'docs/conhecimento/menu.png', contentType: 'image/png' }
      if (name === 'registro.uniqueid46' || name === 'estado.journal') return null
      if (name === 'vazio.hit') return { json: { kind: 'text', text: '' } }
      return { json: { kind: 'text', text: 'Conteúdo de ' + name } }
    })
    await button(page, 'Fixar painel de ferramentas').click()
    for (const name of blocked) await button(panel, name).dblclick()
    assert.equal(await page.locator('#window-mad-editor').count(), 0)
    for (const name of files) {
      await button(panel, name).dblclick()
      const opened = page.getByRole('tabpanel', { name, exact: true })
      if (name === 'relatorio') await button(opened, 'Ajustar').waitFor()
      else if (name === 'registro.uniqueid46' || name === 'estado.journal') {
        await opened.getByRole('table', { name: 'Bytes por posição' }).waitFor()
      } else if (name === 'vazio.hit') await opened.getByText('Este arquivo está vazio.').waitFor()
      else await opened.getByText('Conteúdo de ' + name, { exact: true }).waitFor()
    }
    assert.deepEqual(requests, files.map(name => ({ path: '', name, paged: true })))
  })

  test('Detecção de conteúdo abre a imagem por duplo clique e troca de leitor ao atualizar a mesma aba', async t => {
    const page = await workspace(t, 1440, 900)
    const name = 'amostra.DAT'
    let response = { path: 'docs/conhecimento/menu.png', contentType: 'image/png' }
    const { panel, requests } = await listing(page, openFileTool, name, () => response)
    const opened = page.getByRole('tabpanel', { name, exact: true })
    const automatic = { path: '', name, paged: true }
    await button(panel, name).dblclick()
    await button(opened, 'Ajustar').waitFor()
    assert.deepEqual(requests, [automatic])

    response = { headers: { 'X-Edit-Version': 'rev' }, json: { kind: 'text', text: 'Novo conteúdo', encoding: 'utf-8' } }
    await button(opened, 'Atualizar').click()
    await opened.getByText('Novo conteúdo', { exact: true }).waitFor()
    assert.ok(await button(opened, 'Editar').isEnabled())
    assert.equal(await opened.locator('.image-reader').count(), 0)

    response = null
    await button(opened, 'Atualizar').click()
    await opened.getByRole('table', { name: 'Bytes por posição' }).waitFor()
    assert.equal(await button(opened, 'Editar').count(), 0)
    response = { json: { kind: 'text', text: '', encoding: 'utf-8' } }
    await button(opened, 'Atualizar').click()
    await opened.getByText('Este arquivo está vazio.').waitFor()
    assert.deepEqual(requests, [automatic, automatic, automatic, automatic])
    assert.equal(await page.locator('#window-mad-editor').getByRole('tab').count(), 1)
  })

  test('Detecção de conteúdo conserva os dois comandos manuais e permite retomar a abertura automática', async t => {
    const page = await workspace(t, 1440, 900)
    const name = 'dados.model'
    const { panel, requests } = await listing(page, openFileTool, name, input =>
      input.asHex ? null : { json: { kind: 'text', text: 'Parâmetros do modelo' } })
    await button(page, 'Fixar painel de ferramentas').click()
    const row = button(panel, name)
    const opened = page.getByRole('tabpanel', { name, exact: true })
    const text = opened.getByText('Parâmetros do modelo', { exact: true })
    const automatic = { path: '', name, paged: true }
    await row.dblclick()
    await text.waitFor()
    await row.click({ button: 'right' })
    await button(panel, 'Abrir em hexadecimal').click()
    await opened.getByRole('table', { name: 'Bytes por posição' }).waitFor()
    await row.click({ button: 'right' })
    await button(panel, 'Abrir como texto').click()
    await text.waitFor()
    await row.click({ button: 'right' })
    const reopened = page.waitForResponse('**/api/projects/mh/files/preview')
    await button(panel, 'Abrir').click()
    await reopened
    await text.waitFor()
    assert.deepEqual(requests, [automatic, { ...automatic, asHex: true }, { ...automatic, asText: true }, automatic])
    assert.equal(await page.locator('#window-mad-editor').getByRole('tab').count(), 1)
  })

  test('Detecção de conteúdo mantém a versão ao paginar o índice de um pacote temporário', async t => {
    const page = await workspace(t, 1440, 900)
    const name = 'exportacao.tmp'
    const { panel, requests } = await listing(page, openFileTool, name, ({ offset = 0 }) => ({
      json: { kind: 'archive', offset, limit: 1, total: 2, entries: [
        { name: 'Parte ' + (offset + 1), size: 20, packed: 14, directory: false, encrypted: false },
      ] },
    }))
    await button(panel, name).dblclick()
    const viewer = page.getByRole('region', { name: 'Conteúdo do pacote' })
    await viewer.getByText('Parte 1').waitFor()
    await button(viewer, 'Próxima').click()
    await viewer.getByText('Parte 2').waitFor()
    const automatic = { path: '', name, paged: true }
    assert.deepEqual(requests, [automatic, { ...automatic, version: 'v1', offset: 1 }])
  })

  test('Detecção de conteúdo informa o limite e pagina os bytes sem repetir a leitura do pacote', async t => {
    const page = await workspace(t, 1440, 900)
    const name = 'pesos.pth'
    const { panel, requests } = await listing(page, openFileTool, name, input => input.asHex ? null : {
      headers: { 'X-Preview-Version': 'v1', 'X-Preview-Fallback': '413' },
      json: { kind: 'binary', offset: 0, size: data.length, limit: 4096, bytes: data.subarray(0, 4096).toString('hex') },
    })
    await button(panel, name).dblclick()
    const opened = page.getByRole('tabpanel', { name, exact: true })
    const notice = opened.getByText(/excede os limites do visualizador/)
    await notice.waitFor()
    await button(opened, 'Próxima').click()
    await opened.getByText('00001000', { exact: true }).waitFor()
    assert.ok(await notice.isVisible())
    assert.deepEqual(requests[1], { path: '', name, paged: true, asHex: true, offset: 4096, version: 'v1' })
  })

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
    assert.equal(await page.locator('#window-mad-editor').getByRole('tab').count(), 1)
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
