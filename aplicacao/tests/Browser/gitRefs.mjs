import assert from 'node:assert/strict'
import test from 'node:test'

const head = 'a'.repeat(40)
const older = 'b'.repeat(40)
const stash = 'c'.repeat(40)

async function references(page, click, changes = []) {
  const state = {
    root: '', roots: [''], version: '0'.repeat(64), branch: 'main', head, changes, bare: false, shallow: false,
    remote: false, upstream: null, push: null, ahead: null, behind: null, operation: null, truncated: false,
    refs: [{ name: 'main', type: 'local', hash: head }, { name: 'dev', type: 'local', hash: older }],
  }
  const commands = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/status', route => route.fulfill({ json: state }))
  await page.route('**/api/projects/mh/git/local/*', route => {
    const action = route.request().url().split('/').at(-1)
    const data = route.request().postDataJSON()
    if (action === 'stash-list') {
      return route.fulfill({ json: { entries: [{ hash: stash, index: 0, subject: 'Mudanças em curso', date: '2027-01-01T10:00:00Z' }] } })
    }
    if (action === 'stash-files') return route.fulfill({ json: {
      staged: { files: [{ path: 'codigo.ts', status: 'M' }] }, disk: { files: [] }, untracked: { files: [] },
    } })
    if (action === 'tag-verify') return route.fulfill({ json: { message: 'Sem assinatura.' } })
    commands.push({ action, data })
    state.version = String(commands.length).repeat(64)
    if (action === 'branch-checkout') {
      state.branch = data.name
      state.refs.push({ name: data.name, hash: data.hash, type: 'local' })
    }
    if (action === 'checkout') state.branch = data.branch ?? null
    if (action === 'tag-create') state.refs.push({ name: data.name, hash: data.hash, type: 'tag' })
    if (action === 'stash-push') state.changes = []
    return route.fulfill({ json: { message: 'Alteração concluída.' } })
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  if (page.viewportSize().width < 640) {
    await click(page, 'Ferramentas')
    await click(page, 'Git')
  } else {
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
  }
  const panel = page.locator('.git-panel:visible')
  await click(panel, 'Referências')
  return { panel, commands, errors }
}

export function gitRefsTests({ workspace, click }) {
  test('Git local cria uma branch, anota e verifica uma tag e troca de branch com confirmação', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, commands, errors } = await references(page, click)
    await click(panel, 'Nova branch')
    await panel.getByLabel('Nome da branch', { exact: true }).fill('feat/revisao')
    await panel.getByLabel('Entrar na nova branch').check()
    await click(panel, 'Criar branch')
    await panel.getByRole('button', { name: 'Ações de feat/revisao' }).waitFor()
    await click(panel, 'Nova tag')
    await panel.getByLabel('Nome da tag').fill('v1')
    await panel.getByLabel('Tipo de tag').selectOption('annotated')
    await panel.getByLabel('Mensagem da tag').fill('Primeira revisão')
    await click(panel, 'Criar tag')
    await click(panel, 'Ações de v1')
    await click(panel, 'Verificar assinatura')
    await panel.getByText('Sem assinatura.').waitFor()
    await click(panel, 'Ações de main')
    await click(panel, 'Trocar para esta branch…')
    assert.equal(commands.length, 2)
    await click(panel, 'Trocar de branch')
    await panel.getByRole('button', { name: 'Consultar referências · main' }).waitFor()
    assert.deepEqual(commands, [
      { action: 'branch-checkout', data: { name: 'feat/revisao', hash: head, root: '', version: '0'.repeat(64) } },
      { action: 'tag-create', data: { name: 'v1', hash: head, kind: 'annotated', message: 'Primeira revisão', root: '', version: '1'.repeat(64) } },
      { action: 'checkout', data: { branch: 'main', hash: head, root: '', version: '2'.repeat(64) } },
    ])
    assert.deepEqual(errors, [])
  })

  test('Git no celular protege a troca de branch e permite guardar e rever o stash antes de aplicar', async t => {
    const page = await workspace(t, 390, 844, true)
    const { panel, commands, errors } = await references(page, click, [{ path: 'novo.ts', x: '?', y: '?', conflict: false }])
    await click(panel, 'Ações de dev')
    await click(panel, 'Trocar para esta branch…')
    assert.equal(await panel.getByRole('button', { name: 'Trocar de branch', exact: true }).count(), 0)
    await click(panel, 'Guardar em stash…')
    await panel.getByLabel('Mensagem do stash').fill('Entregas')
    await panel.getByLabel('Incluir arquivos não rastreados').check()
    await click(panel, 'Guardar alterações')
    await panel.getByText('Nada para guardar no momento.').waitFor()
    await panel.getByRole('button', { name: /stash@\{0\}/ }).click()
    await panel.getByText('codigo.ts', { exact: false }).first().waitFor()
    await click(panel, 'Aplicar e manter…')
    await panel.getByLabel('Restaurar também a preparação').uncheck()
    assert.equal(commands.length, 1)
    await click(panel, 'Aplicar e manter')
    await panel.getByRole('button', { name: 'Aplicar e manter', exact: true }).waitFor({ state: 'hidden' })
    assert.deepEqual(commands, [
      { action: 'stash-push', data: { message: 'Entregas', untracked: true, root: '', version: '0'.repeat(64) } },
      { action: 'stash-apply', data: { hash: stash, index: 0, restoreIndex: false, root: '', version: '1'.repeat(64) } },
    ])
    assert.equal(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true)
    assert.deepEqual(errors, [])
  })
}
