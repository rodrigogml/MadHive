import assert from 'node:assert/strict'
import test from 'node:test'

const head = 'f4a70e15'.repeat(5)
const task = 'tarefas/busca'
async function openCopies(page, click, mobile = false) {
  const errors = []
  const writes = []
  page.on('pageerror', error => errors.push(error.message))
  let directories = []
  let items = [
    { root: 'loja', hash: head, branch: 'main', main: true, active: true, locked: false },
    { root: 'tarefas/precos', hash: '65bc16ae'.repeat(5), branch: 'precos', locked: true, reason: 'Tarefa · Revisar preços', token: 'abc' },
    { root: 'tarefas/pedido', hash: head, branch: 'pedido', locked: false, token: 'xyz' },
  ]
  await page.route('**/api/projects/mh/git/**', route => {
    const op = route.request().url().split('/').at(-1)
    const data = route.request().postDataJSON()
    const json = value => route.fulfill({ json: value })
    if (op === 'status') return json({
      version: 'a'.repeat(64), root: data.root ?? 'loja', roots: items.map(i => i.root), head,
      branch: items.find(i => i.root === data.root)?.branch || 'main', shallow: true, remote: true,
      refs: [{ name: 'dev', hash: head, type: 'local' }], changes: [], ahead: 1, behind: 2, operation: null, bare: false,
    })
    if (op === 'workspace-info') return json({
      items, version: 'git version 2.45.1', shallow: true, sparse: !!directories.length, cone: true, directories,
      remotes: ['origin', 'central'], promisors: ['central'], objects: 851, kib: 1240,
      commands: [{ command: 'git worktree', ms: 21 }],
    })
    if (op === 'worktree-preview') return json({ review: 'limpa', files: 147, head })
    if (op === 'sparse-preview') return json({ review: 'seleção', hidden: 1, shown: 0, sample: [{ path: 'lib/index.js', include: false }] })
    if (op === 'worktree-create') items.push({ root: data.target, branch: data.branch, hash: head, locked: data.agent,
      reason: 'Agente · ' + data.reason, token: 'nova' })
    if (op === 'worktree-unlock') items.find(i => i.root === data.target).locked = false
    if (op === 'worktree-remove') items = items.filter(i => i.root !== data.target)
    if (op === 'sparse-apply') directories = data.directories
    if (['worktree-create', 'worktree-unlock', 'worktree-remove', 'sparse-apply', 'expand'].includes(op)) {
      writes.push({ op, ...data })
      return json({ message: 'Operação concluída.' })
    }
    return json({})
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  if (mobile) {
    await click(page, 'Ferramentas')
    await click(page, 'Git')
  } else {
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
  }
  const panel = page.locator(mobile ? '#window-tool-git' : '#tool-section-git')
  await click(panel, 'Referências')
  await click(panel, 'Cópias de trabalho')
  const view = panel.locator('.worktrees')
  await view.getByText('Nova cópia').waitFor()
  return { panel, view, writes, errors }
}

export function gitWorktreesTests({ workspace, click }) {
  test('Git cria uma cópia para agente e exige desbloqueio, prévia e caminho exato antes de remover', async t => {
    const page = await workspace(t, 1440, 900)
    const { view, panel, writes, errors } = await openCopies(page, click)
    await click(view, 'Nova cópia')
    await view.getByLabel('Nova pasta no projeto').fill(task)
    await view.getByLabel('Nome da branch').fill('busca')
    await view.getByLabel('Reservar para agente').check()
    await view.getByLabel('Motivo da reserva').fill('Busca por nome')
    await click(view, 'Criar cópia')
    await view.getByText('Copiar instrução para o agente').waitFor()
    await click(view, 'Desbloquear ' + task)
    assert.equal(writes[0].agent, true)
    assert.equal(writes[0].hash, head)
    assert.equal(writes[0].reason, 'Busca por nome')
    assert.equal(await view.getByLabel('Remover cópia ' + task).count(), 0)
    await click(view, 'Confirmar desbloqueio')
    await click(view, 'Remover cópia ' + task)
    const typed = view.getByLabel('Digite ' + task + ' para confirmar')
    await typed.fill('busca')
    assert.equal(writes.length, 2)
    assert.ok(await view.getByRole('button', { name: 'Remover pasta' }).isDisabled())
    await typed.fill(task)
    await click(view, 'Remover pasta')
    await view.getByText(task, { exact: true }).waitFor({ state: 'hidden' })
    assert.equal(writes[1].token, 'nova')
    assert.equal(writes[2].review, 'limpa')
    assert.equal(writes[2].typed, task)
    await click(view.locator('article').filter({ hasText: 'tarefas/precos' }), 'Abrir')
    await panel.getByLabel('Consultar referências · precos').waitFor()
    assert.deepEqual(errors, [])
  })

  test('Git oferece clone parcial com profundidade opcional em uma pasta vazia', async t => {
    const page = await workspace(t, 390, 844, true)
    let request
    await page.route('**/api/projects/mh/git/**', route => {
      if (route.request().url().endsWith('/clone')) {
        request = route.request().postDataJSON()
        return route.fulfill({ json: { message: 'Repositório clonado.' } })
      }
      if (!request) return route.fulfill({ status: 422, json: { message: 'Não há repositório Git nesta pasta.' } })
      return route.fulfill({ json: { root: 'produto', roots: ['produto'], head, branch: 'dev', refs: [],
        changes: [], shallow: true, bare: false, version: head, ahead: null, behind: null } })
    })
    await click(page, 'Selecionar projeto')
    await page.locator('#project-selector .projects button').click()
    await click(page, 'Ferramentas')
    await click(page, 'Git')
    const tool = page.locator('#window-tool-git')
    await click(tool, 'Clonar repositório')
    const form = tool.getByRole('dialog')
    await form.getByLabel('Origem do clone').fill('origem')
    await form.getByLabel('Pasta relativa ao projeto').fill('produto')
    await form.getByLabel('Profundidade do histórico').fill('12')
    await form.getByLabel('Clone parcial').check()
    await click(form, 'Clonar repositório')
    await tool.getByLabel('Consultar referências · dev').waitFor()
    assert.equal(request.depth, 12)
    assert.equal(request.partial, true)
    assert.equal(request.root, 'produto')
  })

  test('Git em celular invalida a seleção esparsa editada e amplia o clone só no remoto escolhido', async t => {
    const page = await workspace(t, 320, 680, true)
    const { view, writes, errors } = await openCopies(page, click, true)
    await click(view, 'Seleção')
    const list = view.getByLabel('Uma pasta por linha')
    await list.fill('src')
    await click(view, 'Conferir seleção')
    await view.getByText('Ocultar · lib/index.js').waitFor()
    await list.fill('src\nassets')
    assert.equal(await view.getByText('Aplicar seleção').count(), 0)
    await click(view, 'Conferir seleção')
    await click(view, 'Aplicar seleção')
    await view.getByText(/restaurar todas as pastas/i).waitFor()
    assert.deepEqual(writes[0].directories, ['src', 'assets'])
    assert.equal(writes[0].review, 'seleção')
    await click(view, 'Diagnóstico')
    await view.getByLabel('Níveis adicionais').fill('80')
    await click(view, 'Buscar em origin')
    await view.getByLabel('Ampliar clone').selectOption('objects')
    await click(view, 'Buscar em central')
    await view.getByText('Comandos do diagnóstico').click()
    await view.getByText('git worktree').waitFor()
    assert.ok(await view.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    assert.deepEqual(writes.map(d => d.op), ['sparse-apply', 'expand', 'expand'])
    assert.equal(writes[1].depth, 80)
    assert.equal(writes[2].kind, 'objects')
    assert.equal(writes[2].name, 'central')
    assert.deepEqual(errors, [])
  })
}
