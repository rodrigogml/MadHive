import assert from 'node:assert/strict'
import test from 'node:test'

const hash = 'a'.repeat(40)
const incoming = 'b'.repeat(40)
const combined = 'c'.repeat(40)
const remote = { name: 'origin', url: 'https://gitlab.com/equipe/loja.git', lastFetch: '2026-12-28T16:10:00Z' }
async function setupRemote(page, click, mobile = false) {
  const state = {
    roots: ['loja'], root: 'loja', branch: 'main', head: hash, bare: false, shallow: false, remote: true,
    upstream: 'origin/main', push: 'origin/main', ahead: 1, behind: 1, truncated: false, operation: null, version: '0'.repeat(64),
    refs: [{ name: 'main', hash, type: 'local' }, { name: 'origin/main', hash: incoming, type: 'remote' }],
    changes: [],
  }
  const commands = []
  const errors = []
  const remotes = [remote]
  const files = [{ path: 'src/frete.ts', status: 'M' }, { path: 'tests/frete.test.ts', status: 'A' }]
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', async route => {
    const input = route.request().postDataJSON()
    const op = route.request().url().split('/').at(-1)
    const json = value => route.fulfill({ json: value })
    const failure = message => route.fulfill({ status: 422, json: { message } })
    if (op === 'status') return json(state)
    if (op === 'list') return json({ remotes })
    commands.push({ op, input })
    if (op === 'probe') return json({ branches: [{ name: 'main', hash: incoming }], tags: [{ name: 'v1', hash }] })
    if (op === 'prune-preview') return json({ obsolete: ['origin/antiga'], review: 'prune-ok' })
    if (op === 'integration-preview') return json({
      strategy: input.strategy, head: hash, hash: incoming, base: hash, ahead: 1, behind: 1,
      canIntegrate: input.strategy !== 'ff', reason: input.strategy === 'ff' ? 'As revisões divergiram.' : '',
      review: 'merge-ok', risks: ['src/frete.ts'], files, truncated: false,
    })
    if (op === 'push-preview') return json({
      head: state.head, oid: state.head, base: incoming, source: input.source, target: input.target,
      delete: input.delete, rewrite: false, review: 'push-ok', expected: incoming,
      count: 1, commits: [{ hash: state.head, subject: 'Atualiza cálculo do frete' }], files,
    })
    if (op === 'commit-preview') return json({
      base: hash, review: 'commit-ok', files, warnings: [], name: 'Ana', email: 'ana@example.test',
      signing: false, signByDefault: false, hooks: [], hooksAllowed: false, recent: [],
    })
    if (op === 'save') remotes.push({ name: input.name, url: input.url })
    if (op === 'fetch' && input.name === 'equipe') return failure('Acesso negado ao destino.')
    if (op === 'push' && commands.filter(item => item.op === 'push').length === 1) return failure('Envio recusado pelo servidor.')
    if (op === 'commit' || op === 'integrate') {
      state.head = state.refs[0].hash = combined
      state.changes = []
      state.behind = 0
    }
    state.version = String(commands.length).repeat(64)
    return json({ message: op === 'integrate' ? 'Integração concluída.' : op === 'push' ? 'Envio concluído.' : 'Feito', hash: state.head })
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
  return { commands, errors, panel, state }
}

export function gitRemoteTests({ workspace, click }) {
  test('Git sincroniza por etapas e mantém as prévias separadas até confirmar cada ação', async t => {
    const page = await workspace(t, 1440, 900)
    const { commands, errors, panel } = await setupRemote(page, click)
    await click(panel, 'Remotos')
    await click(panel, 'Sincronizar')
    await click(panel, 'Revisar integração')
    await panel.getByText('As revisões divergiram.').waitFor()
    assert.deepEqual(commands.map(c => c.op), ['fetch', 'probe', 'integration-preview'])
    await panel.getByLabel('Estratégia de integração').selectOption('merge')
    await click(panel, 'Revisar integração')
    await panel.getByText('Possíveis conflitos · 1').waitFor()
    await click(panel, 'Confirmar integração')
    await click(panel, 'Revisar envio')
    await panel.getByText(/Atualiza cálculo do frete/).waitFor()
    assert.deepEqual(commands.map(c => c.op), ['fetch', 'probe', 'integration-preview', 'integration-preview', 'integrate', 'push-preview'])
    assert.equal(commands[4].input.review, 'merge-ok')
    assert.equal(commands[5].input.target, 'main')
    await click(panel, 'Confirmar envio')
    await panel.getByText('Envio recusado pelo servidor.').waitFor()
    await click(panel, 'Revisar envio')
    await click(panel, 'Confirmar envio')
    await panel.locator('.git-sync').getByText('Envio concluído.').waitFor()
    assert.equal(commands.at(-1).input.expected, incoming)
    assert.equal(commands.at(-1).input.review, 'push-ok')
    assert.equal(commands.filter(c => c.op === 'integrate').length, 1)
    assert.deepEqual(errors, [])
  })

  test('Git conclui sincronização sem reenviar o mesmo commit e recusa integrar uma referência obsoleta', async t => {
    const page = await workspace(t, 1440, 900)
    const { commands, errors, panel, state } = await setupRemote(page, click)
    await click(panel, 'Remotos')
    state.head = incoming
    await click(panel, 'Sincronizar')
    await panel.getByText(/Sincronização concluída/).waitFor()
    state.refs[1].hash = combined
    await click(panel, 'Sincronizar')
    await panel.getByText(/A branch remota mudou/).waitFor()
    assert.deepEqual(commands.map(c => c.op), ['fetch', 'probe', 'fetch', 'probe'])
    assert.deepEqual(errors, [])
  })

  test('Git no celular configura destinos, lista tags e discrimina falhas de busca sem integrar', async t => {
    const page = await workspace(t, 390, 844, true)
    const { commands, errors, panel } = await setupRemote(page, click, true)
    await click(panel, 'Remotos')
    await click(panel, 'Testar acesso e listar referências')
    await panel.getByText(/Tags · 1/).waitFor()
    await click(panel, 'Voltar aos remotos')
    await click(panel, 'Adicionar remoto')
    await panel.getByLabel('Nome do remoto').fill('equipe')
    await panel.getByLabel('URL de leitura').fill('central.git')
    await click(panel, 'Salvar remoto')
    await panel.getByLabel('Incluir tags na busca').check()
    await click(panel, 'Buscar de todos (2)')
    await panel.getByText(/equipe · Acesso negado/).waitFor()
    await panel.getByText('origin · Busca concluída').waitFor()
    assert.deepEqual(commands.map(c => c.op), ['probe', 'save', 'fetch', 'fetch'])
    assert.equal(commands[3].input.tags, true)
    await page.setViewportSize({ width: 320, height: 750 })
    assert.ok(await panel.locator('.git-sync').evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    assert.deepEqual(errors, [])
  })

  test('Git exige confirmar o nome completo para excluir no remoto e separa a limpeza de cópias locais', async t => {
    const page = await workspace(t, 1440, 900)
    const { commands, errors, panel } = await setupRemote(page, click)
    await click(panel, 'Remotos')
    await click(panel, 'Enviar')
    await panel.getByLabel('Excluir no remoto').check()
    await panel.getByLabel('Nome no remoto').fill('rascunho')
    await click(panel, 'Revisar exclusão')
    const confirm = panel.getByRole('button', { name: 'Excluir no servidor' })
    const name = panel.getByLabel('Digite origin/rascunho para confirmar')
    await name.fill('rascunho')
    assert.equal(await confirm.isDisabled(), true)
    await name.fill('origin/rascunho')
    assert.equal(await confirm.isEnabled(), true)
    await click(panel, 'Voltar aos remotos')
    await click(panel, 'Revisar referências obsoletas')
    await panel.getByText('origin/antiga', { exact: true }).waitFor()
    assert.deepEqual(commands.map(c => c.op), ['push-preview', 'prune-preview'])
    await click(panel, 'Confirmar limpeza')
    await panel.getByRole('button', { name: 'Sincronizar' }).waitFor()
    assert.equal(commands.at(-1).op, 'prune')
    assert.equal(commands.at(-1).input.review, 'prune-ok')
    assert.deepEqual(errors, [])
  })

  test('Git cria o commit uma única vez e deixa repetir somente o envio após uma falha', async t => {
    const page = await workspace(t, 1440, 900)
    const { commands, errors, panel } = await setupRemote(page, click)
    await panel.locator('.git-composer > summary').click()
    await panel.getByLabel('Mensagem de commit', { exact: true }).fill('Ajusta tarifas')
    await click(panel, 'Revisar commit')
    await click(panel, 'Commit e enviar…')
    await panel.getByText(/Commit cccccccc salvo localmente/).waitFor()
    assert.deepEqual(commands.map(c => c.op), ['commit-preview', 'commit'])
    await click(panel, 'Revisar envio')
    await click(panel, 'Confirmar envio')
    await panel.getByText('Envio recusado pelo servidor.').waitFor()
    await panel.getByText(/Commit cccccccc salvo localmente/).waitFor()
    await click(panel, 'Revisar envio')
    await click(panel, 'Confirmar envio')
    await panel.getByText('Commit cccccccc salvo. Envio concluído.').waitFor()
    assert.equal(commands.filter(c => c.op === 'commit').length, 1)
    assert.deepEqual(errors, [])
  })
}
