import assert from 'node:assert/strict'
import test from 'node:test'

const head = 'a'.repeat(40)
const parent = 'b'.repeat(40)
const base = 'c'.repeat(40)

async function setup(page, click, mobile = false) {
  const state = {
    version: '0'.repeat(64), root: '', roots: [''], branch: 'main', head, operation: null, changes: [],
    bare: false, shallow: false, remote: false, ahead: null, behind: null, truncated: false,
    refs: [{ name: 'main', type: 'local', hash: head }, { name: 'v1', type: 'tag', hash: base }],
  }
  const info = {
    parent, undo: null, bisect: null,
    entries: [
      { date: '2026-12-28T18:00:00-03:00', hash: head, subject: 'commit: Atualiza o cálculo' },
      { date: '2026-12-28T17:00:00-03:00', hash: parent, subject: 'commit: Adiciona frete' },
    ],
  }
  const requests = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', async route => {
    const input = route.request().postDataJSON()
    const op = route.request().url().split('/').at(-1)
    const json = value => route.fulfill({ json: value })
    if (op === 'status') return json(state)
    if (op === 'recovery-info') return json(info)
    requests.push({ op, input })
    if (op === 'recovery-sequence') return json({ items: [
      { hash: parent, subject: 'Adiciona frete', message: 'Adiciona frete' },
      { hash: head, subject: 'fixup! Adiciona frete', message: 'fixup! Adiciona frete' },
    ] })
    if (op === 'recovery-preview') {
      const hard = input.mode === 'hard' || input.kind === 'undo'
      return json({
        review: 'conferido', title: hard ? 'Reset · hard' : 'Confirmar a seleção',
        effects: [hard ? 'Disco substituído.' : 'Revise as mudanças.'], paths: ['src/calculo.ts'],
        confirmation: hard || input.kind === 'rebase' ? 'main' : '',
      })
    }
    if (op === 'recovery-apply') {
      state.version = '1'.repeat(64)
      if (input.kind === 'reset') {
        state.head = parent
        info.undo = { hash: head, mode: 'hard', title: 'Reset · hard' }
      }
      return json({ message: 'Histórico atualizado.' })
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
  await click(panel, 'Operações e recuperação')
  const recovery = panel.locator('.git-recovery')
  await recovery.getByLabel('Operação de histórico').waitFor()
  return { recovery, requests, errors }
}

export function gitRecoveryTests({ workspace, click }) {
  test('Git revisa o reset rígido e exige o nome da branch antes de permitir a troca', async t => {
    const page = await workspace(t, 1440, 900)
    const { recovery, requests, errors } = await setup(page, click)
    const operation = recovery.getByLabel('Operação de histórico')
    assert.equal(await operation.locator('[value=undo]').count(), 0)
    await operation.selectOption('reset')
    await recovery.getByLabel('Modo de reset').selectOption('hard')
    await click(recovery, 'Revisar operação')
    await recovery.getByText('Disco substituído.').waitFor()
    const typed = recovery.getByLabel('Digite main para confirmar')
    const confirm = recovery.getByRole('button', { name: 'Confirmar operação' })
    await typed.fill('outra')
    assert.equal(await confirm.isDisabled(), true)
    assert.deepEqual(requests.map(request => request.op), ['recovery-preview'])
    assert.equal(requests[0].input.hash, parent)
    await typed.fill('main')
    await click(recovery, 'Confirmar operação')
    await click(recovery, 'Desfazer · Reset · hard')
    await click(recovery, 'Revisar operação')
    await typed.waitFor()
    assert.equal(await confirm.isDisabled(), true)
    assert.equal(requests[1].input.review, 'conferido')
    assert.equal(requests[1].input.typed, 'main')
    assert.equal(requests.at(-1).input.kind, 'undo')
    assert.deepEqual(errors, [])
  })

  test('Git recupera uma entrada do reflog em nova branch pelo celular', async t => {
    const page = await workspace(t, 390, 844, true)
    const { recovery, requests, errors } = await setup(page, click, true)
    await recovery.getByText('commit: Adiciona frete').tap()
    await recovery.getByLabel('Nova branch de recuperação').fill('restaurada')
    await page.setViewportSize({ width: 320, height: 720 })
    assert.ok(await recovery.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await click(recovery, 'Revisar operação')
    await click(recovery, 'Voltar à seleção')
    assert.equal(requests.length, 1)
    await click(recovery, 'Revisar operação')
    await click(recovery, 'Confirmar operação')
    await recovery.getByText('Histórico atualizado.').waitFor()
    assert.equal(requests.at(-1).input.hash, parent)
    assert.equal(requests.at(-1).input.name, 'restaurada')
    assert.equal(requests.at(-1).input.confirmed, true)
    assert.deepEqual(errors, [])
  })

  test('Git organiza fixups e invalida a prévia da sequência quando a operação muda', async t => {
    const page = await workspace(t, 1440, 900)
    const { recovery, requests, errors } = await setup(page, click)
    const operation = recovery.getByLabel('Operação de histórico')
    await operation.selectOption('rebase')
    await recovery.getByLabel('Revisão da operação').selectOption(base)
    await click(recovery, 'Carregar sequência')
    await click(recovery, 'Organizar fixups')
    await click(recovery, 'Revisar operação')
    const typed = recovery.getByLabel('Digite main para confirmar')
    await typed.fill('main')
    await operation.selectOption('fixup')
    assert.equal(await typed.count(), 0)
    assert.equal(requests.at(-1).input.hash, base)
    assert.deepEqual(requests.at(-1).input.steps, [{ step: 'pick', hash: parent }, { step: 'fixup', hash: head }])
    assert.equal(requests.some(request => request.op === 'recovery-apply'), false)
    assert.deepEqual(errors, [])
  })
}
