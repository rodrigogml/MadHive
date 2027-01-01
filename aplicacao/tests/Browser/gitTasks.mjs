import assert from 'node:assert/strict'
import test from 'node:test'

const child = 'frete/total'
const mother = 'frete'
const head = 'a'.repeat(40)
const base = 'b'.repeat(40)
const common = 'c'.repeat(40)
const path = 'src/calculo.ts'

async function setup(page, click, mobile = false) {
  const state = {
    version: '0'.repeat(64), root: '', roots: [''], branch: child, head, operation: null, changes: [],
    bare: false, shallow: false, remote: false, ahead: null, behind: null, truncated: false,
    refs: [{ name: child, type: 'local', hash: head }, { name: mother, type: 'local', hash: base },
      { name: 'main', type: 'local', hash: common }],
  }
  const board = {
    revision: 'lista', restore: null, blocked: [], truncated: false, tasks: [{ id: '1', name: 'Prazo de entrega' }],
    hunks: [
      { id: 'a', task: '', path, added: 1, removed: 1, before: 1, after: 1, body: '@@ -1 +1 @@\n-const taxa = 5\n+const taxa = 6\n' },
      { id: 'b', task: '1', path, added: 1, removed: 1, before: 45, after: 45, body: '@@ -45 +45 @@\n-const dias = 7\n+const dias = 6\n' },
      { id: 'c', task: '', path: 'docs/entrega.md', added: 1, removed: 0, before: 0, after: 1, body: '@@ -0,0 +1 @@\n+# Entrega\n' },
    ],
  }
  const stack = { revision: 'pilha', items: [{ parent: 'main', child: mother, ahead: 1, behind: 0 }] }
  const requests = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', async route => {
    const data = route.request().postDataJSON()
    const op = route.request().url().split('/').at(-1)
    const json = value => route.fulfill({ json: value })
    if (op === 'status') return json(state)
    if (op === 'task-list') return json(board)
    if (op === 'stack-list') return json(stack)
    requests.push({ op, ...data })
    if (op === 'task-create') {
      board.tasks.push({ id: '2', name: data.name })
      return json({ id: '2' })
    }
    if (op === 'task-assign') {
      for (const hunk of board.hunks) if (data.ids.includes(hunk.id)) hunk.task = data.task
    }
    if (op === 'task-preview') {
      return json({ task: 'Taxa de frete', review: 'revisada', previous: ['leia.md'], files: [{ path, added: 1, removed: 1, change: 'modify' }] })
    }
    if (op === 'task-prepare') board.restore = { task: 'Taxa de frete', previous: ['leia.md'], token: 'restaurar' }
    if (op === 'task-restore') board.restore = null
    if (op === 'stack-link') stack.items.push({ child: data.child, parent: data.parent, ahead: 1, behind: 2 })
    if (op === 'stack-preview') {
      return json({ child, parent: mother, hash: base, head, base: common, common, published: true, review: 'pilha-revisada',
        commits: [{ hash: head, parent: common, subject: 'Aplica a taxa' }], risks: [path], files: [{ path, status: 'M' }] })
    }
    if (op === 'stack-update') stack.items[1].behind = 0
    if (op === 'stack-detach') stack.items.pop()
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
  await click(panel, 'Tarefas e pilhas')
  const view = panel.locator('.git-tasks')
  await view.getByLabel('Nome da tarefa').waitFor()
  return { view, requests, errors }
}

export function gitTasksTests({ workspace, click }) {
  test('Git separa trechos por tarefa, compara no MadEditor e desfaz a montagem do índice', async t => {
    const page = await workspace(t, 1440, 1050)
    const { view, requests, errors } = await setup(page, click)
    await view.getByLabel('Nome da tarefa').fill('Taxa de frete')
    await click(view, 'Criar tarefa')
    const group = view.getByRole('region', { name: 'Taxa de frete' })
    await group.waitFor()
    await view.getByRole('checkbox', { name: /calculo\.ts L1 / }).check()
    await view.getByLabel('Tarefa de destino').selectOption('2')
    await click(view, 'Mover trechos (1)')
    await group.getByText(path).waitFor()
    assert.deepEqual(requests[1].ids, ['a'])
    assert.equal(requests[1].task, '2')
    await click(group, 'Comparar trecho · src/calculo.ts · L1')
    await page.locator('#window-mad-editor .review.snapshot').getByText('const taxa = 6').waitFor()
    await click(group, 'Prévia do índice')
    await view.getByText('leia.md').waitFor()
    assert.equal(await view.getByText('Prazo de entrega').count(), 0)
    assert.deepEqual(requests.map(r => r.op), ['task-create', 'task-assign', 'task-preview'])
    await click(view, 'Preparar só esta tarefa')
    await click(view, 'Desfazer preparo')
    assert.equal(requests.at(-1).review, 'revisada')
    await click(view, 'Restaurar índice')
    await group.getByRole('button', { name: 'Prévia do índice' }).waitFor()
    assert.equal(requests.at(-1).op, 'task-restore')
    assert.equal(requests.at(-1).review, 'restaurar')
    assert.deepEqual(errors, [])
  })

  test('Git no celular vincula, atualiza e retira uma filha da pilha sem excluir a branch', async t => {
    const page = await workspace(t, 390, 844, true)
    const { view, requests, errors } = await setup(page, click, true)
    await click(view, 'Pilhas')
    await click(view, 'Adicionar dependência')
    await view.getByLabel('Branch filha').selectOption(child)
    await view.getByLabel('Depende da branch mãe').selectOption(mother)
    await click(view, 'Vincular branches')
    await view.getByText('↑ 1 à frente · ↓ 2 atrás').waitFor()
    assert.equal(requests[0].parent, mother)
    assert.equal(await view.getByRole('button', { name: 'Adicionar dependência' }).count(), 0)
    await page.setViewportSize({ width: 320, height: 720 })
    assert.ok(await view.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await click(view, 'Revisar atualização')
    await view.getByText(/Aplica a taxa/).waitFor()
    await view.getByText(/referência remota conhecida/).waitFor()
    const confirm = view.getByRole('button', { name: 'Atualizar a partir da mãe' })
    const typed = view.getByLabel('Digite frete/total para confirmar')
    await typed.fill(mother)
    assert.ok(await confirm.isDisabled())
    assert.ok(await view.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await typed.fill(child)
    await confirm.click()
    await click(view, 'Retirar da pilha · frete/total')
    assert.equal(requests.at(-1).review, 'pilha-revisada')
    assert.equal(requests.at(-1).typed, child)
    await click(view, 'Retirar da pilha')
    await view.getByRole('region', { name: child }).waitFor({ state: 'hidden' })
    assert.deepEqual(requests.map(r => r.op), ['stack-link', 'stack-preview', 'stack-update', 'stack-detach'])
    assert.equal(requests.at(-1).child, child)
    assert.deepEqual(errors, [])
  })
}
