import assert from 'node:assert/strict'
import test from 'node:test'

const hash = '8'.repeat(40)
const remote = 'a'.repeat(40)
const branch = 'feat/frete'
const tracking = 'origin/' + branch
const root = 'loja'
const path = 'src/frete.ts'
const status = {
  roots: [root], root, branch, head: hash, bare: false, shallow: false, remote: true, operation: null,
  upstream: tracking, push: tracking, ahead: 2, behind: 1, truncated: false,
  refs: [{ name: branch, hash, type: 'local' }, { name: tracking, hash: remote, type: 'remote' }],
  changes: [
    { path, x: 'M', y: 'M', conflict: false },
    { path: 'README.md', x: 'M', y: '.', conflict: false },
    { path: 'config/taxas.json', x: '.', y: 'D', conflict: false },
    { path: 'tests/frete.test.ts', x: '?', y: '?', conflict: false },
  ],
}
const text = limit => [
  'export function frete(total: number) {',
  '  const limite = ' + limit,
  '  const taxa = total >= limite ? 0 : 10',
  '  return taxa',
  '}',
].join('\n')
const current = text(180)
const diff = page => page.locator('#window-mad-editor .review.snapshot:visible')
const compare = (panel, file) => panel.getByRole('button', { name: new RegExp('^Comparar ' + file) })

async function setupGit(page) {
  const pairs = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/*', route => {
    const op = route.request().url().split('/').at(-1)
    const input = route.request().postDataJSON()
    if (op === 'status') return route.fulfill({ json: status })
    if (op === 'history') return route.fulfill({ json: {
      commits: [{ hash, parents: [remote], subject: 'Ajusta o limite do frete grátis', author: 'Ana', date: '2026-12-31T13:10:11Z' }],
      more: false,
    } })
    if (op === 'commit' || op === 'changes') return route.fulfill({ json: { files: [{ path, status: 'M' }], truncated: false } })
    if (op !== 'compare') return route.abort()
    pairs.push(input)
    const versions = { [hash]: text(100), [remote]: text(80), index: text(150), disk: current, empty: null }
    const side = revision => ({ text: versions[revision] })
    return route.fulfill({ json: { before: side(input.from), after: side(input.to) } })
  })
  await page.route('**/api/projects/mh/files/preview', route => route.fulfill({
    headers: { 'X-Edit-Version': 'a'.repeat(64) }, json: { kind: 'text', text: current, encoding: 'utf-8' },
  }))
  await page.getByRole('button', { name: 'Selecionar projeto' }).click()
  await page.locator('#project-selector .projects button').click()
  return { pairs, errors }
}

async function assertDiff(page, before, after) {
  const view = diff(page)
  await view.locator('.rows.unified .removed').first().waitFor()
  assert.deepEqual(await view.locator('.line:is(.removed,.added) .sign').allTextContents(), ['−', '+'])
  assert.deepEqual(await view.locator('.line:is(.removed,.added) code').allTextContents(), [before, after])
  assert.equal(await view.getByRole('button', { name: /Restaurar|Aplicar|Salvar/ }).count(), 0)
  assert.equal(await view.getByRole('button', { name: 'Lado a lado' }).count(), 1)
  assert.equal(await view.locator('[contenteditable=true]').count(), 0)
  assert.equal(await page.locator('.git-panel .review').count(), 0)
}

export function gitTests({ workspace, openFileTool, click }) {

  test('Git prepara linhas pelo MadEditor, ajusta o índice e só restaura o disco com confirmação', async t => {
    const page = await workspace(t, 1440, 900)
    const { errors } = await setupGit(page)
    const calls = []
    let index = text(150)
    let disk = current.replace('return taxa', 'return taxa + 1')
    const version = () => String(calls.length + 1).repeat(64)
    await page.route('**/api/projects/mh/git/status', route => route.fulfill({ json: { ...status, version: version() } }))
    await page.route('**/api/projects/mh/git/compare', route => {
      const { from } = route.request().postDataJSON()
      return route.fulfill({ json: from === hash
        ? { before: { text: text(100) }, after: { text: index } }
        : { before: { text: index }, after: { text: disk } } })
    })
    await page.route('**/api/projects/mh/git/local/*', route => {
      const payload = route.request().postDataJSON()
      const action = route.request().url().split('/').at(-1)
      calls.push({ action, ...payload })
      if (action === 'index-text') index = payload.text
      if (action === 'restore-text') disk = payload.text
      return route.fulfill({ json: { message: 'Aplicado' } })
    })
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
    const files = compare(page.locator('#tool-section-git'), path)
    await files.nth(1).click()
    const view = diff(page)
    await click(view, 'Selecionar linha removida 2')
    await click(view, 'Selecionar linha adicionada 2')
    await click(view, 'Preparar seleção (2)')
    await view.getByRole('button', { name: 'Selecionar linha removida 2' }).waitFor({ state: 'hidden' })
    assert.deepEqual(calls, [{ action: 'index-text', root, version: '1'.repeat(64), path,
      base: text(150), current: disk, text: current, confirmed: false, source: 'disk' }])
    assert.equal(await view.locator('.line.added code').textContent(), '  return taxa + 1')
    await click(view, 'Ajustar preparo')
    const draft = view.getByLabel('Texto a preparar')
    assert.equal(await draft.inputValue(), disk)
    await draft.fill(text(166))
    await click(view, 'Preparar versão')
    await view.getByText('Aplicado', { exact: true }).waitFor()
    assert.equal(calls[1].version, '2'.repeat(64))
    assert.equal(index, text(166))
    assert.notEqual(disk, index)
    await click(view, 'Restaurar trecho')
    await click(view, 'Cancelar')
    assert.equal(calls.length, 2)
    await click(view, 'Restaurar trecho')
    await click(view, 'Restaurar no disco')
    await view.getByRole('dialog').waitFor({ state: 'hidden' })
    assert.equal(calls[2].action, 'restore-text')
    assert.equal(calls[2].confirmed, true)
    assert.equal(disk, text(166).replace('return taxa', 'return taxa + 1'))
    assert.equal(await page.locator('#window-mad-editor [role=tab]').count(), 1)
    await files.first().click()
    await click(view, 'Retirar trecho do preparo')
    await view.locator('.line.removed').waitFor({ state: 'hidden' })
    assert.equal(calls[3].source, 'staged')
    assert.equal(index, text(100))
    assert.deepEqual(errors, [])
  })

  test('Git inicializa na pasta escolhida e revisa o .gitignore antes da gravação', async t => {
    const page = await workspace(t, 1440, 900)
    const { errors } = await setupGit(page)
    const calls = []
    const version = '2'.repeat(64)
    await page.route('**/api/projects/mh/git/status', route => route.fulfill(calls.length
      ? { json: { ...status, version } }
      : { status: 422, json: { message: 'Não há repositório Git nesta pasta do projeto.' } }))
    await page.route('**/api/projects/mh/git/local/*', route => {
      const action = route.request().url().split('/').at(-1)
      const input = route.request().postDataJSON()
      if (action === 'disk-review') return route.fulfill({ json: { diskVersion: 'conferida' } })
      calls.push({ action, ...input })
      return route.fulfill({ json: action === 'ignore-preview'
        ? { original: '/build\n', text: '/build\n' + input.rules }
        : { message: 'Salvo' } })
    })
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
    const panel = page.locator('#tool-section-git')
    const dialog = panel.getByRole('dialog')
    await click(panel, 'Inicializar repositório')
    await dialog.getByLabel('Pasta relativa ao projeto').fill(root)
    await click(dialog, 'Inicializar repositório')
    await click(panel, 'Regras do .gitignore')
    assert.deepEqual(calls[0], { action: 'init', branch: 'main', root, version: '', confirmed: true })
    await click(dialog, 'Node.js')
    await click(dialog, 'Revisar regras')
    await dialog.locator('pre').waitFor()
    assert.match(await dialog.locator('pre').textContent(), /^\/build\nnode_modules\//)
    assert.equal(calls.length, 2)
    await click(dialog, 'Gravar regras')
    await dialog.waitFor({ state: 'hidden' })
    assert.deepEqual(calls[2], { action: 'ignore', confirmed: true, root, version, rules: calls[1].rules, original: '/build\n' })
    await click(panel, 'Opções de tests/frete.test.ts')
    await click(panel, 'Excluir do disco…')
    await dialog.getByRole('button', { name: 'Baixar cópia de segurança' }).waitFor()
    await click(dialog, 'Cancelar')
    assert.equal(calls.length, 3)
    await click(panel, 'Excluir do disco…')
    await click(dialog, 'Excluir do disco')
    await dialog.waitFor({ state: 'hidden' })
    assert.deepEqual(calls[3], { action: 'clean', root, version, path: 'tests/frete.test.ts', confirmed: true, diskVersion: 'conferida' })
    assert.deepEqual(errors, [])
  })

  test('Git abre a parcela preparada no MadEditor e conserva o mesmo diff ao redimensionar', async t => {
    const page = await workspace(t, 1440, 900)
    const { pairs, errors } = await setupGit(page)
    await page.locator('#tool-tab-git').click()
    const panel = page.locator('#tool-section-git')
    const files = compare(panel, path)
    await files.first().waitFor()
    assert.equal(await files.count(), 2)
    assert.equal(await page.locator('#tool-tab-git .git-count').textContent(), '4')
    await click(page, 'Fixar painel de ferramentas')
    await files.first().click()
    await assertDiff(page, '  const limite = 100', '  const limite = 150')
    assert.deepEqual(pairs, [{ root, path, from: hash, to: 'index' }])
    assert.equal(await panel.isVisible(), true)
    await files.first().click()
    await page.waitForFunction(() => !document.querySelector('.review.snapshot .message'))
    assert.equal(await page.locator('#window-mad-editor [role=tab]').count(), 1)
    const original = await diff(page).elementHandle()
    for (const width of [390, 320, 768, 1440]) {
      await page.setViewportSize({ width, height: 844 })
      await page.locator(width < 640 ? '#show-tools' : '#tool-tab-git').waitFor()
      assert.equal(await original.evaluate(element => document.querySelector('.review.snapshot') === element), true)
      assert.equal(await diff(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1), true)
    }
    assert.equal(pairs.length, 2)
    assert.deepEqual(errors, [])
  })

  test('Git no celular usa a mesma aba do MadEditor e permite consultar outra camada', async t => {
    const page = await workspace(t, 390, 844, true)
    const { pairs, errors } = await setupGit(page)
    await click(page, 'Ferramentas')
    await click(page, 'Git')
    const panel = page.locator('#window-tool-git')
    await compare(panel, path).nth(1).tap()
    await assertDiff(page, '  const limite = 150', '  const limite = 180')
    assert.equal(await panel.isVisible(), false)
    assert.deepEqual(pairs[0], { root, path, from: 'index', to: 'disk' })
    await click(page, 'Ferramentas')
    await click(page, 'Git')
    await compare(panel, path).first().tap()
    await assertDiff(page, '  const limite = 100', '  const limite = 150')
    assert.equal(await page.locator('#window-mad-editor [role=tab]').count(), 2)
    assert.deepEqual(errors, [])
  })

  test('Git compara o commit com o pai e a referência remota com o disco', async t => {
    const page = await workspace(t, 1440, 900)
    const { pairs, errors } = await setupGit(page)
    await page.locator('#tool-tab-git').click()
    const panel = page.locator('#tool-section-git')
    await click(page, 'Fixar painel de ferramentas')
    await panel.getByRole('button', { name: /A enviar/ }).click()
    await panel.getByText('Ajusta o limite do frete grátis').click()
    await compare(panel, path).first().click()
    await assertDiff(page, '  const limite = 80', '  const limite = 100')
    await click(panel, 'Referências')
    await panel.getByLabel('Versão base', { exact: true }).selectOption({ label: tracking })
    await click(panel, 'Listar diferenças')
    await compare(panel, path).first().click()
    await diff(page).locator('.labels').getByText(tracking).waitFor()
    await assertDiff(page, '  const limite = 80', '  const limite = 180')
    assert.deepEqual(pairs, [{ root, path, from: remote, to: hash }, { root, path, from: remote, to: 'disk' }])
    assert.deepEqual(errors, [])
  })

  test('Git compara rascunho sem transmiti-lo e conserva a edição independente', async t => {
    const page = await workspace(t, 1440, 900)
    const { pairs, errors } = await setupGit(page)
    await page.locator('#tool-tab-git').click()
    const panel = page.locator('#tool-section-git')
    await panel.getByRole('button', { name: 'Abrir arquivo atual · ' + path }).first().click()
    const editor = page.locator('#window-mad-editor')
    await click(editor, 'Editar')
    const input = editor.getByRole('textbox', { name: 'Editar texto' })
    await input.press('Control+a')
    await page.keyboard.insertText(text(200))
    await editor.getByText('Alterações não salvas', { exact: true }).first().waitFor()
    await page.locator('#tool-tab-git').click()
    await panel.getByRole('button', { name: /Comparar .*Disco → Rascunho/ }).click()
    await assertDiff(page, '  const limite = 180', '  const limite = 200')
    assert.deepEqual(pairs, [{ root, path, from: 'disk', to: 'empty' }])
    await editor.getByRole('tab', { name: root + '/' + path, exact: true }).click()
    await input.waitFor()
    assert.match(await input.innerText(), /limite = 200/)
    assert.deepEqual(errors, [])
  })

  test('Git conserva o rascunho ao preparar no diff e cancelar a troca de branch', async t => {
    const page = await workspace(t, 1440, 900)
    const { errors } = await setupGit(page)
    const calls = []
    await page.route('**/api/projects/mh/git/status', route => route.fulfill({ json: { ...status, version: '1'.repeat(64) } }))
    await page.route('**/api/projects/mh/git/local/*', route => {
      calls.push(route.request().postDataJSON())
      return route.fulfill({ json: { message: 'Preparado' } })
    })
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
    const panel = page.locator('#tool-section-git')
    await panel.getByRole('button', { name: 'Abrir arquivo atual · ' + path }).first().click()
    const editor = page.locator('#window-mad-editor')
    await click(editor, 'Editar')
    const input = editor.getByRole('textbox', { name: 'Editar texto' })
    await input.press('Control+a')
    await page.keyboard.insertText(text(200))
    await editor.getByText('Alterações não salvas', { exact: true }).first().waitFor()
    await panel.getByRole('button', { name: /Comparar .*Preparado → Disco/ }).first().click()
    await click(diff(page), 'Preparar trecho')
    await diff(page).locator('.preparation').getByText('Preparado', { exact: true }).waitFor()
    assert.equal(calls[0].text, current)
    assert.ok(!JSON.stringify(calls).includes('limite = 200'))
    await click(panel, 'Referências')
    await click(panel, 'Nova branch')
    await panel.getByLabel('Nome da branch', { exact: true }).fill('outra')
    await panel.getByLabel('Entrar na nova branch').check()
    await click(panel, 'Criar branch')
    const decision = page.getByRole('dialog', { name: 'Alterações não salvas' })
    await click(decision, 'Cancelar')
    await panel.getByText(/Operação cancelada/).waitFor()
    assert.equal(calls.length, 1)
    await editor.getByRole('tab', { name: root + '/' + path, exact: true }).click()
    assert.match(await input.innerText(), /limite = 200/)
    assert.deepEqual(errors, [])
  })

  test('Arquivos compara dois textos salvos sem Git, respeitando a ordem da seleção', async t => {
    const page = await workspace(t, 1270, 820)
    const entries = ['antes.txt','depois.txt','.env'].map(name => ({ name, path: '', type: 'file' }))
    const reads = []
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({
      json: { entries, nextOffset: null, totals: { directories: 0, files: entries.length } },
    }))
    await page.route('**/api/projects/mh/files/preview', route => {
      const { name } = route.request().postDataJSON()
      reads.push(name)
      return route.fulfill({ json: { kind: 'text', text: name } })
    })
    const files = await openFileTool(page)
    await click(files, 'Selecionar itens')
    await click(files, 'depois.txt')
    await click(files, '.env')
    assert.equal(await files.getByRole('button', { name: 'Comparar arquivos' }).count(), 0)
    await click(files, '.env')
    await click(files, 'antes.txt')
    await click(files, 'Comparar arquivos')
    await assertDiff(page, 'depois.txt', 'antes.txt')
    assert.deepEqual(reads.sort(), ['antes.txt', 'depois.txt'])
  })
}
