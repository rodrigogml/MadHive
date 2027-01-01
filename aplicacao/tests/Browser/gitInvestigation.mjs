import assert from 'node:assert/strict'
import test from 'node:test'

const hash = 'a'.repeat(40)
const parent = 'b'.repeat(40)
const other = 'c'.repeat(40)
const date = '2026-12-30T16:00:00Z'
const path = 'src/cálculo novo.php'
const original = 'src/valor.php'
const commit = { hash, date, author: 'Ana', subject: 'Ajusta o valor do frete', parents: [parent] }
const initial = { hash: parent, date, author: 'José', subject: 'Calcula valor', parents: [] }
const branch = { ...commit, hash: other, subject: 'Integra a entrega', parents: [hash] }
const status = {
  roots: ['loja'], root: 'loja', branch: 'main', head: hash, bare: false, shallow: false, remote: false,
  upstream: null, push: null, ahead: null, behind: null, truncated: false, operation: null, version: '0'.repeat(64),
  refs: [{ name: 'main', hash, type: 'local' }, { name: 'v1', hash: parent, type: 'tag' }], changes: [],
}
const volume = { added: 10, removed: 1, binary: 0 }
const activity = {
  ...volume, count: 2, truncated: false, days: { '2026-12-30': 2 }, pathCount: 1,
  authors: [{ ...volume, name: 'Ana', commits: 2 }], paths: [{ ...volume, path, touches: 2 }],
}

async function setup(page, click) {
  const calls = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', route => {
    const op = route.request().url().split('/').at(-1)
    const input = route.request().postDataJSON()
    calls.push({ op, input })
    const json = data => route.fulfill({ json: data })
    if (op === 'status') return json(status)
    if (op === 'history') return json({
      commits: input.ref === other ? [branch] : input.ref === parent ? [initial] : [commit, initial], more: false,
      stashes: input.stashes ? { commits: [{ ...commit, hash: 'd'.repeat(40), subject: 'Rascunho de cálculo' }], more: false } : undefined,
    })
    if (op === 'investigation-lines') {
      if (input.view === 'selection') return json({ commits: [initial], more: false })
      if (input.path === 'vazio.txt') return route.fulfill({ status: 422, json: { message: 'Escolha um intervalo válido.' } })
      return json({
        total: 20, more: false,
        lines: [{ hash: parent, author: 'José', date, path: original, origin: 2, line: 7, text: 'return total', subject: initial.subject }],
      })
    }
    if (op === 'investigation-activity') return json(activity)
    if (op === 'investigation-links') return json({
      refs: input.hash === parent ? ['refs/heads/main', 'refs/tags/v1'] : ['refs/heads/main'],
      children: input.hash === parent ? [hash] : [other], truncated: false,
    })
    if (op === 'commit') return json({ files: [{ path, status: 'M' }], truncated: false })
    if (op === 'stash-files') return json({
      staged: { files: [] }, disk: { files: [{ path, status: 'M' }] }, untracked: { files: [] },
    })
    if (op === 'compare') return json({ before: { text: 'valor' }, after: { text: 'return total' } })
    return route.abort()
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  const mobile = page.viewportSize().width < 640
  if (mobile) {
    await click(page, 'Ferramentas')
    await click(page, 'Git')
  } else {
    await page.locator('#tool-tab-git').click()
    await click(page, 'Fixar painel de ferramentas')
  }
  const panel = page.locator(mobile ? '#window-tool-git' : '#tool-section-git')
  await click(panel, 'Histórico')
  const history = panel.locator('.git-history')
  await history.getByText(commit.subject, { exact: true }).waitFor()
  return { panel, history, errors, calls }
}

export function gitInvestigationTests({ workspace, click }) {
  test('Git navega com teclado, volta ao HEAD e limpa o resultado anterior ao recusar uma linha inexistente', async t => {
    const page = await workspace(t, 768, 900)
    const { history, errors } = await setup(page, click)
    const nodes = history.locator('button[data-hash]')
    await nodes.first().focus()
    await page.keyboard.press('ArrowDown')
    await page.keyboard.press('ArrowRight')
    await history.getByText('Contido em · main · tag v1').waitFor()
    assert.equal(await nodes.last().getAttribute('aria-expanded'), 'true')
    await page.keyboard.press('ArrowLeft')
    await click(history, 'Ir para HEAD')
    await history.getByText('Contido em · main', { exact: true }).waitFor()
    assert.equal(await nodes.first().getAttribute('aria-expanded'), 'true')
    await click(history, 'Autoria e histórico de linhas')
    await history.getByLabel('Arquivo versionado').fill('vazio.txt')
    await click(history, 'Ver autoria')
    await history.getByText('Escolha um intervalo válido.').waitFor()
    assert.equal(await nodes.count(), 0)
    assert.equal(await history.evaluate(node => node.scrollWidth <= node.clientWidth + 1), true)
    assert.deepEqual(errors, [])
  })

  test('Git segue pais, filhos externos à página e favoritos e abre as camadas do stash no grafo', async t => {
    const page = await workspace(t, 1440, 900)
    const { history, errors, calls } = await setup(page, click)
    await history.getByText(commit.subject).click()
    await click(history, 'Favoritar commit')
    await click(history, 'Pai · bbbbbbbb')
    await history.getByText('Contido em · main · tag v1').waitFor()
    await click(history, 'Filho · aaaaaaaa')
    await click(history, 'Filho · cccccccc')
    await history.getByText(branch.subject).waitFor()
    await click(history, 'Voltar à investigação anterior')
    await click(history, 'Favoritos e buscas salvas')
    await click(history, 'aaaaaaaa · ' + commit.subject)
    assert.equal(await history.getByRole('button', { name: 'Favoritar commit' }).getAttribute('aria-pressed'), 'true')
    await click(history, 'Exibição do histórico')
    await history.getByLabel('Grafo', { exact: true }).uncheck()
    await history.getByLabel('Stashes no histórico local').check()
    await history.getByText('Rascunho de cálculo').waitFor()
    await click(history, 'Exibição do histórico')
    assert.equal(await history.locator('.rail').count(), 0)
    await history.getByText('Rascunho de cálculo').click()
    await history.getByText('No disco').waitFor()
    assert.equal(calls.find(item => item.op === 'stash-files').input.index, 0)
    assert.deepEqual(errors, [])
  })

  test('Git salva e retoma filtros por texto alterado, padrão, período e autor e permite explorar a atividade', async t => {
    const page = await workspace(t, 1440, 900)
    const { history, errors, calls } = await setup(page, click)
    await click(history, 'Filtrar histórico')
    await history.getByLabel('Autor', { exact: true }).fill('Ana')
    await history.getByLabel('Padrão de nomes').fill('*.php')
    await history.getByLabel('Texto alterado').fill('valor')
    await history.getByLabel('Data inicial').fill('2026-12-01')
    await click(history, 'Buscar')
    await click(history, 'Favoritos e buscas salvas')
    await history.getByLabel('Nome da busca').fill('Valores de dezembro')
    await click(history, 'Salvar busca atual')
    await click(history, 'Ir para HEAD')
    await click(history, 'Favoritos e buscas salvas')
    await click(history, 'Valores de dezembro')
    await history.getByText(commit.subject, { exact: true }).waitFor()
    assert.deepEqual(calls.filter(c => c.op === 'history').at(-1).input, {
      root: 'loja', mode: 'local', author: 'Ana', changed: 'valor', pattern: '*.php', since: '2026-12-01', follow: false, offset: 0,
    })
    await click(history, 'Atividade por autor e período')
    await history.getByText('Mapa de mudanças').waitFor()
    assert.equal(calls.at(-1).input.pattern, '*.php')
    await history.getByText(path).click()
    await history.getByText(commit.subject).waitFor()
    assert.equal(calls.at(-1).input.path, path)
    assert.equal(calls.at(-1).input.pattern, undefined)
    await click(history, 'Voltar à investigação anterior')
    await click(history, 'Histórico de 2026-12-30 · 2 commits')
    await history.getByText(commit.subject).waitFor()
    assert.equal(calls.at(-1).input.since, '2026-12-30')
    assert.equal(calls.at(-1).input.until, '2026-12-30')
    assert.deepEqual(errors, [])
  })

  test('Git no celular investiga a seleção e abre a origem anterior à renomeação no MadEditor', async t => {
    const page = await workspace(t, 320, 844, true)
    const { history, errors, calls } = await setup(page, click)
    await click(history, 'Autoria e histórico de linhas')
    await history.getByLabel('Arquivo versionado').fill(path)
    await history.getByLabel('Linha inicial').fill('7')
    await click(history, 'Ver autoria')
    await history.getByText('Origem · src/valor.php · linha 2').waitFor()
    assert.equal(calls.at(-1).input.endLine, 7)
    assert.equal(await history.evaluate(node => node.scrollWidth <= node.clientWidth + 1), true)
    await click(history, 'Histórico da linha')
    await history.getByText(initial.subject, { exact: true }).waitFor()
    assert.equal(calls.at(-1).input.view, 'selection')
    await click(history, 'Voltar à investigação anterior')
    await click(history, 'Abrir origem da linha 7')
    await history.getByText('Contido em · main · tag v1').waitFor()
    await click(history, 'Voltar à investigação anterior')
    await click(history, 'Comparar origem')
    await page.locator('#window-mad-editor .review.snapshot:visible').waitFor()
    const comparison = calls.find(c => c.op === 'compare').input
    assert.equal(comparison.oldPath, original)
    assert.equal(comparison.path, path)
    assert.equal(comparison.from, parent)
    assert.equal(comparison.to, hash)
    assert.deepEqual(errors, [])
  })
}
