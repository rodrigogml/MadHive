import assert from 'node:assert/strict'
import test from 'node:test'

const child = 'loja/lib/precos'
const roots = ['loja', 'painel', child]
const old = 'c'.repeat(40)
const head = 'a'.repeat(40)
const link = { path: 'lib/precos', folder: child, url: 'repositorios/precos.git', recorded: old, indexed: old }

async function setup(page, click, mobile = false) {
  const errors = []
  const writes = []
  const seen = []
  let settings = { favorites: ['loja'], profiles: [], token: 'atual' }
  let staged = false
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', async route => {
    const data = route.request().postDataJSON()
    const op = route.request().url().split('/').at(-1)
    const json = value => route.fulfill({ json: value })
    const root = data.root ?? roots[0]
    const isParent = root === 'loja'
    const state = {
      version: String(roots.indexOf(root)).repeat(64), root, roots, branch: isParent ? 'main' : 'entrega', head,
      operation: null, changes: [], bare: false, shallow: false, remote: true,
      ahead: isParent ? 1 : 0, behind: root === 'painel' ? 2 : 0, truncated: false, refs: [],
    }
    if (op === 'status') return json(state)
    if (op === 'portfolio-settings') return json(settings)
    if (op === 'portfolio-item') return json({
      ...state, changed: isParent ? 2 : 0, staged: staged ? 1 : 0, conflicts: 0,
      files: isParent ? ['lib/precos', 'src/pedido.ts'] : [], identity: { name: 'Ana', email: 'ana@example.org' },
      remotes: [{ name: 'origin', url: 'repositorios/' + root.split('/').at(-1) + '.git' }],
      modules: isParent ? [{ ...link, indexed: staged ? head : old }] : [],
    })
    if (op === 'portfolio-preview') {
      seen.push(root)
      return json({
        head, oid: head, expected: old, review: 'revisto-' + root, count: 1,
        commits: [{ hash: head, subject: 'Atualiza preço' }], files: [{ path: 'preco.ts', status: 'M' }],
        truncated: false, dependencies: isParent ? [link] : [],
      })
    }
    if (['portfolio-publish', 'portfolio-save', 'module-stage', 'identity', 'fetch'].includes(op)) {
      writes.push({ op, ...data })
      if (op === 'module-stage') staged = true
      if (op === 'portfolio-save') {
        settings = { favorites: data.favorites, profiles: data.profiles, token: 'novo' }
        return json(settings)
      }
      if (op === 'portfolio-publish' && root === child && writes.filter(x => x.root === child).length === 1) {
        return route.fulfill({ status: 422, json: { message: 'Falha temporária no filho.' } })
      }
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
  await click(panel, 'Repositórios do projeto')
  await panel.getByRole('button', { name: 'Detalhes de ' + child }).waitFor()
  return { panel, writes, seen, errors }
}

export function gitPortfolioTests({ workspace, click }) {
  test('Git em lote bloqueia o pai após falha no filho e retoma só as raízes pendentes', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, writes, seen, errors } = await setup(page, click)
    for (const root of roots) await panel.getByLabel('Selecionar ' + root, { exact: true }).check()
    await click(panel, 'Lote (3)')
    await panel.getByLabel('Operação em lote').selectOption('publish')
    await click(panel, 'Revisar lote')
    await panel.getByRole('button', { name: 'Confirmar lote' }).waitFor()
    assert.deepEqual(writes, [])
    assert.deepEqual(seen, roots)
    await click(panel, 'Confirmar lote')
    await panel.getByText('Falha temporária no filho.').waitFor()
    await panel.getByText('Aguardando a publicação do filho.').waitFor()
    await click(panel, 'Retomar pendentes')
    await click(panel, 'Confirmar lote')
    await click(panel, 'Concluir e voltar')
    assert.deepEqual(seen, [...roots, child, 'loja'])
    assert.deepEqual(writes.map(x => x.root), [child, 'painel', child, 'loja'])
    for (const write of writes) {
      assert.equal(write.version, String(roots.indexOf(write.root)).repeat(64))
      assert.equal(write.confirmed, true)
      assert.equal(write.review, 'revisto-' + write.root)
    }
    assert.deepEqual(errors, [])
  })

  test('Git em lote recupera uma falha ao reabrir o painel e exige nova prévia e confirmação', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, writes, seen, errors } = await setup(page, click)
    await panel.getByLabel('Selecionar ' + child).check()
    await click(panel, 'Lote (1)')
    await panel.getByLabel('Operação em lote').selectOption('publish')
    await click(panel, 'Revisar lote')
    await click(panel, 'Confirmar lote')
    await panel.getByText('Falha temporária no filho.').waitFor()
    await click(panel, 'Repositórios do projeto')
    await click(panel, 'Repositórios do projeto')
    await click(panel, 'Retomar lote (1)')
    assert.equal(await panel.getByLabel('Operação em lote').inputValue(), 'publish')
    assert.equal(await panel.getByRole('button', { name: 'Confirmar lote' }).count(), 0)
    assert.deepEqual(seen, [child])
    await click(panel, 'Revisar lote')
    await click(panel, 'Confirmar lote')
    await click(panel, 'Concluir e voltar')
    assert.equal(await panel.getByRole('button', { name: 'Retomar lote (1)' }).count(), 0)
    assert.deepEqual(seen, [child, child])
    assert.deepEqual(writes.map(x => x.root), [child, child])
    assert.deepEqual(errors, [])
  })

  test('Git em lote pula revisão já enviada e refaz a prévia ao trocar a publicação por busca', async t => {
    const page = await workspace(t, 1440, 900)
    const { panel, writes, errors } = await setup(page, click)
    await page.route('**/git/remote/portfolio-preview', route => route.fulfill({ json: {
      expected: head, oid: head, skipped: true, dependencies: [],
    } }))
    await panel.getByLabel('Selecionar painel').check()
    await click(panel, 'Lote (1)')
    const mode = panel.getByLabel('Operação em lote')
    await mode.selectOption('publish')
    await click(panel, 'Revisar lote')
    await panel.getByText('O destino já contém esta revisão.').waitFor()
    await mode.selectOption('fetch')
    await click(panel, 'Revisar lote')
    await panel.getByText('Prévia conferida').waitFor()
    assert.deepEqual(writes, [])
    await click(panel, 'Confirmar lote')
    await click(panel, 'Concluir e voltar')
    assert.deepEqual(writes.map(x => [x.op, x.root, x.name]), [['fetch', 'painel', 'origin']])
    assert.deepEqual(errors, [])
  })

  test('Git em lote permite filtrar, favoritar e aplicar identidade a uma só raiz pelo celular', async t => {
    const page = await workspace(t, 390, 844, true)
    const { panel, writes, errors } = await setup(page, click, true)
    const filter = panel.getByLabel('Filtrar repositórios')
    await filter.fill('pedido.ts')
    assert.equal(await panel.locator('.portfolio article').count(), 1)
    await filter.clear()
    await click(panel, 'Favorito painel')
    await panel.locator('[aria-label="Favorito painel"][aria-pressed="true"]').waitFor()
    await click(panel, 'Somente favoritos')
    assert.equal(await panel.locator('.portfolio article').count(), 2)
    await click(panel, 'Perfis de autoria')
    await panel.getByLabel('Nome do perfil').fill('Trabalho')
    await panel.getByLabel('Nome de autoria').fill('Laura')
    await panel.getByLabel('E-mail de autoria').fill('laura@example.org')
    await page.setViewportSize({ width: 320, height: 720 })
    assert.ok(await panel.locator('.portfolio').evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await click(panel, 'Salvar perfil')
    await panel.getByText(/Perfil salvo/).waitFor()
    await panel.getByLabel('Selecionar painel').check()
    await click(panel, 'Lote (1)')
    await panel.getByLabel('Operação em lote').selectOption('identity')
    await click(panel, 'Revisar lote')
    assert.ok(await panel.locator('.batch').evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await click(panel, 'Confirmar lote')
    await click(panel, 'Concluir e voltar')
    assert.deepEqual(writes.map(x => x.op), ['portfolio-save', 'portfolio-save', 'identity'])
    assert.equal(writes[1].token, 'novo')
    assert.equal(writes[2].name, 'Laura')
    assert.equal(writes[2].root, 'painel')
    assert.deepEqual(errors, [])
  })

  test('Git em lote exige confirmação para preparar o gitlink e permite trocar para a raiz filha', async t => {
    const page = await workspace(t, 1440, 980)
    const { panel, writes, errors } = await setup(page, click)
    await click(panel, 'Detalhes de loja')
    await panel.getByText(link.url).waitFor()
    await click(panel, 'Preparar revisão atual')
    assert.deepEqual(writes, [])
    await click(panel, 'Confirmar · Preparar revisão atual')
    await panel.locator('.portfolio').getByText('Operação concluída.').waitFor()
    assert.equal(writes[0].path, 'lib/precos')
    assert.equal(writes[0].root, 'loja')
    assert.equal(writes[0].hash, head)
    await click(panel, 'Abrir submódulo')
    await panel.getByRole('button', { name: 'Consultar referências · entrega' }).waitFor()
    assert.equal(await panel.getByLabel('Repositório', { exact: true }).inputValue(), child)
    assert.deepEqual(errors, [])
  })
}
