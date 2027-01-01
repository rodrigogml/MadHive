import assert from 'node:assert/strict'
import test from 'node:test'

const head = 'a1389b12'.repeat(5)
const base = '6c24f393'.repeat(5)
const main = 'f37fa162'.repeat(5)
const path = 'src/frete.ts'
const point = 'worktree:' + 'f'.repeat(64)
const status = {
  head, root: '', roots: [''], branch: 'entrega', version: '1'.repeat(64), bare: false, shallow: false, remote: false,
  operation: null, upstream: null, push: null, ahead: null, behind: null, changes: [], truncated: false,
  refs: [{ type: 'local', name: 'main', hash: main }, { type: 'local', name: 'entrega', hash: head }],
}
const files = [{ path, status: 'M' }, { path: 'src/precos.ts', status: 'M' }, { path: 'logo.png', status: 'A' }]
const text = current => [
  'export function frete(total: number) {',
  current ? '  const limite = 180' : '  const limite = 150',
  '  if (total >= limite) return 0',
  '  const regional = calcularTaxa(total)',
  current ? '  return regional + adicional' : '  return regional + taxa',
  '}',
].join('\n')
const pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='

async function fixture(page) {
  const calls = [], errors = []
  page.on('pageerror', error => errors.push(error.message))
  await page.route('**/api/projects/mh/git/**', route => {
    const op = route.request().url().split('/').at(-1)
    const data = route.request().postDataJSON()
    calls.push({ op, ...data })
    const reply = json => route.fulfill({ json })
    if (op === 'status') return reply(status)
    if (op === 'history') return reply({ commits: [], more: false })
    if (op === 'investigation-lines') return reply({ lines: [], commits: [], more: false, total: 0 })
    if (op === 'review-worktrees') return reply({ items: [{ id: point, label: 'Disco · suporte' }] })
    if (op === 'review-range' || op === 'changes') return reply({ files, truncated: false, base: data.ancestor ? base : undefined })
    if (op === 'compare' || op === 'review-pair' || op === 'review-external') {
      const image = { image: pixel, text: null, notice: 'Imagem binária.', size: 68 }
      return data.path === 'logo.png' ? reply({ before: image, after: image }) :
        reply({ before: { text: text(false) }, after: { text: text(true) }, external: true, output: '@@ -2 +2 @@' })
    }
    return route.abort()
  })
  return { calls, errors }
}

export function gitReviewTests({ workspace, openFileTool, click }) {
  test('Git fixa a base comum, retoma arquivo e trecho, revisa por palavra e isola o progresso por par', async t => {
    const page = await workspace(t, 1440, 900)
    const { calls, errors } = await fixture(page)
    const panel = page.locator('#tool-section-git')
    const view = page.locator('#window-mad-editor .review.snapshot:visible')
    async function open(restored = false) {
      if (!restored) {
        await click(page, 'Selecionar projeto')
        await page.locator('#project-selector .projects button').click()
      }
      await page.locator('#tool-tab-git').click()
      if (await page.getByRole('button', { name: 'Fixar painel de ferramentas', exact: true }).count()) {
        await click(page, 'Fixar painel de ferramentas')
      }
      await click(panel, 'Referências')
    }
    await open()
    await panel.getByLabel('Versão base', { exact: true }).selectOption('local:main')
    await panel.getByLabel('Versão atual', { exact: true }).selectOption('head')
    await panel.getByLabel('Usar ancestral comum').check()
    await click(panel, 'Listar diferenças')
    await click(panel, 'Fixar revisão')
    await click(panel, 'Árvore de diferenças')
    await panel.getByLabel('Revisado · src/precos.ts').check()
    await panel.getByRole('button', { name: /^Comparar src\/frete/ }).click()
    await view.locator('.unified').waitFor()
    assert.equal(calls.find(c => c.op === 'compare').from, base)
    await click(view, 'Lado a lado')
    await click(view, 'Destacar palavras inteiras')
    await click(view, 'Próxima alteração')
    assert.deepEqual(await view.locator('.row.active .changed').allTextContents(), ['taxa', 'adicional'])
    await click(view, 'Mostrar espaços, tabulações e finais de linha')
    assert.match(await view.locator('.removed code').first().textContent(), /··const·limite·=·150LF/)
    await view.getByRole('slider').press('Home')
    await view.getByText('Alteração 1 de 2').waitFor()
    await view.getByRole('slider').press('End')
    await view.getByText('Alteração 2 de 2').waitFor()
    await click(view, 'Comparador externo autorizado')
    await view.getByText('@@ -2 +2 @@').waitFor()
    await click(view, 'Lado a lado')
    await page.reload()
    await page.locator('.stage').waitFor()
    await open(true)
    await click(panel, 'Retomar revisão fixada')
    await panel.getByText('1/3 revisados').waitFor()
    await click(panel, 'Continuar em ' + path)
    await view.getByText('Alteração 2 de 2').waitFor()
    await panel.getByLabel('Só pendentes').check()
    assert.equal(await panel.getByLabel('Revisado · src/precos.ts').count(), 0)
    await panel.getByLabel('Versão base', { exact: true }).selectOption('local:main')
    await click(panel, 'Listar diferenças')
    await panel.getByText('0/3 revisados').waitFor()
    assert.deepEqual(errors, [])
  })

  test('Git compara pastas de trabalho e imagens no MadEditor do celular sem transbordar', async t => {
    const page = await workspace(t, 390, 844, true)
    const { calls, errors } = await fixture(page)
    await click(page, 'Selecionar projeto')
    await page.locator('#project-selector .projects button').click()
    await click(page, 'Ferramentas')
    await click(page, 'Git')
    const panel = page.locator('#window-tool-git')
    await click(panel, 'Referências')
    await click(panel, 'Localizar outras pastas de trabalho')
    await panel.getByLabel('Versão base', { exact: true }).selectOption(point)
    await click(panel, 'Listar diferenças')
    await panel.getByRole('button', { name: /^Comparar logo/ }).tap()
    const view = page.locator('#window-mad-editor .review.snapshot:visible')
    await view.getByLabel('Divisor das imagens').fill('70')
    assert.equal(calls.find(call => call.op === 'review-pair').from, point)
    await click(view, 'Lado a lado')
    assert.equal(await view.locator('img').count(), 2)
    assert.ok(await view.locator('img').first().evaluate(img => img.naturalWidth > 0))
    for (const width of [320, 768, 1440]) {
      await page.setViewportSize({ width, height: 768 })
      assert.ok(await view.evaluate(element => element.scrollWidth <= element.clientWidth))
    }
    assert.deepEqual(errors, [])
  })

  test('Git segue o caminho do explorador e recebe apenas números da seleção no MadEditor', async t => {
    const page = await workspace(t, 1440, 900)
    const { calls, errors } = await fixture(page)
    await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
      entries: [{ name: 'frete.ts', type: 'file' }], nextOffset: null, totals: { directories: 0, files: 1 },
    } }))
    await page.route('**/api/projects/mh/files/preview', route => route.fulfill({
      headers: { 'X-Edit-Version': head }, json: { kind: 'text', text: text(false), encoding: 'utf-8' },
    }))
    const files = await openFileTool(page)
    await files.getByRole('button', { name: 'frete.ts', exact: true }).click({ button: 'right' })
    await click(files, 'Histórico no Git')
    await page.locator('#tool-section-git').getByText('Nenhum commit encontrado.').waitFor()
    assert.ok(calls.some(c => c.op === 'history' && c.path === 'frete.ts' && c.follow))
    await page.locator('#tool-tab-files').click()
    await click(files, 'Abrir arquivo frete.ts')
    const editor = page.locator('#window-mad-editor')
    await click(editor, 'Editar')
    const input = editor.getByRole('textbox', { name: 'Editar texto' })
    await input.press('Control+Home')
    await input.press('Shift+ArrowDown')
    await input.press('Shift+End')
    await click(editor, 'Histórico e autoria no Git')
    const request = page.waitForRequest('**/git/local/investigation-lines')
    await click(editor, 'Histórico da seleção')
    const body = (await request).postDataJSON()
    assert.equal(body.line, 1)
    assert.equal(body.endLine, 2)
    assert.equal(body.path, 'frete.ts')
    assert.ok(!JSON.stringify(body).includes('const limite'))
    assert.deepEqual(errors, [])
  })
}
