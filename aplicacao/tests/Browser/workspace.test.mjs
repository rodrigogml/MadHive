import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { after, before, test } from 'node:test'
import { chromium } from 'playwright'

let browser
let html

before(async () => {
  const manifest = JSON.parse(await readFile('public/build/manifest.json', 'utf8'))
  const entry = manifest['resources/js/app.ts']
  html = `<!doctype html><html lang="pt-BR"><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="test-token">
    <link rel="stylesheet" href="/design-system/tokens.css">
    <link rel="stylesheet" href="/design-system/themes.css">
    <script src="/design-system/appearance.js"></script>
    ${entry.css.map(file => `<link rel="stylesheet" href="/build/${file}">`).join('')}
    <script type="module" src="/build/${entry.file}"></script><div id="app"></div></html>`
  browser = await chromium.launch()
})
after(() => browser?.close())

// Usa o bundle real, com todas as requisições confinadas aos arquivos públicos e ao catálogo de teste.
async function workspace(t, width, height, hasTouch = false) {
  const page = await browser.newPage({ viewport: { width, height }, reducedMotion: 'reduce', hasTouch })
  t.after(() => page.close())
  page.setDefaultTimeout(5000)
  await page.route('**/*', route => {
    const { pathname } = new URL(route.request().url())
    if (pathname === '/') return route.fulfill({ contentType: 'text/html', body: html })
    if (pathname === '/api/projects') return route.fulfill({ json: [{ id: 'mh', name: 'MadHive' }] })
    if (pathname === '/api/projects/mh') return route.fulfill({ json: projectDetail })
    if (pathname === '/api/codex/usage') return route.fulfill({ json: usageCodex })
    if (/^\/(build|design-system)\//.test(pathname)) return route.fulfill({ path: 'public' + pathname })
    return route.abort()
  })
  await page.goto('https://madhive.test/')
  await page.locator('.stage').waitFor()
  return page
}

const click = (page, name) => page.getByRole('button', { name, exact: true }).click()
const projectDetail = { id: 'mh', name: 'MadHive', logo: null, path: 'C:/x/MadHive' }

async function openWindow(page, title) {
  if (page.viewportSize().width < 1024) {
    await click(page, 'Abrir menu')
    await page.locator('dialog#navigation[open]').waitFor()
    assert.equal(await page.locator('aside#navigation').count(), 0)
  }
  await click(page, 'Configurações')
  await click(page, title)
  const heading = page.getByRole('heading', { name: title, exact: true })
  await heading.waitFor()
  const icon = page.locator('.window-header:visible .window-symbol')
  const size = page.viewportSize().width <= 768 ? 36 : 44
  const box = await icon.boundingBox()
  assert.deepEqual([box.width, box.height], [size, size])
}

async function assertTaskbar(page) {
  await page.locator('.window-tasks').waitFor()
  assert.equal(await page.locator('.bottom-bar').isVisible(), false)
  const tasks = page.locator('.window-tasks button')
  assert.equal(await tasks.count(), 2)
  for (const task of await tasks.all()) {
    assert.equal((await task.innerText()).trim(), '')
    assert.equal(await task.evaluate(el => getComputedStyle(el).borderWidth), '0px')
    const target = await task.boundingBox()
    assert.ok(target.width >= 44 && target.height >= 44)
  }
  const inactive = await page.locator('#task-projects .task-icon').boundingBox()
  const active = await page.locator('#task-executor .task-icon').boundingBox()
  assert.equal(inactive.width, 22)
  assert.ok(active.width > inactive.width && active.width < 25)
  for (const theme of ['light', 'dark']) {
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
    for (const selector of ['#task-executor', '#task-executor .task-symbol', '#task-executor .task-icon']) {
      assert.equal(await page.locator(selector).evaluate(el => getComputedStyle(el).backgroundColor), 'rgba(0, 0, 0, 0)')
    }
  }
  const pill = page.locator('#task-executor .active-pill')
  await pill.waitFor()
  const { width, height } = await pill.boundingBox()
  assert.ok(width > height && height > 0)
  assert.ok(await pill.evaluate(el => parseFloat(getComputedStyle(el).borderRadius)) >= height / 2)
  await page.locator('#task-projects').click()
  await page.locator('#task-projects .active-pill').waitFor()
  assert.equal(await page.locator('.window-tasks .active-pill:visible').count(), 1)
  assert.equal(await page.locator('#window-projects').isVisible(), true)
}

test('os ícones dos títulos acompanham o tema sem alterar as dimensões', async t => {
  const page = await workspace(t, 1440, 900)
  await openWindow(page, 'Executor')
  for (const [width, size] of [[1440, 44], [390, 36]]) {
    await page.setViewportSize({ width, height: 900 })
    for (const theme of ['light', 'dark', 'light']) {
      await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
      const topbar = await page.locator('.topbar').evaluate(el => getComputedStyle(el).backgroundColor)
      const symbol = page.locator('.window-header .window-symbol')
      const box = await symbol.boundingBox()
      assert.deepEqual([box.width, box.height], [size, size])
      const style = await symbol.evaluate(el => {
        const css = getComputedStyle(el)
        return {
          background: css.backgroundColor, borderWidth: css.borderWidth, borderStyle: css.borderStyle,
          borderColor: css.borderColor, radius: parseFloat(css.borderRadius),
          stroke: getComputedStyle(el.querySelector('svg')).stroke,
        }
      })
      assert.ok(style.radius > 0)
      assert.equal(style.stroke, theme === 'light' ? 'rgb(255, 191, 22)' : 'rgb(255, 193, 60)')
      if (theme === 'light') {
        assert.equal(style.background, topbar)
        assert.equal(style.borderWidth, '0px')
      } else {
        assert.equal(style.background, 'rgba(0, 0, 0, 0)')
        assert.equal(style.borderWidth, '1px')
        assert.equal(style.borderStyle, 'solid')
        assert.equal(style.borderColor, style.stroke)
      }
    }
  }
})

test('a moldura do título acompanha a escala dos ícones', async t => {
  const page = await workspace(t, 1440, 900)
  await openWindow(page, 'Executor')
  const symbol = page.locator('.window-header .window-symbol')
  for (const [width, size] of [[1440, 44], [768, 36], [390, 36]]) {
    await page.setViewportSize({ width, height: 900 })
    for (const [componentScale, factor] of [['compact', .76], ['default', 1], ['comfortable', 1.28]]) {
      await page.evaluate(componentScale => window.madHiveAppearance.save({ theme: 'dark', componentScale }), componentScale)
      const frame = await symbol.boundingBox()
      const svg = await symbol.locator('svg').boundingBox()
      const { radius, border } = await symbol.evaluate(el => {
        const css = getComputedStyle(el)
        return { radius: parseFloat(css.borderRadius), border: css.borderWidth }
      })
      const scaled = (actual, base) => assert.ok(Math.abs(actual - base * factor) < .05,
        `${width}px, ${componentScale}: esperado ${base * factor}px, obtido ${actual}px`)
      scaled(frame.width, size)
      scaled(frame.height, size)
      scaled(svg.width, 24)
      scaled(svg.height, 24)
      scaled(radius, 12)
      assert.equal(border, '1px')
    }
  }
})

const systemCodex = {
  version: '1.9.0', source: 'path', managedVersion: null, sharedExecutable: null, installationId: 'a'.repeat(64),
  authenticated: true, email: 'teste@example.test', ready: true, defaultModel: null, models: [],
  workspace: 'C:/MadHive/Work',
  settings: {
    model: null, effort: null, serviceTier: null, showComments: false, reasoningSummary: 'none',
    showExecution: false, timeout: 120,
  },
  executable: 'C:/Program Files/Codex CLI/packages/standalone/current/bin/codex.exe',
}

// A franquia é carregada separadamente das operações da instalação e da conta.
const codexManagement = /\/api\/codex(?!\/usage)/
const usageCodex = {
  status: 'available',
  buckets: [{
    name: 'Codex', plan: 'Pro', block_reason: null,
    windows: [
      { kind: 'primary', used_percent: 12.5, duration_minutes: 300, resets_at: 2010000000 },
      { kind: 'secondary', used_percent: 0, duration_minutes: 10080, resets_at: 2010600000 },
    ],
    has_credits: true, unlimited_credits: false, credit_balance: '123.50',
  }],
  ordinary_usage_allowed: true, ordinary_usage_block_reason: null, available_reset_credits: 0,
  reset_credits: [], reset_window_exhausted: false, reset_block_reason: null,
}

async function assertTopNotice(page, message, warning = false) {
  const notice = page.locator('.floating-notice').filter({ hasText: message })
  await notice.waitFor()
  const box = await notice.boundingBox()
  const { width, height } = page.viewportSize()
  assert.ok(box.y >= 0 && box.y < height * .15)
  assert.ok(box.x >= 0 && Math.abs(box.x + box.width / 2 - width / 2) <= 1)
  assert.equal(await notice.evaluate(el => el.classList.contains('warning')), warning)
  assert.equal(await notice.evaluate(el => el.classList.contains('failure')), false)
  assert.equal(await page.locator('.panels .floating-notice, .panels .release').count(), 0)
}

async function assertCenteredLoading(container, label, top) {
  const line = container.locator('.content-loading[role="status"] > .loading-line')
  await line.waitFor()
  assert.equal((await line.innerText()).trim(), label)
  assert.ok(await line.locator('svg').isVisible())
  const area = await container.boundingBox()
  const box = await line.boundingBox()
  const centerY = ((top ?? area.y) + area.y + area.height) / 2
  assert.ok(Math.abs(box.x + box.width / 2 - area.x - area.width / 2) <= 1)
  assert.ok(Math.abs(box.y + box.height / 2 - centerY) <= 1)
}

test('o catálogo e o Briefing ocupam a área disponível enquanto os dados chegam', async t => {
  const page = await workspace(t, 1440, 900)
  const projects = Promise.withResolvers()
  const briefing = Promise.withResolvers()
  await page.route('**/api/projects', async route => route.fulfill({ json: await projects.promise }))
  await page.route('**/api/projects/mh/briefing', async route => route.fulfill(await briefing.promise))
  await page.goto('https://madhive.test/?project=mh')
  await assertCenteredLoading(page.locator('.work-area'), 'Carregando projetos…')
  await openWindow(page, 'Projetos')
  const title = await page.locator('#window-projects .window-header').boundingBox()
  await assertCenteredLoading(page.locator('#window-projects'), 'Carregando projetos…', title.y + title.height)
  projects.resolve([{ id: 'mh', name: 'MadHive' }])
  await page.locator('#window-projects .editor').waitFor()
  await click(page, 'Fechar Projetos')
  await click(page, 'Artefatos')
  await click(page, 'Discovery Briefing')
  const bar = await page.locator('.document .bar').boundingBox()
  await assertCenteredLoading(page.locator('.document'), 'Abrindo o Briefing…', bar.y + bar.height)
  briefing.resolve({ status: 404, json: {} })
  await page.getByRole('alert').waitFor()
  assert.equal(await page.locator('.content-loading').count(), 0)
})

test('o histórico mostra o carregamento ao abrir, mas mantém a conversa visível nas consultas periódicas', async t => {
  const page = await workspace(t, 1440, 900)
  const project = Promise.withResolvers()
  const initial = Promise.withResolvers()
  const poll = Promise.withResolvers()
  let calls = 0
  await page.route('**/piloto', route => route.fulfill({ contentType: 'text/html', body: html }))
  await page.route('**/api/workspace', async route => route.fulfill({ json: await project.promise }))
  await page.route('**/api/conversations/teste', async route => {
    if (++calls === 1) return route.fulfill({ json: await initial.promise })
    return route.fulfill({ json: await poll.promise })
  })
  await page.goto('https://madhive.test/piloto')
  await assertCenteredLoading(page.locator('.work-area'), 'Abrindo o piloto…')
  const thread = { id: 'teste', title: 'Escopo da calculadora' }
  project.resolve({ transport: 'simulated', conversations: [thread], briefing: {
    topics: { goal: { status: 'confirmed', value: 'Calculadora', source: 'Entrevista' } }, contexts: {},
  } })
  await assertCenteredLoading(page.locator('.history'), 'Carregando a conversa…')
  const messages = [{ id: '1', author: 'creator', text: 'Revisar o escopo', createdAt: '2026-12-22 10:00:00' }]
  const polling = page.waitForRequest('**/api/conversations/teste', { timeout: 5000 })
  initial.resolve({ ...thread, state: 'queued', messages })
  await page.getByText('Revisar o escopo', { exact: true }).waitFor()
  await polling
  assert.equal(await page.locator('.history .content-loading').count(), 0)
  assert.equal(await page.locator('.messages').isVisible(), true)
  poll.resolve({ ...thread, state: 'completed', messages })
  await page.locator('.waiting').waitFor({ state: 'hidden' })
})

for (const [width, height] of [[390, 844], [768, 1024], [1440, 900]]) {
  test(`o Executor recarrega o painel e consulta versões sem mover o conteúdo em ${width} px`, async t => {
    const page = await workspace(t, width, height, width < 1024)
    let response = Promise.withResolvers()
    let release = Promise.withResolvers()
    const calls = []
    await page.route(codexManagement, async route => {
      const request = route.request()
      calls.push([request.method(), new URL(request.url()).pathname])
      if (request.url().endsWith('/release')) {
        assert.equal(request.headers()['x-codex-installation'], systemCodex.installationId)
        return route.fulfill(await release.promise)
      }
      return route.fulfill(await response.promise)
    })
    await openWindow(page, 'Executor')
    const executor = page.locator('#window-executor')
    const header = await executor.locator('.window-header').boundingBox()
    await assertCenteredLoading(executor, 'Carregando configurações do Codex CLI…', header.y + header.height)
    response.resolve({ json: systemCodex })

    const panel = executor.locator('.settings-card.installation')
    const row = panel.locator('.available')
    const check = row.getByRole('button', { name: 'Verificar atualização' })
    const download = row.getByRole('button', { name: 'Atualizar versão' })
    await row.locator('[aria-busy="true"]').waitFor()
    assert.equal(await panel.locator('.content-loading').count(), 0)
    assert.deepEqual((await panel.locator('dt').allInnerTexts()).slice(0, 2), ['Versão', 'Versão disponível'])
    assert.equal(await check.isDisabled(), true)
    assert.equal(await download.isEnabled(), true)
    for (const icon of [check, download]) {
      assert.equal(await icon.innerText(), '')
      assert.equal(await icon.getAttribute('title'), await icon.getAttribute('aria-label'))
      assert.equal(await icon.locator('svg').isVisible(), true)
    }
    release.resolve({ json: { version: '1.10.0' } })
    await row.getByText('1.10.0').waitFor()
    assert.equal(await download.isEnabled(), true)
    assert.equal(await page.locator('.floating-notice').count(), 0)
    const number = await row.locator('dd span').boundingBox()
    const verify = await check.boundingBox()
    const update = await download.boundingBox()
    assert.ok(number.x + number.width <= verify.x && verify.x + verify.width <= update.x)
    const timeout = executor.locator('#codex-options fieldset > :last-child').getByRole('spinbutton', { name: /Tempo limite/ })
    await timeout.fill('61')
    await executor.locator('.settings-scroll').evaluate(el => { el.scrollTop = 0 })
    await page.evaluate(() => document.fonts.ready)
    assert.doesNotMatch(await executor.innerText(), /Discovery em modo somente leitura|Mensagens ao Discovery|Diagnosticar/)
    const table = await panel.locator('dl').boundingBox()
    const buttons = panel.locator('button.action')
    assert.deepEqual((await buttons.allInnerTexts()).map(label => label.trim()),
      ['Recarregar', 'Gerenciar instalações'])
    const boxes = await Promise.all((await buttons.all()).map(button => button.boundingBox()))
    for (const [index, box] of boxes.entries()) {
      const next = boxes[index + 1]
      assert.ok(box.x >= table.x - 1)
      if (next && next.y === box.y) {
        const gap = next.x - box.x - box.width
        assert.ok(gap >= 0 && gap <= 16)
      } else {
        if (next) assert.ok(next.y >= box.y + box.height)
        assert.ok(Math.abs(box.x + box.width - table.x - table.width) <= 1)
      }
    }
    const usage = executor.locator('.settings-card.usage')
    await usage.locator('meter').first().waitFor()
    const geometry = () => Promise.all(['.panels', '.settings-card.installation', '.settings-card.usage', '#codex-options', '.settings-actions'].map(
      selector => executor.locator(selector).boundingBox()))
    const before = await geometry()
    for (const result of [
      { json: { ...systemCodex, version: '1.9.1' } },
      { status: 502, json: { message: 'Falha ao ler a instalação.' } },
    ]) {
      response = Promise.withResolvers()
      release = Promise.withResolvers()
      await click(panel, 'Recarregar')
      await assertCenteredLoading(panel, 'Recarregando o painel…')
      assert.deepEqual(await geometry(), before)
      response.resolve(result)
      await panel.locator('.content-loading').waitFor({ state: 'hidden' })
      const notice = page.locator('.floating-notice')
      if (result.status) assert.ok((await notice.innerText()).includes(result.json.message))
      else {
        await row.locator('[aria-busy="true"]').waitFor()
        release.resolve({ json: { version: '1.9.1' } })
        await row.getByText('1.9.1').waitFor()
        await usage.locator('meter').first().waitFor()
        await assertTopNotice(page, 'Painel recarregado.')
        assert.equal(await download.isEnabled(), true)
      }
      assert.equal(await notice.getAttribute('role'), result.status ? 'alert' : 'status')
      assert.equal(await panel.locator('dl dd').first().innerText(), '1.9.1')
      assert.equal(await timeout.inputValue(), '61')
      assert.deepEqual(await geometry(), before)
    }
    for (const [version, message, warning] of [
      ['1.10.0', /Atualização disponível.*1\.10\.0/, true],
      ['1.9.1', 'A instalação está atualizada · 1.9.1', false],
    ]) {
      release = Promise.withResolvers()
      await check.click()
      await row.locator('[aria-busy="true"]').waitFor()
      assert.equal(await panel.locator('.content-loading').count(), 0)
      assert.equal(await download.isEnabled(), true)
      assert.deepEqual(await geometry(), before)
      release.resolve({ json: { version } })
      await assertTopNotice(page, message, warning)
      assert.equal(await row.locator('dd span').innerText(), version)
      assert.equal(await download.isEnabled(), true)
      assert.doesNotMatch(await panel.innerText(), /Atualização disponível|A instalação está atualizada/)
      assert.equal(await timeout.inputValue(), '61')
      assert.deepEqual(await geometry(), before)
    }
    assert.deepEqual(calls, [
      ['GET', '/api/codex'], ['GET', '/api/codex/release'],
      ['GET', '/api/codex'], ['GET', '/api/codex/release'], ['GET', '/api/codex'],
      ['GET', '/api/codex/release'], ['GET', '/api/codex/release'],
    ])
  })
}

test('a nova tentativa, a consulta de versão e o salvamento indicam a área em processamento', async t => {
  const page = await workspace(t, 1440, 900)
  const retry = Promise.withResolvers()
  const release = Promise.withResolvers()
  const save = Promise.withResolvers()
  let first = true
  await page.route('**/api/codex', async route => {
    if (first) {
      first = false
      return route.fulfill({ status: 502, json: { message: 'Erro de leitura.' } })
    }
    const response = route.request().method() === 'POST' ? save : retry
    return route.fulfill({ json: await response.promise })
  })
  await page.route('**/api/codex/release', async route => route.fulfill({ json: await release.promise }))
  await openWindow(page, 'Executor')
  await click(page, 'Recarregar')
  const executor = page.locator('#window-executor')
  const header = await executor.locator('.window-header').boundingBox()
  await assertCenteredLoading(executor, 'Carregando configurações do Codex CLI…', header.y + header.height)
  retry.resolve(systemCodex)
  const available = executor.locator('.available')
  await available.locator('[aria-busy="true"]').waitFor()
  await executor.locator('.usage meter').first().waitFor()
  assert.equal(await executor.locator('.content-loading').count(), 0)
  release.resolve({ version: '1.10.0' })
  await available.getByText('1.10.0').waitFor()
  assert.equal(await page.locator('.floating-notice').count(), 0)
  await executor.getByRole('spinbutton').fill('70')
  await click(page, 'Salvar alterações')
  await assertCenteredLoading(executor.locator('#codex-options'), 'Salvando configurações…')
  save.resolve({ ...systemCodex, settings: { ...systemCodex.settings, timeout: 70 } })
  await assertTopNotice(page, 'Configurações salvas.')
  await click(page, 'Fechar aviso')
  assert.equal(await page.locator('.floating-notice').count(), 0)
})

test('o caminho fica na tabela e aparece por inteiro ao passar o mouse, focar ou pressionar', async t => {
  const page = await workspace(t, 390, 844, true)
  await page.route('**/api/codex', route => route.fulfill({ json: systemCodex }))
  await openWindow(page, 'Executor')
  const panel = page.locator('.installation.settings-card')
  const title = await panel.getByText('Instalação', { exact: true }).boundingBox()
  const state = await panel.getByText('Pronto para usar').boundingBox()
  assert.ok(title.x + title.width < state.x && Math.abs(title.y + title.height / 2 - state.y - state.height / 2) < 1)
  assert.equal(await page.getByRole('heading', { name: 'Codex CLI' }).count(), 0)
  assert.equal(await panel.locator('details').count(), 0)
  const path = panel.locator('dl dd .executable-path').filter({ hasText: systemCodex.executable })
  const workspaceRow = panel.locator('dl > div').filter({ hasText: 'Workspace' })
  assert.equal(await workspaceRow.locator('.executable-path').innerText(), systemCodex.workspace)
  assert.deepEqual((await panel.locator('dt').allInnerTexts()).slice(-2), ['Executável', 'Workspace'])
  const tip = page.getByRole('tooltip')
  assert.ok(await path.evaluate(el => el.scrollWidth > el.clientWidth && getComputedStyle(el).textOverflow === 'ellipsis'))
  const { x, y, width, height } = await path.boundingBox()
  const cdp = await page.context().newCDPSession(page)
  const touch = type => cdp.send('Input.dispatchTouchEvent', {
    type, touchPoints: type === 'touchEnd' ? [] : [{ x: x + width / 2, y: y + height / 2 }],
  })
  await touch('touchStart')
  await tip.waitFor()
  await touch('touchEnd')
  assert.equal(await tip.innerText(), systemCodex.executable)
  const box = await tip.boundingBox()
  assert.ok(box.x >= 0 && box.x + box.width <= 390 && box.y >= 0 && box.y + box.height <= 844)
  await panel.locator('h2').tap()
  await tip.waitFor({ state: 'hidden' })
  await page.setViewportSize({ width: 1440, height: 900 })
  await path.hover()
  assert.equal(await tip.innerText(), systemCodex.executable)
  await page.mouse.move(1, 1)
  await tip.waitFor({ state: 'hidden' })
  await page.getByRole('button', { name: 'Recarregar', exact: true }).focus()
  await page.keyboard.press('Shift+Tab')
  await tip.waitFor()
  assert.equal(await tip.innerText(), systemCodex.workspace)
  await page.keyboard.press('Escape')
  await tip.waitFor({ state: 'hidden' })
})

test('o download permanece habilitado, consulta novamente e explica quando a versão já é atual', async t => {
  const page = await workspace(t, 390, 844, true)
  const automatic = Promise.withResolvers()
  const manual = Promise.withResolvers()
  const checks = []
  const writes = []
  await page.route(codexManagement, async route => {
    const request = route.request()
    if (request.method() === 'POST') writes.push(request.url())
    if (!request.url().endsWith('/release')) return route.fulfill({ json: systemCodex })
    checks.push(request.headers()['x-codex-installation'])
    return route.fulfill({ json: await (checks.length === 1 ? automatic : manual).promise })
  })
  await openWindow(page, 'Executor')
  const row = page.locator('.installation .available')
  await row.locator('[aria-busy="true"]').waitFor()
  const download = row.getByRole('button', { name: 'Atualizar versão' })
  assert.equal(await download.isEnabled(), true)
  await download.tap()
  const consulting = page.getByRole('dialog', { name: 'Verificando atualização' })
  await assertCenteredLoading(consulting.locator('.progress'), 'Consultando a versão disponível…')
  manual.resolve({ version: systemCodex.version })
  const dialog = page.getByRole('dialog', { name: 'Codex CLI atualizado' })
  await dialog.getByRole('status').filter({ hasText: /já está na versão mais recente.*1\.9\.0/ }).waitFor()
  assert.equal(await dialog.getByRole('button', { name: 'Confirmar atualização' }).count(), 0)
  await click(dialog, 'Fechar')
  automatic.resolve({ version: systemCodex.version })
  await row.locator('[aria-busy="false"]').waitFor()
  assert.equal(await download.isEnabled(), true)
  await download.tap()
  await dialog.waitFor()
  await click(dialog, 'Fechar')
  assert.deepEqual(checks, Array(3).fill(systemCodex.installationId))
  assert.deepEqual(writes, [])
})

test('a atualização confirma a instalação ativa e exibe cada evento até concluir no mesmo diálogo', async t => {
  const page = await workspace(t, 390, 844, true)
  const writes = []
  const checks = []
  const updated = { ...systemCodex, version: '1.10.0', installationId: 'd'.repeat(64) }
  await page.route(codexManagement, route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (request.method() === 'POST') {
      writes.push([path, request.postDataJSON()])
      assert.match(request.headers().accept, /application\/x-ndjson/)
      return route.fulfill({ contentType: 'application/x-ndjson', body: '' })
    }
    if (path.endsWith('/release')) {
      checks.push(request.headers()['x-codex-installation'])
      return route.fulfill({ json: { version: checks.length === 1 ? systemCodex.version : updated.version } })
    }
    return route.fulfill({ json: systemCodex })
  })
  // route.fulfill entrega o corpo de uma vez. O fluxo controlado separa os pacotes
  // para observar o diálogo entre eventos, inclusive quando uma linha chega em partes.
  await page.evaluate(() => {
    const request = window.fetch
    window.fetch = async (...args) => {
      const response = await request(...args)
      if (!response.headers.get('Content-Type')?.includes('application/x-ndjson')) return response
      const stream = new ReadableStream({
        start(controller) {
          window.sendChunk = text => text === null ? controller.close() : controller.enqueue(new TextEncoder().encode(text))
        },
      })
      return new Response(stream, { headers: response.headers })
    }
  })
  const send = text => page.evaluate(text => window.sendChunk(text), text)
  await openWindow(page, 'Executor')
  await page.getByRole('spinbutton').fill('61')
  await page.locator('.available').getByText(systemCodex.version).waitFor()
  await click(page, 'Atualizar versão')
  const dialog = page.getByRole('dialog', { name: 'Atualizar o Codex CLI?' })
  assert.match(await dialog.innerText(), /instalação do sistema.*1\.9\.0.*1\.10\.0/is)
  assert.equal(await dialog.getByText(systemCodex.executable).isVisible(), true)
  await click(dialog, 'Cancelar')
  assert.equal(await page.locator('dialog:modal').count(), 0)
  assert.deepEqual(writes, [])

  await click(page, 'Atualizar versão')
  await click(dialog, 'Confirmar atualização')
  const working = page.getByRole('dialog', { name: 'Atualizando o Codex CLI' })
  await assertCenteredLoading(working.locator('.progress'), 'Conferindo a instalação e a versão…')
  await page.waitForFunction(() => typeof window.sendChunk === 'function')
  await page.keyboard.press('Escape')
  assert.ok(await working.isVisible())
  assert.equal(await page.locator('.installation .content-loading').count(), 0)
  await send('{"step":"down')
  await send('load"}\n')
  await working.getByText('Baixando o Codex CLI…').waitFor()
  await send('{"step":"run"}\n')
  await working.getByText('Executando o atualizador do Codex CLI…').waitFor()
  await send('{"step":"confirm"}\n')
  await working.getByText('Confirmando a versão em uso…').waitFor()
  assert.equal(await page.locator('.installation dl dd').first().innerText(), systemCodex.version)
  await send(JSON.stringify({ result: updated }) + '\n')
  await send(null)
  const finished = page.getByRole('dialog', { name: 'Atualização concluída' })
  await finished.getByRole('status').filter({ hasText: updated.version }).waitFor()
  assert.deepEqual(writes, [['/api/codex/update', { version: updated.version, installationId: systemCodex.installationId }]])
  await click(finished, 'Fechar')
  await page.locator('.available [aria-busy="false"]').waitFor()
  assert.equal(await page.getByRole('spinbutton').inputValue(), '61')
  assert.equal(await page.locator('.installation dl dd').first().innerText(), updated.version)
  assert.equal(await page.getByRole('button', { name: 'Atualizar versão' }).isEnabled(), true)
  assert.deepEqual(checks, [systemCodex.installationId, systemCodex.installationId, systemCodex.installationId, updated.installationId])
})

for (const [failure, response, expected] of [
  ['conflito na instalação', { status: 409, json: { message: 'O executável está em uso.' } }, 'O executável está em uso.'],
  ['falha no download', { contentType: 'application/x-ndjson', body: '{"step":"download"}\n{"error":"Download interrompido."}\n' }, 'Download interrompido.'],
  ['fluxo incompleto', { contentType: 'application/x-ndjson', body: '{"step":"verify"}\n' }, 'A transmissão terminou sem confirmar o resultado'],
  ['resposta inválida', { contentType: 'application/x-ndjson', body: '{"step":"verify"}\ninvalid\n' }, 'O servidor enviou uma resposta inválida'],
]) {
  test('o diálogo preserva a instalação após ' + failure, async t => {
    const page = await workspace(t, 768, 1024)
    const active = { ...systemCodex, source: 'managed', managedVersion: '1.9.0', installationId: 'c'.repeat(64) }
    const writes = []
    await page.route(codexManagement, route => {
      const request = route.request()
      const path = new URL(request.url()).pathname
      if (request.method() === 'POST') writes.push([path, request.postDataJSON()])
      if (path.endsWith('/release')) return route.fulfill({ json: { version: '1.10.0' } })
      if (path.endsWith('/update')) return route.fulfill(response)
      return route.fulfill({ json: active })
    })
    await openWindow(page, 'Executor')
    await click(page, 'Atualizar versão')
    await click(page, 'Confirmar atualização')
    const dialog = page.getByRole('dialog', { name: 'Falha na atualização' })
    await dialog.getByRole('alert').filter({ hasText: expected }).waitFor()
    assert.equal(await page.locator('.floating-notice').count(), 0)
    assert.deepEqual(writes, [['/api/codex/update', { version: '1.10.0', installationId: active.installationId }]])
    await click(dialog, 'Fechar')
    assert.equal(await page.locator('.installation dl dd').first().innerText(), active.version)
    assert.ok(await page.locator('.installation dl').getByText('Cópia do MadHive', { exact: true }).isVisible())
  })
}

test('instalar uma cópia e voltar ao sistema são ações separadas da atualização', async t => {
  const page = await workspace(t, 768, 1024)
  const writes = []
  const checks = []
  const copy = { id: '1.10.0', version: '1.10.0' }
  const installed = { ...systemCodex, source: 'managed', managedVersion: copy.id, version: copy.version,
    installationId: 'c'.repeat(64) }
  await page.route(codexManagement, route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (request.method() === 'POST') writes.push([path, request.postDataJSON()])
    if (path.endsWith('/installations')) return route.fulfill({ json: { system: true, managed: writes.length ? [copy] : [], shared: [] } })
    if (path.endsWith('/release')) {
      checks.push(request.headers()['x-codex-installation'])
      return route.fulfill({ json: { version: copy.version } })
    }
    if (path.endsWith('/install')) return route.fulfill({
      contentType: 'application/x-ndjson',
      body: '{"step":"download"}\n{"step":"verify"}\n{"step":"install"}\n{"step":"activate"}\n' + JSON.stringify({ result: installed }) + '\n',
    })
    return route.fulfill({ json: systemCodex })
  })
  await openWindow(page, 'Executor')
  const manager = page.getByRole('dialog', { name: 'Gerenciar instalações' })
  const confirm = page.getByRole('dialog', { name: 'Instalar uma cópia do Codex CLI?' })
  await page.locator('.available').getByText(copy.version).waitFor()
  await click(page, 'Gerenciar instalações')
  await click(manager, 'Instalar cópia do MadHive')
  await click(confirm, 'Voltar')
  await manager.waitFor()
  assert.deepEqual(writes, [])
  await click(manager, 'Instalar cópia do MadHive')
  await click(confirm, 'Instalar e usar')
  const done = page.getByRole('dialog', { name: 'Instalação concluída' })
  await done.getByRole('status').filter({ hasText: 'instalada e está em uso' }).waitFor()
  await click(done, 'Fechar')
  const panel = page.locator('.installation')
  await panel.getByText('Cópia do MadHive', { exact: true }).waitFor()
  await panel.locator('.available [aria-busy="false"]').waitFor()
  assert.equal(await panel.getByRole('button', { name: 'Atualizar versão' }).isEnabled(), true)
  await click(page, 'Gerenciar instalações')
  await manager.getByText('Em uso', { exact: true }).waitFor()
  for (const name of ['Instalar cópia do MadHive', 'Usar esta cópia', 'Excluir cópia']) {
    assert.equal(await manager.getByRole('button', { name }).count(), 0)
  }
  await click(manager, 'Usar instalação do sistema')
  await panel.getByText('Sistema', { exact: true }).waitFor()
  await panel.locator('.available [aria-busy="false"]').waitFor()
  assert.equal(await panel.getByRole('button', { name: 'Atualizar versão' }).isEnabled(), true)
  assert.deepEqual(writes, [['/api/codex/install', { version: copy.version }], ['/api/codex/system', {}]])
  assert.deepEqual(checks, [systemCodex.installationId, undefined, undefined, installed.installationId, systemCodex.installationId])
})

test('a exclusão de uma cópia inativa exige confirmação e preserva a seleção mesmo se o servidor recusar', async t => {
  const page = await workspace(t, 390, 844, true)
  const copy = { id: '1.8.0', version: '1.10.0' }
  const catalog = { system: true, managed: [copy], shared: [systemCodex.executable] }
  const writes = []
  const removal = Promise.withResolvers()
  await page.route(codexManagement, async route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (request.method() === 'POST') {
      assert.equal(request.headers()['x-csrf-token'], 'test-token')
      writes.push([path, request.postDataJSON()])
      if (writes.length === 1) return route.fulfill({ status: 409, json: { message: 'A cópia ainda está em uso.' } })
      return route.fulfill({ json: await removal.promise })
    }
    if (path.endsWith('/installations')) return route.fulfill({ json: catalog })
    if (path.endsWith('/release')) return route.fulfill({ json: { version: copy.version } })
    return route.fulfill({ json: systemCodex })
  })
  await openWindow(page, 'Executor')
  await click(page, 'Gerenciar instalações')
  const manager = page.getByRole('dialog', { name: 'Gerenciar instalações' })
  const confirmation = page.getByRole('dialog', { name: 'Excluir cópia do MadHive?' })
  const install = manager.getByRole('button', { name: 'Instalar cópia do MadHive' })
  const row = manager.locator('.copy').filter({ hasText: copy.version })
  await row.waitFor()
  assert.deepEqual(await row.getByRole('button').allInnerTexts(), ['Usar esta cópia', 'Excluir cópia'])
  assert.equal(await install.count(), 0)
  await click(row, 'Excluir cópia')
  assert.match(await confirmation.innerText(), /1\.10\.0/)
  await click(confirmation, 'Cancelar')
  await row.waitFor()
  assert.deepEqual(writes, [])
  await click(row, 'Excluir cópia')
  await click(confirmation, 'Confirmar exclusão')
  await manager.getByRole('alert').filter({ hasText: 'A cópia ainda está em uso.' }).waitFor()
  assert.ok(await row.isVisible())
  assert.equal(await install.count(), 0)
  await click(manager, 'Fechar aviso')
  await click(row, 'Excluir cópia')
  await click(confirmation, 'Confirmar exclusão')
  await assertCenteredLoading(confirmation.locator('.body'), 'Excluindo a cópia do MadHive…')
  removal.resolve({ ...catalog, managed: [] })
  await install.waitFor()
  assert.equal(await row.count(), 0)
  await assertTopNotice(page, 'Cópia excluída.')
  await click(manager, 'Fechar')
  assert.deepEqual(writes, [['/api/codex/managed/remove', copy], ['/api/codex/managed/remove', copy]])
  assert.equal(await page.locator('.installation dl dd').first().innerText(), systemCodex.version)
  assert.ok(await page.locator('.installation').getByText('Sistema', { exact: true }).isVisible())
})

for (const [width, height] of [[390, 844], [768, 1024], [1440, 900]]) {
  test('o gerenciador carrega no diálogo e o combo seleciona e fecha em ' + width + ' px', async t => {
    const touch = width < 1024
    const page = await workspace(t, width, height, touch)
    const executable = 'C:/Ferramentas compartilhadas/Versão estável/Codex/codex.exe'
    const selected = { ...systemCodex, executable, sharedExecutable: executable, version: '1.10.0', installationId: 'b'.repeat(64) }
    const loading = Promise.withResolvers()
    const selecting = Promise.withResolvers()
    const writes = []
    const checks = []
    await page.route(codexManagement, async route => {
      const request = route.request()
      const path = new URL(request.url()).pathname
      if (request.method() === 'POST') writes.push([path, request.postDataJSON()])
      if (path.endsWith('/installations')) return route.fulfill({ json: await loading.promise })
      if (path.endsWith('/release')) {
        checks.push(request.headers()['x-codex-installation'])
        return route.fulfill({ json: { version: selected.version } })
      }
      if (path.endsWith('/system')) return route.fulfill({ json: await selecting.promise })
      return route.fulfill({ json: systemCodex })
    })
    await openWindow(page, 'Executor')
    const panel = page.locator('.settings-card.installation')
    await panel.locator('.available').getByText(selected.version).waitFor()
    await click(panel, 'Gerenciar instalações')
    const manager = page.getByRole('dialog', { name: 'Gerenciar instalações' })
    await assertCenteredLoading(manager.locator('.body'), 'Consultando instalações…')
    assert.equal(await panel.locator('.content-loading').count(), 0)
    loading.resolve({ system: true, managed: [], shared: [systemCodex.executable, executable] })
    const combo = manager.getByRole('combobox', { name: /Caminho do executável/ })
    const list = manager.getByRole('listbox')
    const options = list.getByRole('option')
    await combo.click()
    assert.equal(await manager.getByRole('button', { name: 'Atualizar versão' }).count(), 0)
    const box = await list.boundingBox()
    const field = await combo.boundingBox()
    assert.ok(Math.abs(box.x - field.x) < 1 && Math.abs(box.width - field.width) < 1)
    assert.ok(box.y >= 0 && box.y + box.height <= height)
    assert.equal(await list.evaluate(el => el.scrollWidth <= el.clientWidth), true)
    assert.equal(await options.count(), 2)
    await combo.fill('estavel')
    assert.equal(await options.count(), 1)
    if (touch) await options.first().tap()
    else await options.first().click()
    assert.equal(await combo.inputValue(), executable)
    assert.equal(await list.isVisible(), false)
    await click(manager, 'Mostrar opções')
    assert.equal(await options.count(), 2)
    await combo.press('Escape')
    assert.equal(await list.isVisible(), false)
    assert.equal(await manager.isVisible(), true)
    assert.deepEqual(writes, [])
    await click(manager, 'Usar executável')
    await assertCenteredLoading(manager.locator('.body'), 'Validando e selecionando o executável…')
    assert.equal(await panel.locator('.content-loading').count(), 0)
    const nextUsage = page.waitForRequest(request => request.url().endsWith('/api/codex/usage')
      && request.headers()['x-codex-installation'] === selected.installationId, { timeout: 5000 })
    selecting.resolve(selected)
    await nextUsage
    await panel.locator('.executable-path').filter({ hasText: executable }).waitFor()
    await panel.locator('.available [aria-busy="false"]').waitFor()
    await assertTopNotice(page, 'Instalação selecionada.')
    assert.equal(await manager.isVisible(), false)
    assert.deepEqual(writes, [['/api/codex/system', { executable }]])
    assert.deepEqual(checks, [systemCodex.installationId, selected.installationId])
    assert.equal(await panel.getByRole('button', { name: 'Atualizar versão' }).isEnabled(), true)
    await click(panel, 'Gerenciar instalações')
    await combo.waitFor()
    assert.equal(await combo.inputValue(), executable)
    assert.equal(await manager.getByRole('button', { name: 'Usar executável' }).isEnabled(), true)
    await click(manager, 'Usar executável')
    await manager.waitFor({ state: 'hidden' })
    assert.equal(await page.locator('.floating-notice').count(), 0)
    assert.deepEqual(writes, [['/api/codex/system', { executable }]])
  })
}

test('o combo mantém o diálogo após uma falha, aceita teclado e preserva os espaços digitados', async t => {
  const page = await workspace(t, 1440, 900)
  const manual = 'D:/Outra instalação/codex.exe'
  const writes = []
  await page.route(codexManagement, route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path.endsWith('/installations')) return route.fulfill({ json: { system: true, managed: [], shared: [systemCodex.executable] } })
    if (path.endsWith('/release')) return route.fulfill({ json: { version: '1.10.0' } })
    if (path.endsWith('/system')) {
      writes.push(request.postDataJSON())
      if (writes.length === 1) return route.fulfill({ status: 409, json: { message: 'Seleção indisponível.' } })
      return route.fulfill({ json: { ...systemCodex, executable: manual, sharedExecutable: manual, installationId: 'b'.repeat(64) } })
    }
    return route.fulfill({ json: systemCodex })
  })
  await openWindow(page, 'Executor')
  await click(page, 'Gerenciar instalações')
  const manager = page.getByRole('dialog', { name: 'Gerenciar instalações' })
  const field = manager.getByRole('combobox')
  await click(manager, 'Usar executável')
  await manager.getByRole('alert').filter({ hasText: 'Selecione um executável' }).waitFor()
  assert.deepEqual(writes, [])
  await click(manager, 'Fechar aviso')
  await field.press('ArrowDown')
  await field.press('Enter')
  assert.equal(await field.inputValue(), systemCodex.executable)
  assert.deepEqual(writes, [])
  await click(manager, 'Usar executável')
  await manager.getByRole('alert').filter({ hasText: 'Seleção indisponível.' }).waitFor()
  assert.equal(await field.inputValue(), systemCodex.executable)
  await field.fill('')
  await field.pressSequentially(manual)
  await click(manager, 'Usar executável')
  await page.locator('.installation .executable-path').filter({ hasText: manual }).waitFor()
  assert.deepEqual(writes, [{ executable: systemCodex.executable }, { executable: manual }])
})

test('o Executor consulta, salva e recarrega preferências no domínio da aplicação', async t => {
  const page = await workspace(t, 390, 844)
  const methods = []
  let settings = { ...systemCodex.settings }
  await page.route('https://madhive.test/api/codex', route => {
    const request = route.request()
    methods.push(request.method())
    if (request.method() === 'POST') {
      assert.equal(request.headers()['x-csrf-token'], 'test-token')
      settings = request.postDataJSON()
      assert.deepEqual(settings, { ...systemCodex.settings, timeout: 60 })
    }
    return route.fulfill({ json: { ...systemCodex, settings } })
  })
  await openWindow(page, 'Executor')
  const timeout = page.getByRole('spinbutton')
  await click(page, 'Salvar alterações')
  await assertTopNotice(page, 'As configurações já estão salvas.')
  assert.deepEqual(methods, ['GET'])
  await timeout.fill('60')
  await click(page, 'Salvar alterações')
  await page.getByText('Configurações salvas.').waitFor()
  await click(page, 'Fechar Executor')
  await openWindow(page, 'Executor')
  assert.equal(await timeout.inputValue(), '60')
  assert.deepEqual(methods, ['GET', 'POST', 'GET'])
})

// O catálogo responde apenas com a identidade. A edição precisa consultar a pasta no detalhe.
async function projectCatalog(page) {
  const records = new Map([[projectDetail.id, { ...projectDetail }]])
  const writes = []
  await page.route(/\/api\/projects(?:\/[^/?]+)?$/, async route => {
    const request = route.request()
    const id = new URL(request.url()).pathname.split('/')[3]
    const method = request.method()
    if (method === 'GET') {
      if (!id) return route.fulfill({ json: [...records.values()].map(({ id, name, logo }) => ({ id, name, logo })) })
      return route.fulfill({ json: records.get(id) })
    }
    assert.equal(request.headers()['x-csrf-token'], 'test-token')
    writes.push([method, id])
    if (method === 'DELETE') {
      assert.equal(records.delete(id), true)
      return route.fulfill({ status: 204 })
    }
    const data = request.postDataJSON()
    if (method === 'POST') {
      assert.equal(id, undefined)
      const project = { id: 'novo', ...data }
      records.set(project.id, project)
      return route.fulfill({ status: 201, json: project })
    }
    assert.equal(method, 'PUT')
    assert.ok(records.has(id))
    records.set(id, { id, ...data })
    return route.fulfill({ json: records.get(id) })
  })
  return { records, writes }
}

async function openProjects(page) {
  await openWindow(page, 'Projetos')
  const frame = page.locator('#window-projects')
  const name = frame.getByLabel('Nome do projeto', { exact: true })
  const path = frame.getByLabel('Pasta do projeto', { exact: true })
  await frame.getByRole('button', { name: 'Recarregar', exact: true }).waitFor()
  assert.equal(await name.inputValue(), projectDetail.name)
  assert.equal(await path.inputValue(), projectDetail.path)
  assert.doesNotMatch(await frame.innerText(), /prévia|mh-docs|manter a pasta atual/i)
  return { frame, name, path, pending: page.locator('#task-projects .changed') }
}

test('criar, editar e remover atualiza o catálogo e o seletor de projetos sem recarregar a página', async t => {
  const page = await workspace(t, 1440, 900)
  const { records, writes } = await projectCatalog(page)
  const { frame, name, path, pending } = await openProjects(page)
  const selector = page.locator('#project-selector')
  const trigger = page.locator('.project-trigger')
  let navigations = 0
  page.on('request', request => { if (request.isNavigationRequest()) navigations++ })
  await click(frame, 'Novo projeto')
  assert.equal(await frame.getByRole('button', { name: /^(Cancelar|Recarregar|Remover projeto)$/ }).count(), 0)
  assert.equal(await path.inputValue(), '')
  await name.fill('Teste')
  await path.fill('C:/x/Teste')
  await pending.waitFor()
  await click(frame, 'Salvar')
  await pending.waitFor({ state: 'detached' })
  assert.deepEqual(records.get('novo'), { id: 'novo', name: 'Teste', path: 'C:/x/Teste', logo: null })
  await frame.locator('.project-list').getByText('Teste', { exact: true }).waitFor()
  await trigger.click()
  await selector.getByText('Teste', { exact: true }).click()
  await page.waitForURL('https://madhive.test/?project=novo')
  await name.fill('Teste atualizado')
  await pending.waitFor()
  await click(frame, 'Salvar')
  await pending.waitFor({ state: 'detached' })
  assert.equal(records.get('novo').name, 'Teste atualizado')
  await page.getByRole('button', { name: 'Selecionar projeto · Teste atualizado' }).waitFor()
  await click(page, 'Fechar Projetos')
  await openWindow(page, 'Projetos')
  await frame.locator('.project-list').getByText('Teste atualizado', { exact: true }).click()
  await frame.getByRole('button', { name: 'Remover projeto', exact: true }).click()
  const confirmation = page.getByRole('dialog', { name: 'Remover projeto?' })
  await confirmation.getByText('Teste atualizado', { exact: true }).waitFor()
  await click(confirmation, 'Cancelar')
  assert.deepEqual(writes, [['POST', undefined], ['PUT', 'novo']])
  await click(frame, 'Remover projeto')
  await click(confirmation, 'Remover projeto')
  await frame.locator('.project-list').getByText('Teste atualizado', { exact: true }).waitFor({ state: 'detached' })
  await page.waitForURL('https://madhive.test/')
  await trigger.click()
  await selector.getByText('MadHive', { exact: true }).waitFor()
  assert.equal(await selector.getByText('Teste atualizado').count(), 0)
  assert.deepEqual(writes, [['POST', undefined], ['PUT', 'novo'], ['DELETE', 'novo']])
  assert.equal(navigations, 0)
})

test('recarregar pede confirmação, preserva o rascunho ao cancelar e limpa o indicador ao reler o servidor', async t => {
  const page = await workspace(t, 768, 1024, true)
  const { records, writes } = await projectCatalog(page)
  const { frame, name, path, pending } = await openProjects(page)
  assert.equal(await pending.count(), 0)
  await name.fill('Em edição')
  await pending.waitFor()
  assert.match(await page.locator('#task-projects').getAttribute('title'), /alterações não salvas/i)
  await click(frame, 'Recarregar')
  const confirm = page.getByRole('dialog', { name: 'Recarregar projeto?' })
  await click(confirm, 'Cancelar')
  assert.equal(await name.inputValue(), 'Em edição')
  assert.equal(await pending.isVisible(), true)
  records.set('mh', { ...projectDetail, name: 'Outro nome', path: 'D:/MadHive' })
  await click(frame, 'Recarregar')
  await click(confirm, 'Recarregar')
  await pending.waitFor({ state: 'detached' })
  assert.equal(await page.locator('#task-projects').getAttribute('title'), 'Projetos')
  assert.equal(await name.inputValue(), 'Outro nome')
  assert.equal(await path.inputValue(), 'D:/MadHive')
  assert.deepEqual(writes, [])
})

test('o logo escolhido pode ser salvo e removido pela ação identificada com uma lixeira', async t => {
  const page = await workspace(t, 390, 844, true)
  const { records } = await projectCatalog(page)
  const { frame } = await openProjects(page)
  const image = frame.getByRole('button', { name: 'Escolher imagem', exact: true })
  const removal = frame.getByRole('button', { name: 'Remover imagem', exact: true })
  const file = page.waitForEvent('filechooser')
  await image.tap()
  await (await file).setFiles('public/pwa/icon-192.png')
  await removal.waitFor()
  assert.equal((await removal.innerText()).trim(), 'Remover imagem')
  assert.equal(await removal.locator('svg').isVisible(), true)
  const danger = frame.getByRole('button', { name: 'Remover projeto', exact: true })
  const color = el => getComputedStyle(el).color
  for (const theme of ['light', 'dark']) {
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
    assert.equal(await removal.evaluate(color), await danger.evaluate(color))
    assert.equal(await removal.locator('svg').evaluate(color), await danger.evaluate(color))
  }
  const saved = page.waitForResponse('**/api/projects/mh')
  await click(frame, 'Salvar')
  await saved
  await frame.locator('.floating-notice:not(.failure)').waitFor()
  assert.match(records.get('mh').logo, /^data:image\/png;base64,/)
  await click(page, 'Fechar Projetos')
  // O formulário envia os dados na gravação e recebe uma URL autenticada ao consultar o projeto.
  records.get('mh').logo = '/api/projects/mh/logo?v=versao'
  await page.route('**/api/projects/mh/logo?*', route => route.fulfill({ path: 'public/pwa/icon-192.png' }))
  await openWindow(page, 'Projetos')
  const logo = frame.locator('.editor .project-avatar img')
  await logo.waitFor()
  await logo.evaluate(image => image.decode())
  assert.equal(await logo.getAttribute('src'), records.get('mh').logo)
  await removal.tap()
  await image.waitFor()
  assert.equal(await logo.count(), 0)
  const removed = page.waitForResponse('**/api/projects/mh')
  await click(frame, 'Salvar')
  await removed
  assert.equal(records.get('mh').logo, null)
})

test('sem projetos o formulário começa em branco e explica os dados necessários para salvar', async t => {
  const page = await workspace(t, 390, 844, true)
  const { records, writes } = await projectCatalog(page)
  records.clear()
  await page.reload()
  await openWindow(page, 'Projetos')
  const frame = page.locator('#window-projects')
  await frame.getByRole('heading', { name: 'Novo projeto' }).waitFor()
  const name = frame.getByLabel('Nome do projeto', { exact: true })
  assert.equal(await name.inputValue(), '')
  assert.equal(await frame.getByLabel('Pasta do projeto', { exact: true }).inputValue(), '')
  await click(frame, 'Salvar')
  await frame.getByText('Informe o nome do projeto.').waitFor()
  await name.fill('Primeiro projeto')
  await click(frame, 'Salvar')
  await frame.getByText('Informe ou escolha a pasta do projeto no servidor.').waitFor()
  assert.deepEqual(writes, [])
})

test('a seleção de pasta navega pelo servidor, pagina, permite cancelar e só altera o rascunho ao confirmar', async t => {
  const page = await workspace(t, 390, 844, true)
  const { writes } = await projectCatalog(page)
  const directories = [
    { path: null, name: 'Raízes do servidor', parent: null, entries: [{ name: 'D:', path: 'D:/' }] },
    { path: 'C:/x/MadHive', name: 'MadHive', parent: 'C:/x', entries: [{ name: 'docs', path: 'C:/x/MadHive/docs' }] },
    { path: 'C:/x', name: 'x', parent: 'C:/', entries: [{ name: 'MadHive', path: 'C:/x/MadHive' }] },
    { path: 'D:/', name: 'D:', parent: null, entries: [{ name: 'Arquivo', path: 'D:/Arquivo' }, { name: 'Produtos', path: 'D:/Produtos' }] },
    { path: 'D:/Produtos', name: 'Produtos', parent: 'D:/', entries: [] },
  ]
  const requests = []
  await page.route('**/api/project-folders/browse', route => {
    const request = route.request()
    assert.equal(request.method(), 'POST')
    assert.equal(request.headers()['x-csrf-token'], 'test-token')
    const { path, offset = 0 } = request.postDataJSON()
    requests.push([path, offset])
    const directory = directories.find(dir => dir.path === path)
    const entries = directory.entries.slice(offset, offset + 1)
    const nextOffset = directory.entries.length > offset + 1 ? offset + 1 : null
    return route.fulfill({ json: { ...directory, entries, nextOffset } })
  })
  const { frame, path } = await openProjects(page)
  const dialog = page.getByRole('dialog', { name: 'Escolher pasta do servidor' })
  await click(frame, 'Procurar pasta')
  await dialog.getByText('docs', { exact: true }).waitFor()
  await click(dialog, 'Subir um nível')
  await dialog.getByRole('button', { name: 'MadHive' }).waitFor()
  await click(dialog, 'Cancelar')
  assert.equal(await path.inputValue(), projectDetail.path)
  await click(frame, 'Procurar pasta')
  await dialog.getByText('docs', { exact: true }).waitFor()
  await click(dialog, 'Raízes')
  await dialog.getByRole('button', { name: 'D:' }).tap()
  await click(dialog, 'Mais pastas')
  await dialog.getByText('Produtos', { exact: true }).waitFor()
  assert.ok(await dialog.getByText('Arquivo', { exact: true }).isVisible())
  assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth))
  await dialog.getByText('Produtos', { exact: true }).tap()
  await dialog.getByText('D:/Produtos', { exact: true }).waitFor()
  await click(dialog, 'Escolher esta pasta')
  await dialog.waitFor({ state: 'hidden' })
  assert.equal(await path.inputValue(), 'D:/Produtos')
  assert.deepEqual(requests, [
    [projectDetail.path, 0], ['C:/x', 0], [projectDetail.path, 0], [null, 0],
    ['D:/', 0], ['D:/', 1], ['D:/Produtos', 0],
  ])
  assert.deepEqual(writes, [])
})

test('verificar a pasta não salva o cadastro e um erro ao salvar preserva as alterações', async t => {
  const page = await workspace(t, 1440, 900)
  const checks = []
  const failure = text => ({ status: 422, json: { message: text, errors: { path: [text] } } })
  await page.route('**/api/project-folders/check', route => {
    assert.equal(route.request().method(), 'POST')
    assert.equal(route.request().headers()['x-csrf-token'], 'test-token')
    const { path } = route.request().postDataJSON()
    checks.push(path)
    return route.fulfill(path === 'D:/Novo' ? { json: { path } } : failure('Pasta inexistente no servidor.'))
  })
  const attempts = []
  await page.route('**/api/projects/mh', route => {
    if (route.request().method() === 'GET') return route.fulfill({ json: projectDetail })
    attempts.push(route.request().postDataJSON().path)
    return route.fulfill(failure('A pasta deixou de estar disponível.'))
  })
  const { frame, name, path, pending } = await openProjects(page)
  await path.fill('D:/Inválida')
  await click(frame, 'Verificar pasta')
  await page.getByText('Pasta inexistente no servidor.').waitFor()
  await name.fill('Projeto em edição')
  await path.fill('D:/Novo')
  await click(frame, 'Verificar pasta')
  await frame.locator('.floating-notice:not(.failure)').waitFor()
  assert.deepEqual(checks, ['D:/Inválida', 'D:/Novo'])
  assert.deepEqual(attempts, [])
  await click(frame, 'Salvar')
  await page.getByText('A pasta deixou de estar disponível.').waitFor()
  assert.deepEqual(attempts, ['D:/Novo'])
  assert.equal(await path.inputValue(), 'D:/Novo')
  assert.equal(await name.inputValue(), 'Projeto em edição')
  assert.ok(await pending.isVisible())
})

test('as janelas usam toda a largura no monitor 4K e os controles de Projetos cabem nas telas menores', async t => {
  const page = await workspace(t, 3840, 2160)
  const { frame, path } = await openProjects(page)
  const fullWidth = async container => {
    const page = container.locator('.settings-page')
    await page.waitFor()
    const viewport = await container.locator('.settings-scroll').evaluate(el => el.clientWidth)
    assert.ok(viewport > 3500)
    assert.ok(Math.abs((await page.boundingBox()).width - viewport) < 1)
  }
  await fullWidth(frame)
  await openUsage(page)
  await fullWidth(page.locator('#window-executor'))
  await click(page, 'Fechar Executor')
  for (const [width, height] of [[1440, 900], [768, 1024], [390, 844], [320, 680]]) {
    await page.setViewportSize({ width, height })
    for (const selector of ['.settings-scroll', '.settings-page', '.editor']) {
      assert.ok(await frame.locator(selector).evaluate(el => el.scrollWidth <= el.clientWidth), selector + ' em ' + width)
    }
    for (const name of ['Escolher imagem', 'Procurar pasta', 'Verificar pasta', 'Recarregar', 'Salvar']) {
      const button = frame.getByRole('button', { name, exact: true })
      const box = await button.boundingBox()
      assert.ok(box && box.x >= 0 && box.x + box.width <= width, name + ' em ' + width)
    }
    const input = await path.boundingBox()
    const browse = await frame.getByRole('button', { name: 'Procurar pasta' }).boundingBox()
    assert.ok(Math.abs(input.x + input.width - browse.x) <= 1, 'Procurar pasta junto ao caminho em ' + width)
    assert.deepEqual([browse.y, browse.height], [input.y, input.height])
  }
})

test('desktop mantém o mega menu até a borda direita com a barra expandida e recolhida', async t => {
  const page = await workspace(t, 1440, 900)
  for (const toggle of ['Recolher menu', 'Expandir menu']) {
    await click(page, 'Configurações')
    const rail = await page.locator('aside#navigation').boundingBox()
    const menu = await page.locator('#category-settings').boundingBox()
    assert.equal(menu.x, rail.x + rail.width)
    assert.equal(menu.x + menu.width, 1440)
    const items = page.locator('#category-settings .destinations button')
    assert.deepEqual((await items.allInnerTexts()).map(text => text.trim()), ['Executor', 'Projetos'])
    const category = await page.getByRole('button', { name: 'Configurações' }).boundingBox()
    const first = await items.first().boundingBox()
    const second = await items.last().boundingBox()
    assert.ok(second.y - first.y < category.height)
    await click(page, toggle)
  }
  await openWindow(page, 'Projetos')
  await openWindow(page, 'Executor')
  await assertTaskbar(page)
})

test('só o espaço livre da barra alterna sua largura e as setas das seções continuam verticais', async t => {
  const page = await workspace(t, 1440, 900)
  const rail = page.locator('aside#navigation')
  const toggle = rail.locator('.rail-toggle')
  const nav = rail.locator('nav')
  for (const expanded of ['true', 'false']) {
    for (const group of ['Sistema', 'Projeto']) {
      const close = rail.getByRole('button', { name: 'Recolher ' + group, exact: true })
      assert.ok(await close.locator('svg.lucide-chevron-up').isVisible())
      await close.locator('svg').click()
      const open = rail.getByRole('button', { name: 'Expandir ' + group, exact: true })
      assert.ok(await open.locator('svg.lucide-chevron-down').isVisible())
      await open.click()
      assert.equal(await toggle.getAttribute('aria-expanded'), expanded)
    }
    await click(rail, 'Configurações')
    await rail.getByRole('heading', { name: 'Geral' }).click()
    assert.equal(await toggle.getAttribute('aria-expanded'), expanded)
    const { width, height } = await nav.boundingBox()
    await nav.click({ position: { x: width / 2, y: height - 10 } })
    assert.equal(await toggle.getAttribute('aria-expanded'), expanded === 'true' ? 'false' : 'true')
    assert.equal(await rail.locator('#category-settings').isVisible(), false)
  }
})

test('tocar no espaço livre da gaveta preserva o menu e a preferência do desktop', async t => {
  const page = await workspace(t, 390, 844, true)
  await click(page, 'Abrir menu')
  const drawer = page.locator('dialog#navigation[open]')
  const nav = drawer.locator('nav')
  const { width, height } = await nav.boundingBox()
  await nav.tap({ position: { x: width / 2, y: height - 10 } })
  assert.ok(await drawer.isVisible())
  await click(drawer, 'Configurações')
  await click(drawer, 'Fechar menu')
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.locator('aside#navigation').waitFor()
  assert.equal(await page.locator('.rail-toggle').getAttribute('aria-expanded'), 'true')
})

for (const width of [390, 768, 1023]) {
  test(`janela sem moldura e menu pelo logo em ${width} px`, async t => {
    const page = await workspace(t, width, width === 390 ? 844 : 1024)
    await openWindow(page, 'Projetos')
    const frame = page.locator('#window-projects')
    assert.equal((await frame.boundingBox()).width, width)
    assert.equal(await frame.evaluate(el => getComputedStyle(el).borderWidth), '0px')
    assert.equal(await frame.evaluate(el => getComputedStyle(el).margin), '0px')
    await openWindow(page, 'Executor')
    if (width >= 640) return assertTaskbar(page)

    assert.equal(await page.locator('.window-tasks').isVisible(), false)
    const trigger = page.locator('.bottom-bar #show-windows')
    assert.equal((await trigger.innerText()).trim(), '')
    const icon = trigger.locator('svg')
    await icon.waitFor()
    assert.equal((await icon.boundingBox()).width, 22)
    await trigger.click()
    const sheet = page.locator('dialog#window-sheet[open]')
    await sheet.waitFor()
    const box = await sheet.boundingBox()
    assert.equal(box.width, width)
    assert.equal(box.y + box.height, 844)
    assert.equal(await sheet.locator('[aria-current="true"]').getByText('Executor').count(), 1)
    for (const [id, title] of [['projects', 'Projetos'], ['executor', 'Executor']]) {
      const choice = sheet.getByRole('button', { name: title, exact: true })
      const symbol = choice.locator('svg[aria-hidden="true"]:first-child')
      assert.equal(await symbol.innerHTML(), await page.locator(`#window-${id} .window-symbol svg`).innerHTML())
      const drawing = await symbol.boundingBox()
      const label = await choice.getByText(title, { exact: true }).boundingBox()
      assert.ok(drawing.x + drawing.width < label.x)
      assert.ok(drawing.height <= label.height)
    }
    await page.keyboard.press('Escape')
    await sheet.waitFor({ state: 'hidden' })
    await trigger.click()
    await sheet.getByText('Projetos', { exact: true }).click()
    assert.equal(await sheet.isVisible(), false)
    const name = page.getByLabel('Nome do projeto', { exact: true })
    await name.fill('Rascunho')
    await trigger.click()
    await sheet.getByText('Executor', { exact: true }).click()
    await page.setViewportSize({ width: 640, height: 960 })
    await assertTaskbar(page)
    assert.equal(await name.inputValue(), 'Rascunho')
    await page.setViewportSize({ width: 1024, height: 768 })
    await page.locator('aside#navigation').waitFor()
    assert.equal(await name.inputValue(), 'Rascunho')
  })
}

test('a barra inferior usa a paleta da área de trabalho em cada tema e a barra superior permanece escura', async t => {
  const page = await workspace(t, 1440, 900)
  await openWindow(page, 'Projetos')
  await openWindow(page, 'Executor')
  await page.mouse.move(1, 1)
  const background = el => getComputedStyle(el).backgroundColor
  const stroke = el => getComputedStyle(el).stroke
  const colors = new Set()
  for (const theme of ['light', 'dark']) {
    await page.setViewportSize({ width: 1440, height: 900 })
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
    const canvas = await page.locator('.stage').evaluate(background)
    const ink = await page.locator('#task-projects .task-icon').evaluate(stroke)
    colors.add(canvas)
    await page.setViewportSize({ width: 390, height: 844 })
    assert.equal(await page.locator('.bottom-bar').evaluate(background), canvas)
    assert.equal(await page.locator('#show-windows svg').evaluate(stroke), ink)
    assert.equal(await page.locator('.topbar').evaluate(background), 'rgb(17, 19, 23)')
  }
  assert.equal(colors.size, 2)
})

test('o seletor móvel recupera uma janela minimizada e libera a tela ao mudar de faixa', async t => {
  const page = await workspace(t, 639, 850)
  const trigger = page.locator('#show-windows')
  const sheet = page.locator('#window-sheet')
  await trigger.click()
  await sheet.getByText('Nenhuma janela aberta.').waitFor()
  await click(page, 'Fechar lista de janelas')
  await sheet.waitFor({ state: 'hidden' })
  assert.equal(await trigger.evaluate(button => button === document.activeElement), true)

  await openWindow(page, 'Projetos')
  await click(page, 'Minimizar Projetos')
  await trigger.click()
  assert.equal(await sheet.locator('[aria-current="true"]').count(), 0)
  await page.mouse.click(20, 150)
  await sheet.waitFor({ state: 'hidden' })
  await trigger.click()
  await sheet.getByText('Projetos', { exact: true }).click()
  await page.locator('#window-projects').waitFor()

  await trigger.click()
  await page.setViewportSize({ width: 768, height: 1024 })
  await page.locator('#task-projects .active-pill').waitFor()
  assert.equal(await page.locator('dialog:modal').count(), 0)
  await click(page, 'Abrir menu')
  await page.setViewportSize({ width: 1024, height: 768 })
  await page.locator('aside#navigation').waitFor()
  assert.equal(await page.locator('dialog:modal').count(), 0)
  await click(page, 'Fechar Projetos')
  assert.equal(await page.locator('.window-tasks').count(), 0)
})

test('o ícone levita sem deslocar a pílula e respeita movimento reduzido', async t => {
  const page = await workspace(t, 1440, 900)
  await openWindow(page, 'Projetos')
  const button = page.locator('#task-projects')
  const icon = button.locator('.task-icon')
  const pill = button.locator('.active-pill')
  const initial = await icon.boundingBox()
  const marker = await pill.boundingBox()
  await button.hover()
  assert.deepEqual(await icon.boundingBox(), initial)
  await page.mouse.move(1, 1)
  await page.emulateMedia({ reducedMotion: 'no-preference' })
  await button.hover()
  await button.evaluate(el => Promise.all(el.getAnimations({ subtree: true }).map(animation => animation.finished)))
  const raised = await icon.boundingBox()
  assert.ok(raised.width > initial.width && raised.y < initial.y)
  assert.deepEqual(await pill.boundingBox(), marker)
})

const disconnectedCodex = { ...systemCodex, ready: false, authenticated: false, email: null }
const deviceLogin = { id: 'teste', state: 'waiting', url: 'https://conta.test/device', code: 'TEST-1234' }

test('o login remoto exibe código e link, consulta a autorização e recarrega a conta do CLI', async t => {
  const page = await workspace(t, 390, 844, true)
  await page.clock.install()
  await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
    value: { writeText: async text => { window.copied = text } },
  }))
  const calls = []
  let status = disconnectedCodex
  const quotas = []
  await page.route('**/api/codex/usage', route => {
    quotas.push(route.request().headers()['x-codex-installation'])
    return route.fulfill({ json: usageCodex })
  })
  await page.route(codexManagement, route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path.endsWith('/release')) return route.fulfill({ json: { version: status.version } })
    calls.push([request.method(), path, request.postDataJSON()])
    if (path.endsWith('/login')) return route.fulfill({ json: deviceLogin })
    if (path.endsWith('/login/teste')) {
      status = systemCodex
      return route.fulfill({ json: { id: deviceLogin.id, state: 'success' } })
    }
    return route.fulfill({ json: status })
  })
  await openWindow(page, 'Executor')
  await page.getByText('Sem sessão', { exact: true }).waitFor()
  assert.equal(await page.locator('.usage meter').count(), 0)
  assert.deepEqual(quotas, [])
  await click(page, 'Entrar no Codex CLI')
  const dialog = page.getByRole('dialog', { name: 'Entrar no Codex CLI' })
  const code = dialog.getByLabel('Código de acesso')
  assert.equal(await code.inputValue(), deviceLogin.code)
  assert.equal(await code.isEditable(), false)
  await click(dialog, 'Copiar código')
  await dialog.getByText('Código copiado').waitFor()
  assert.equal(await page.evaluate(() => window.copied), deviceLogin.code)
  const link = dialog.getByRole('link', { name: 'Autorizar acesso' })
  assert.equal(await link.getAttribute('href'), deviceLogin.url)
  assert.equal(await link.getAttribute('target'), '_blank')
  await page.clock.fastForward(2100)
  await assertTopNotice(page, 'Conta do Codex conectada.')
  assert.equal(await dialog.isVisible(), false)
  await page.getByText(systemCodex.email, { exact: true }).waitFor()
  await page.getByRole('button', { name: 'Sair do Codex CLI' }).waitFor()
  await page.locator('.usage meter').first().waitFor()
  assert.deepEqual(quotas, [systemCodex.installationId])
  assert.deepEqual(calls, [
    ['GET', '/api/codex', null],
    ['POST', '/api/codex/login', { installationId: systemCodex.installationId }],
    ['GET', '/api/codex/login/teste', null],
    ['GET', '/api/codex', null],
  ])
})

test('cancelar o login interrompe as consultas e mantém o CLI sem sessão', async t => {
  const page = await workspace(t, 768, 1024)
  await page.clock.install()
  const calls = []
  await page.route(codexManagement, route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path.endsWith('/release')) return route.fulfill({ json: { version: systemCodex.version } })
    if (path === '/api/codex') return route.fulfill({ json: disconnectedCodex })
    calls.push([request.method(), path])
    return route.fulfill({ json: path.endsWith('/cancel') ? { id: deviceLogin.id, state: 'cancelled' } : deviceLogin })
  })
  await openWindow(page, 'Executor')
  await click(page, 'Entrar no Codex CLI')
  const dialog = page.getByRole('dialog', { name: 'Entrar no Codex CLI' })
  await dialog.getByLabel('Código de acesso').waitFor()
  await click(dialog, 'Cancelar')
  await dialog.waitFor({ state: 'hidden' })
  await page.clock.fastForward(6000)
  await page.getByText('Sem sessão', { exact: true }).waitFor()
  assert.deepEqual(calls, [['POST', '/api/codex/login'], ['POST', '/api/codex/login/teste/cancel']])
})

test('a saída do Codex exige confirmação e mantém a sessão do MadHive', async t => {
  const page = await workspace(t, 1440, 900)
  const writes = []
  await page.route(codexManagement, route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path.endsWith('/release')) return route.fulfill({ json: { version: systemCodex.version } })
    if (request.method() === 'POST') writes.push([path, request.postDataJSON()])
    return route.fulfill({ json: path.endsWith('/logout') ? disconnectedCodex : systemCodex })
  })
  await openWindow(page, 'Executor')
  await page.locator('.usage meter').first().waitFor()
  await click(page, 'Sair do Codex CLI')
  const dialog = page.getByRole('dialog', { name: 'Sair do Codex CLI?' })
  await dialog.getByText(systemCodex.email).waitFor()
  await click(dialog, 'Cancelar')
  await dialog.waitFor({ state: 'hidden' })
  assert.deepEqual(writes, [])
  await click(page, 'Sair do Codex CLI')
  await click(dialog, 'Sair do Codex CLI')
  await assertTopNotice(page, 'Sessão do Codex encerrada.')
  assert.deepEqual(writes, [['/api/codex/logout', { installationId: systemCodex.installationId }]])
  await page.getByRole('button', { name: 'Entrar no Codex CLI' }).waitFor()
  assert.equal(await page.locator('.usage meter').count(), 0)
  assert.equal(await page.getByText(systemCodex.email).count(), 0)
  assert.equal(page.url(), 'https://madhive.test/')
})

test('os seis padrões de conversa persistem e o modelo determina esforço e velocidade', async t => {
  const page = await workspace(t, 1440, 900)
  const models = [
    { id: 'a', label: 'Modelo A', efforts: ['low', 'high'], defaultEffort: 'high', serviceTiers: [{ id: 'priority', label: 'Fast' }] },
    { id: 'b', label: 'Modelo B', efforts: ['medium'], defaultEffort: 'medium', serviceTiers: [] },
  ]
  let settings = systemCodex.settings
  await page.route('**/api/codex', route => {
    const request = route.request()
    if (request.method() === 'POST') settings = request.postDataJSON()
    return route.fulfill({ json: { ...systemCodex, models, defaultModel: 'a', settings } })
  })
  await openWindow(page, 'Executor')
  const fields = page.locator('#codex-options')
  const model = fields.getByRole('combobox', { name: 'Modelo' })
  const effort = fields.getByRole('combobox', { name: 'Esforço de raciocínio' })
  const speed = fields.getByRole('combobox', { name: 'Velocidade' })
  const options = field => field.locator('option').allTextContents()
  await model.waitFor()
  assert.deepEqual(await options(effort), ['Padrão · Alto', 'Baixo', 'Alto'])
  assert.deepEqual(await options(speed), ['Padrão', 'Fast'])
  await effort.selectOption('low')
  await speed.selectOption('priority')
  await fields.getByRole('combobox', { name: 'Comentários' }).selectOption({ label: 'Ativados' })
  await fields.getByRole('combobox', { name: 'Resumo do raciocínio' }).selectOption('concise')
  await fields.getByRole('combobox', { name: 'Execução' }).selectOption({ label: 'Ativada' })
  await model.selectOption('b')
  assert.deepEqual(await options(effort), ['Padrão · Médio', 'Médio'])
  assert.deepEqual(await options(speed), ['Padrão'])
  await model.selectOption('a')
  assert.equal(await effort.evaluate(el => el.selectedIndex), 0)
  assert.equal(await speed.evaluate(el => el.selectedIndex), 0)
  await effort.selectOption('high')
  await speed.selectOption('priority')
  await click(page, 'Salvar alterações')
  await assertTopNotice(page, 'Configurações salvas.')
  assert.deepEqual(settings, {
    model: 'a', effort: 'high', serviceTier: 'priority', showComments: true,
    reasoningSummary: 'concise', showExecution: true, timeout: 120,
  })
  await click(page, 'Fechar Executor')
  await openWindow(page, 'Executor')
  await model.waitFor()
  assert.deepEqual(await fields.locator('option:checked').allTextContents(),
    ['Modelo A', 'Alto', 'Fast', 'Ativados', 'Conciso', 'Ativada'])
})

async function openUsage(page) {
  await page.route('**/api/codex', route => route.fulfill({ json: systemCodex }))
  await page.route('**/api/codex/release', route => route.fulfill({ json: { version: systemCodex.version } }))
  await openWindow(page, 'Executor')
  await page.locator('.available [aria-busy="false"]').waitFor()
  return page.locator('.settings-card.usage')
}

test('o Executor mantém os ícones na mesma cor e a franquia antes dos padrões, com o rodapé reservado às ações', async t => {
  const page = await workspace(t, 1440, 900)
  const usage = await openUsage(page)
  await usage.locator('meter').first().waitFor()
  const executor = page.locator('#window-executor')
  assert.deepEqual(await executor.locator('.panels .settings-card > h2, .panels .settings-card > header > h2').allInnerTexts(),
    ['Instalação', 'Consumo e franquia do Codex', 'Padrões de conversa com especialistas'])
  const footer = executor.locator('.settings-actions')
  assert.equal(await footer.locator('input, select, textarea, label').count(), 0)
  assert.equal(await footer.getByRole('button', { name: 'Salvar alterações' }).isVisible(), true)
  const stroke = name => executor.getByRole('button', { name }).locator('svg').evaluate(el => getComputedStyle(el).stroke)
  for (const [width, height] of [[1440, 900], [768, 1024], [390, 844], [320, 680]]) {
    await page.setViewportSize({ width, height })
    for (const theme of ['light', 'dark']) {
      await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
      assert.equal(await stroke('Atualizar versão'), await stroke('Verificar atualização'))
      const panels = executor.locator('.panels .settings-card')
      for (const panel of await panels.all()) assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth))
      const [installation, quota, defaults] = await Promise.all((await panels.all()).map(panel => panel.boundingBox()))
      const follows = (a, b) => b.y >= a.y + a.height - 1 || b.x >= a.x + a.width - 1
      assert.ok(follows(installation, quota) && follows(quota, defaults))
      if (width < 768) assert.ok(installation.y < quota.y && quota.y < defaults.y)
    }
  }
})

test('a consulta de franquia é independente, permite nova tentativa e exibe uso, créditos e renovação', async t => {
  const page = await workspace(t, 768, 1024, true)
  let calls = 0
  const pending = Promise.withResolvers()
  await page.route('**/api/codex/usage', async route => {
    assert.equal(route.request().method(), 'GET')
    assert.equal(route.request().headers()['x-codex-installation'], systemCodex.installationId)
    return route.fulfill({ json: ++calls === 1 ? await pending.promise : usageCodex })
  })
  const usage = await openUsage(page)
  await usage.locator('.content-loading').waitFor()
  assert.equal(await page.locator('.installation .content-loading, #codex-options .content-loading').count(), 0)
  assert.equal(await page.getByRole('spinbutton').isEnabled(), true)
  pending.resolve({ status: 'unavailable' })
  await click(usage, 'Tentar novamente')
  const first = usage.getByRole('meter', { name: 'Janela de 5 h' })
  await first.waitFor()
  assert.equal(await first.evaluate(el => el.value), 12.5)
  assert.equal(await usage.getByRole('meter', { name: 'Janela de 7 dias' }).evaluate(el => el.value), 0)
  const content = await usage.innerText()
  assert.match(content, /Codex.*Pro/)
  assert.match(content, /12,5%\s+usado/)
  assert.match(content, /123,5/)
  assert.deepEqual(await usage.locator('time').evaluateAll(times => times.map(time => time.dateTime)),
    usageCodex.buckets[0].windows.map(window => new Date(window.resets_at * 1000).toISOString()))
  assert.equal(calls, 2)
  await click(page, 'Recarregar')
  await assertTopNotice(page, 'Painel recarregado.')
  await first.waitFor()
  assert.equal(calls, 3)
})

test('um cupom só é resgatado na confirmação e atualiza a franquia sem perder as preferências em edição', async t => {
  const page = await workspace(t, 390, 844, true)
  const exhausted = {
    ...usageCodex,
    buckets: [{ ...usageCodex.buckets[0], block_reason: 'window_limit',
      windows: [{ kind: 'primary', used_percent: 100, duration_minutes: 300, resets_at: 2010000000 }] }],
    ordinary_usage_allowed: false, ordinary_usage_block_reason: 'window_limit', available_reset_credits: 1,
    reset_window_exhausted: true,
    reset_credits: [{ title: 'Cupom 1', status: 'available', expires_at: null, expiry_known: true, selection: 'token-opaco' }],
  }
  const writes = []
  let reads = 0
  await page.route('**/api/codex/usage', route => route.fulfill({ json: ++reads === 1 ? exhausted : usageCodex }))
  await page.route('**/api/codex/usage/redeem', route => {
    assert.equal(route.request().method(), 'POST')
    assert.equal(route.request().headers()['x-csrf-token'], 'test-token')
    writes.push(route.request().postDataJSON())
    return route.fulfill({ json: { message: 'Renovação extra da franquia aplicada.' } })
  })
  const usage = await openUsage(page)
  await usage.getByText('100% usado').waitFor()
  assert.match(await usage.innerText(), /Cupom 1/)
  assert.doesNotMatch(await usage.innerText(), /token-opaco/)
  const timeout = page.getByRole('spinbutton')
  await timeout.fill('61')
  const use = usage.getByRole('button', { name: /^Usar\b/ })
  const confirmation = page.getByRole('dialog', { name: 'Usar cupom de renovação?' })
  await use.tap()
  await confirmation.getByText('Cupom 1', { exact: true }).waitFor()
  await click(confirmation, 'Cancelar')
  await confirmation.waitFor({ state: 'hidden' })
  assert.deepEqual(writes, [])
  assert.equal(reads, 1)
  await use.tap()
  await click(confirmation, 'Confirmar resgate')
  await usage.getByText('12,5% usado').waitFor()
  assert.deepEqual(writes, [{ installationId: systemCodex.installationId, selection: 'token-opaco' }])
  assert.equal(reads, 2)
  assert.equal(await use.count(), 0)
  assert.equal(await timeout.inputValue(), '61')
})

test('o cupom fora da condição de uso explica o impedimento sem solicitar resgate', async t => {
  const page = await workspace(t, 1440, 900)
  const attempts = []
  const reason = 'Todas as janelas da franquia ainda têm saldo.'
  await page.route('**/api/codex/usage', route => route.fulfill({
    json: {
      ...usageCodex,
      available_reset_credits: 1, reset_block_reason: reason,
      reset_credits: [{ title: 'Cupom 1', expires_at: null, expiry_known: false, selection: null }],
    },
  }))
  await page.route('**/api/codex/usage/redeem', route => {
    attempts.push(route.request().postDataJSON())
    return route.abort()
  })
  const usage = await openUsage(page)
  await click(usage, 'Usar')
  const dialog = page.getByRole('dialog', { name: 'Cupom indisponível' })
  await dialog.getByText(reason).waitFor()
  assert.equal(await dialog.getByRole('button', { name: 'Confirmar resgate' }).count(), 0)
  await click(dialog, 'Fechar')
  assert.deepEqual(attempts, [])
})
