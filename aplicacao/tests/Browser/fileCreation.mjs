import assert from 'node:assert/strict'
import test from 'node:test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
const tab = (root, name) => root.getByRole('tab', { name, exact: true })
const destination = page => page.locator('#document-destination')
const field = page => destination(page).getByRole('textbox', { name: 'Nome do arquivo' })
const source = page => page.getByRole('textbox', { name: 'Editar texto' })
const editor = page => page.locator('#window-media-editor')
const join = ({ name, path }) => path ? path + '/' + name : name

async function capture(page, name) {
  if (process.env.MH_CAPTURE_CREATE !== '1') return
  await page.mouse.move(1, 1)
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: 'docs/documentos/' + name + '.png', animations: 'disabled' })
}

async function files(page) {
  const data = new Map([
    ['notas.txt', 'Antes'], ['docs/Guia.md', '# Guia'], ['docs/a.txt', 'Destino'], ['docs/b.txt', '\uFEFFArquivo'],
  ])
  const versions = new Map([...data.keys()].map(key => [key, 'a'.repeat(64)]))
  const requests = []
  const errors = []
  page.on('pageerror', err => errors.push(err.message))
  await page.route('**/api/projects/mh/files?**', route => {
    const path = new URL(route.request().url()).searchParams.get('path') ?? ''
    const entries = path ? [] : [{ name: 'docs', path, type: 'directory' }]
    for (const [key, text] of data) {
      const parts = key.split('/')
      const name = parts.pop()
      if (parts.join('/') === path) entries.push({ path, name, size: text.length, type: 'file' })
    }
    const directories = path ? 0 : 1
    return route.fulfill({ json: { entries, nextOffset: null, totals: { directories, files: entries.length - directories } } })
  })
  for (const op of ['create', 'save', 'preview']) {
    await page.route('**/api/projects/mh/files/' + op, route => {
      const request = route.request()
      assert.equal(request.method(), 'POST')
      assert.equal(request.headers()['x-csrf-token'], 'test-token')
      const payload = request.postDataJSON()
      const key = join(payload)
      requests.push({ op, ...payload })
      if (op === 'create' && data.has(key)) {
        return route.fulfill({ status: 409, headers: { 'X-Edit-Version': versions.get(key) },
          json: { message: 'O arquivo já existe.', bom: data.get(key).startsWith('\uFEFF') } })
      }
      if (op === 'save' && (!data.has(key) || payload.version !== versions.get(key))) {
        return route.fulfill({ status: 409, json: { message: 'Versão alterada. Confira o destino.' } })
      }
      if (op !== 'preview') {
        data.set(key, (op === 'save' && data.get(key).startsWith('\uFEFF') ? '\uFEFF' : '') + payload.text)
        versions.set(key, String(requests.length).padStart(64, '0'))
      }
      if (!data.has(key)) return route.fulfill({ status: 404 })
      const text = data.get(key)
      const result = key.endsWith('.md')
        ? { kind: 'markdown', text, html: '<h1>' + text.replace(/^# /, '') + '</h1>' }
        : { kind: 'text', text }
      return route.fulfill({ status: op === 'create' ? 201 : 200, json: { ...result, encoding: 'utf-8' },
        headers: { 'X-Edit-Version': versions.get(key) } })
    })
  }
  return { requests, data, versions, errors }
}

export function fileCreationTests({ workspace, openFileTool, click, systemBack }) {
  async function setup(t, width = 1440, pinned = true) {
    const page = await workspace(t, width, width === 390 ? 844 : 900, width === 390)
    const state = await files(page)
    t.after(() => assert.deepEqual(state.errors, []))
    const panel = await openFileTool(page)
    if (pinned && width !== 390) await click(page, 'Fixar painel de ferramentas')
    const root = editor(page)
    const dialog = destination(page)
    const write = async text => {
      await source(page).press('Control+a')
      await page.keyboard.insertText(text)
    }
    const choose = async (name, action = 'Salvar como') => {
      await field(page).fill(name)
      await click(dialog, action)
    }
    return { ...state, page, root, dialog, panel, write, choose }
  }

  test('Criação no editor mantém rascunhos locais separados e o primeiro salvamento adota Markdown', async t => {
    const { page, root, dialog, write, choose, requests, data, panel } = await setup(t)
    await click(page, 'Media Editor')
    await click(root, 'Novo arquivo')
    await write('# Rascunho')
    await click(root, 'Novo arquivo')
    await tab(root, 'Sem título 2').waitFor()
    await click(root, 'Cancelar edição')
    assert.equal(await root.getByRole('tab').count(), 1)
    assert.equal(await source(page).textContent(), '# Rascunho')
    assert.equal(requests.length, 0)
    const id = await tab(root, 'Sem título 1').getAttribute('id')
    await source(page).press('Control+s')
    await click(dialog, 'Abrir pasta docs')
    await button(dialog, 'Usar nome Guia.md').waitFor()
    await field(page).fill('Início.md')
    await capture(page, 'salvar-como')
    await click(dialog, 'Salvar como')
    await dialog.waitFor({ state: 'hidden' })
    assert.equal(await tab(root, 'docs/Início.md').getAttribute('id'), id)
    assert.equal(await source(page).textContent(), '# Rascunho')
    assert.equal(await root.locator('.changed').count(), 0)
    assert.deepEqual(requests, [{ op: 'create', path: 'docs', name: 'Início.md', text: '# Rascunho' }])
    await write('# Versão seguinte')
    await click(root, 'Salvar e fechar')
    await root.getByRole('article').getByText('Versão seguinte').waitFor()
    assert.equal(data.get('docs/Início.md'), '# Versão seguinte')
    assert.equal(requests[1].op, 'save')
    await click(panel, 'Abrir pasta docs')
    await button(panel, 'Abrir arquivo Início.md').waitFor()
    await click(root, 'Novo arquivo')
    await click(root, 'Salvar')
    await button(dialog, 'Usar nome Início.md').waitFor()
    await choose('vazio')
    await tab(root, 'docs/vazio').waitFor()
    assert.equal(data.get('docs/vazio'), '')
    assert.ok(requests.at(-1).asText)
  })

  test('Criação pelo explorador usa a pasta escolhida, recusa colisões e abre o arquivo vazio em edição', async t => {
    const { page, panel, root, dialog, choose, data, write } = await setup(t)
    await click(panel, 'docs')
    await click(panel, 'Novo arquivo')
    await button(dialog, 'Usar nome Guia.md').waitFor()
    await choose('Guia.md', 'Criar arquivo')
    await dialog.getByRole('alert').filter({ hasText: /Já existe/ }).waitFor()
    assert.equal(await button(dialog, 'Substituir').count(), 0)
    assert.equal(data.get('docs/Guia.md'), '# Guia')
    await choose('novo.js', 'Criar arquivo')
    await tab(root, 'docs/novo.js').waitFor()
    assert.equal(data.get('docs/novo.js'), '')
    assert.ok(await button(root, 'Salvar').isDisabled())
    await write('const valor = 1')
    await click(root, 'Salvar e fechar')
    await button(root, 'Editar').waitFor()
    assert.equal(data.get('docs/novo.js'), 'const valor = 1')
    await click(panel, 'Abrir pasta docs')
    await click(panel, 'Novo arquivo')
    await choose('outro.txt', 'Criar arquivo')
    await button(panel, 'Abrir arquivo outro.txt').waitFor()
    await source(page).waitFor()
    assert.ok(await source(page).evaluate(el => el === document.activeElement))
    assert.equal(await root.getByRole('tab').count(), 2)
  })

  test('Criação distingue os descartes de um rascunho e um arquivo com o mesmo nome', async t => {
    const { page, panel, root, data, choose, write } = await setup(t)
    await click(page, 'Media Editor')
    await click(root, 'Novo arquivo')
    await write('temporário')
    await click(panel, 'Novo arquivo')
    await choose('Sem título 1', 'Criar arquivo')
    await tab(root, 'Sem título 1').nth(1).waitFor()
    await write('no disco')
    await click(root, 'Fechar Media Editor')
    const confirm = page.getByRole('dialog', { name: 'Alterações não salvas' })
    await confirm.getByRole('checkbox', { name: 'Descartar Sem título 1 (rascunho)' }).check()
    await click(confirm, 'Confirmar escolhas')
    await root.waitFor({ state: 'detached' })
    assert.equal(data.get('Sem título 1'), 'no disco')
    assert.equal(data.has('Sem título 1.txt'), false)
  })

  test('Criação preserva o texto se a sessão expira ao listar o destino', async t => {
    const { page, root, dialog, write, requests } = await setup(t)
    await click(page, 'Media Editor')
    await click(root, 'Novo arquivo')
    await write('manter')
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({ status: 401 }))
    await click(root, 'Salvar como')
    await dialog.getByRole('alert').filter({ hasText: /sessão expirou/ }).waitFor()
    await page.keyboard.press('Escape')
    assert.equal(await source(page).textContent(), 'manter')
    assert.equal(requests.length, 0)
  })

  test('Criação em lote só descarta rascunhos após resolver todos os destinos', async t => {
    const { page, root, dialog, choose, write, data } = await setup(t)
    await click(page, 'Media Editor')
    for (const text of ['primeiro', 'segundo', 'terceiro']) {
      await click(root, 'Novo arquivo')
      await write(text)
    }
    await click(root, 'Fechar Media Editor')
    const confirm = page.getByRole('dialog', { name: 'Alterações não salvas' })
    await confirm.getByRole('checkbox', { name: 'Descartar Sem título 2 (rascunho)' }).check()
    await click(confirm, 'Confirmar escolhas')
    await choose('primeiro.txt')
    await button(dialog, 'Usar nome primeiro.txt').waitFor()
    assert.equal(await field(page).inputValue(), 'Sem título 3.txt')
    await click(dialog, 'Cancelar')
    await confirm.waitFor({ state: 'hidden' })
    assert.equal(data.get('primeiro.txt'), 'primeiro')
    assert.equal(await tab(root, 'primeiro.txt').count(), 1)
    assert.equal(await source(page).textContent(), 'terceiro')
    await tab(root, 'Sem título 2').click()
    assert.equal(await source(page).textContent(), 'segundo')
  })

  test('Criação preserva o BOM em uma cópia e permite recuperar falhas na listagem do destino', async t => {
    const { page, panel, root, dialog, data, choose } = await setup(t)
    await click(panel, 'Abrir pasta docs')
    await click(panel, 'Abrir arquivo b.txt')
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({ status: 503 }), { times: 1 })
    await click(root, 'Salvar como')
    await click(dialog, 'Tentar novamente')
    await button(dialog, 'Usar nome Guia.md').waitFor()
    await choose('marca.md')
    await tab(root, 'docs/marca.md').waitFor()
    assert.equal(data.get('docs/marca.md'), '\uFEFFArquivo')
    assert.equal(data.get('docs/b.txt'), '\uFEFFArquivo')
    await button(panel, 'Abrir arquivo marca.md').waitFor()
    assert.equal(await button(panel, 'marca.md').getAttribute('aria-description'), 'Arquivo salvo')
  })

  test('Criação com Salvar como exige confirmação, protege versões e conserva a origem e o rascunho', async t => {
    const { page, root, panel, dialog, data, versions, choose, write } = await setup(t)
    await click(panel, 'Abrir arquivo notas.txt')
    await click(root, 'Editar')
    await write('Alterado')
    await source(page).press('Control+Shift+s')
    await choose('notas.txt')
    await dialog.getByText(/arquivo de origem/).waitFor()
    await choose('.env')
    await dialog.getByText(/nomes protegidos/).waitFor()
    await choose('falso.pdf')
    await dialog.getByText(/nomes protegidos/).waitFor()
    await click(dialog, 'Abrir pasta docs')
    await click(dialog, 'Usar nome a.txt')
    await click(dialog, 'Salvar como')
    await click(dialog, 'Alterar nome')
    await choose('a.txt')
    await button(dialog, 'Substituir').waitFor()
    versions.set('docs/a.txt', 'b'.repeat(64))
    await click(dialog, 'Substituir')
    await dialog.getByText(/Versão alterada/).waitFor()
    await click(dialog, 'Cancelar')
    assert.equal(await source(page).textContent(), 'Alterado')
    assert.equal(data.get('docs/a.txt'), 'Destino')
    assert.equal(data.get('notas.txt'), 'Antes')
    await click(root, 'Salvar como')
    await click(dialog, 'Abrir pasta docs')
    await choose('b.txt')
    await click(dialog, 'Substituir')
    await tab(root, 'docs/b.txt').waitFor()
    assert.equal(data.get('docs/b.txt'), '\uFEFFAlterado')
    await write('Novo texto')
    await click(root, 'Salvar')
    await root.getByText('Alterações salvas.').waitFor()
    assert.equal(data.get('docs/b.txt'), '\uFEFFNovo texto')
    assert.equal(data.get('notas.txt'), 'Antes')
  })

  test('Criação permite salvar como em leitura e impede substituir outra aba aberta', async t => {
    const { page, root, panel, dialog, choose, data } = await setup(t)
    await click(panel, 'Abrir arquivo notas.txt')
    await click(panel, 'Abrir pasta docs')
    await click(panel, 'Abrir arquivo Guia.md')
    await click(root, 'Salvar como')
    await click(dialog, 'Subir no destino')
    await choose('notas.txt')
    await dialog.getByText(/já está aberto/).waitFor()
    await choose('cópia.txt')
    await tab(root, 'cópia.txt').waitFor()
    await root.getByRole('region', { name: 'Texto original' }).getByText('# Guia').waitFor()
    assert.equal(data.get('cópia.txt'), '# Guia')
    assert.equal(await root.getByRole('tab').count(), 2)
    assert.equal(await source(page).count(), 0)
    await click(panel, 'Abrir arquivo Guia.md')
    assert.equal(await root.getByRole('tab').count(), 3)
  })

  test('Criação no celular protege rascunhos ao cancelar Salvar como durante o fechamento', async t => {
    const { page, panel, root, dialog, data, choose, write } = await setup(t, 390)
    await click(panel, 'Novo arquivo')
    await field(page).fill('Inicial.md')
    await capture(page, 'celular-novo-arquivo')
    await click(dialog, 'Criar arquivo')
    await tab(root, 'Inicial.md').waitFor()
    await click(root, 'Novo arquivo')
    await write('guardar')
    const confirm = page.getByRole('dialog', { name: 'Alterações não salvas' })
    await click(root, 'Fechar Media Editor')
    await click(confirm, 'Salvar')
    await field(page).waitFor()
    await systemBack(page)
    await confirm.waitFor({ state: 'hidden' })
    assert.equal(await source(page).textContent(), 'guardar')
    await click(root, 'Fechar Media Editor')
    await click(confirm, 'Salvar')
    await choose('guardado.txt')
    await root.waitFor({ state: 'detached' })
    assert.equal(data.get('guardado.txt'), 'guardar')
    await click(page, 'Media Editor')
    await root.getByText('guardar', { exact: true }).waitFor()
    assert.equal(await root.getByRole('tab').count(), 2)
    assert.ok(await root.evaluate(el => el.scrollWidth <= el.clientWidth))
  })

  test('Criação mantém o painel sobreposto no cancelamento e o recolhe apenas após criar', async t => {
    const { page, panel, root, dialog, choose } = await setup(t, 1024, false)
    await click(panel, 'Novo arquivo')
    await click(dialog, 'Cancelar')
    await panel.waitFor()
    await button(panel, 'docs').click({ button: 'right' })
    await click(page.getByRole('group', { name: 'Ações de docs' }), 'Novo arquivo')
    await button(dialog, 'Usar nome Guia.md').waitFor()
    await choose('Relatório.txt', 'Criar arquivo')
    await panel.waitFor({ state: 'hidden' })
    await tab(root, 'docs/Relatório.txt').waitFor()
    await source(page).waitFor()
  })
}
