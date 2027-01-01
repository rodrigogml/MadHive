import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { after, before, test } from 'node:test'
import { chromium } from 'playwright'
import { mediaTests } from './media.mjs'
import { binaryTests } from './binary.mjs'
import { packageTests } from './packages.mjs'
import { documentTests } from './documents.mjs'
import { madEditorTests } from './madEditor.mjs'
import { editorChangesTests } from './editorChanges.mjs'
import { gitTests } from './git.mjs'
import { gitCommitTests } from './gitCommit.mjs'
import { gitRefsTests } from './gitRefs.mjs'
import { gitIndexTests } from './gitIndex.mjs'
import { gitConflictsTests } from './gitConflicts.mjs'
import { gitRemoteTests } from './gitRemote.mjs'
import { gitRecoveryTests } from './gitRecovery.mjs'
import { gitReviewTests } from './gitReview.mjs'
import { gitWorktreesTests } from './gitWorktrees.mjs'
import { gitLargeFilesTests } from './gitLargeFiles.mjs'
import { gitTasksTests } from './gitTasks.mjs'
import { gitPortfolioTests } from './gitPortfolio.mjs'
import { gitShelvesTests } from './gitShelves.mjs'
import { gitInvestigationTests } from './gitInvestigation.mjs'
import { editIndicatorTests } from './editIndicators.mjs'
import { editDocumentTests } from './editDocuments.mjs'
import { fileCreationTests } from './fileCreation.mjs'
import { documentSectionTests } from './documentSections.mjs'
import { markupTests } from './markup.mjs'
import { structureTests } from './structure.mjs'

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
    if (pathname === '/api/chat/conversations') return route.fulfill({ json: { conversations: [] } })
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
  const bar = await page.locator('#window-briefing .window-header').boundingBox()
  await assertCenteredLoading(page.locator('#window-briefing'), 'Abrindo o Briefing…', bar.y + bar.height)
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
  const send = page.getByRole('button', { name: 'Enviar mensagem' })
  assert.ok(await send.locator('svg.lucide-send').isVisible())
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
    await row.getByText('v1.10.0').waitFor()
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
        await row.getByText('v1.9.1').waitFor()
        await usage.locator('meter').first().waitFor()
        await assertTopNotice(page, 'Painel recarregado.')
        assert.equal(await download.isEnabled(), true)
      }
      assert.equal(await notice.getAttribute('role'), result.status ? 'alert' : 'status')
      assert.equal(await panel.locator('dl dd').first().innerText(), 'v1.9.1')
      assert.equal(await timeout.inputValue(), '61')
      assert.deepEqual(await geometry(), before)
    }
    for (const [version, message, warning] of [
      ['1.10.0', 'Atualização disponível · v1.10.0', true],
      ['1.9.1', 'A instalação está atualizada · v1.9.1', false],
    ]) {
      release = Promise.withResolvers()
      await check.click()
      await row.locator('[aria-busy="true"]').waitFor()
      assert.equal(await panel.locator('.content-loading').count(), 0)
      assert.equal(await download.isEnabled(), true)
      assert.deepEqual(await geometry(), before)
      release.resolve({ json: { version } })
      await assertTopNotice(page, message, warning)
      assert.equal(await row.locator('dd span').innerText(), 'v' + version)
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
  await available.getByText('v1.10.0').waitFor()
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
  await dialog.getByRole('status').filter({ hasText: /já está na versão mais recente.*v1\.9\.0/ }).waitFor()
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
  await page.locator('.available').getByText('v' + systemCodex.version).waitFor()
  await click(page, 'Atualizar versão')
  const dialog = page.getByRole('dialog', { name: 'Atualizar o Codex CLI?' })
  assert.match(await dialog.innerText(), /instalação do sistema.*v1\.9\.0.*v1\.10\.0/is)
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
  assert.equal(await page.locator('.installation dl dd').first().innerText(), 'v' + systemCodex.version)
  await send(JSON.stringify({ result: updated }) + '\n')
  await send(null)
  const finished = page.getByRole('dialog', { name: 'Atualização concluída' })
  await finished.getByRole('status').filter({ hasText: 'v' + updated.version }).waitFor()
  assert.deepEqual(writes, [['/api/codex/update', { version: updated.version, installationId: systemCodex.installationId }]])
  await click(finished, 'Fechar')
  await page.locator('.available [aria-busy="false"]').waitFor()
  assert.equal(await page.getByRole('spinbutton').inputValue(), '61')
  assert.equal(await page.locator('.installation dl dd').first().innerText(), 'v' + updated.version)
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
    assert.equal(await page.locator('.installation dl dd').first().innerText(), 'v' + active.version)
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
  await page.locator('.available').getByText('v' + copy.version).waitFor()
  await click(page, 'Gerenciar instalações')
  await click(manager, 'Instalar cópia do MadHive')
  await confirm.getByText('v' + copy.version, { exact: true }).waitFor()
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
  const row = manager.locator('.copy').filter({ hasText: 'v' + copy.version })
  await row.waitFor()
  assert.deepEqual(await row.getByRole('button').allInnerTexts(), ['Usar esta cópia', 'Excluir cópia'])
  assert.equal(await install.count(), 0)
  await click(row, 'Excluir cópia')
  assert.match(await confirmation.innerText(), /v1\.10\.0/)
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
  assert.equal(await page.locator('.installation dl dd').first().innerText(), 'v' + systemCodex.version)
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
    await panel.locator('.available').getByText('v' + selected.version).waitFor()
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
  await click(dialog, 'Carregar mais')
  await dialog.getByText('Produtos', { exact: true }).waitFor()
  assert.ok(await dialog.getByText('Arquivo', { exact: true }).isVisible())
  assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth))
  const folder = dialog.getByRole('button', { name: 'Produtos', exact: true })
  assert.ok(await folder.locator('svg.mh-folder-enter').isVisible())
  await folder.tap()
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
    const categories = await page.locator('#group-system > .category').evaluateAll(items =>
      items.map(item => item.getAttribute('aria-label')))
    assert.equal(categories.at(-1), 'Configurações')
    assert.equal(categories[0], 'Conhecimento')
    await click(page, 'Conhecimento')
    assert.equal(await page.locator('#category-knowledge h2').textContent(), 'Base de Conhecimento')
    const knowledge = await page.locator('#category-knowledge').boundingBox()
    assert.equal(knowledge.x, (await page.locator('aside#navigation').boundingBox()).width)
    assert.equal(knowledge.x + knowledge.width, 1440)
    assert.equal(await page.locator('.settings-window').count(), 0)
    await page.keyboard.press('Escape')
    await page.locator('#category-knowledge').waitFor({ state: 'hidden' })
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

async function systemBack(page) {
  await page.goBack()
  await page.waitForFunction(() => history.state?.mhBack === 'workspace')
}

test('a borda esquerda revela a gaveta ao segurar e abre ao arrastar no celular', async t => {
  const page = await workspace(t, 390, 844, true)
  const client = await page.context().newCDPSession(page)
  const touch = (type, x, y = 320) => client.send('Input.dispatchTouchEvent', {
    type, touchPoints: x === undefined ? [] : [{ x, y }],
  })
  const drawer = page.locator('#navigation')
  await touch('touchStart', 32)
  await page.locator('#navigation[inert]:not([open])').waitFor()
  const preview = await drawer.boundingBox()
  assert.equal(Math.round(preview.x + preview.width), 28)
  await touch('touchMove', 145)
  await page.waitForFunction(() => document.querySelector('#navigation').getBoundingClientRect().right > 100)
  await touch('touchEnd')
  await page.locator('#navigation:modal').waitFor()
  await systemBack(page)
  await drawer.waitFor({ state: 'hidden' })
  await touch('touchStart', 24)
  await touch('touchMove', 25, 230)
  await touch('touchEnd')
  assert.equal(await drawer.isVisible(), false)
})

test('Voltar fecha só a camada atual, preserva a edição e fica na área de trabalho', async t => {
  const page = await workspace(t, 390, 844, true)
  const count = await page.evaluate(() => history.length)
  await openWindow(page, 'Projetos')
  const name = page.getByLabel('Nome do projeto', { exact: true })
  await page.locator('#window-projects .settings-scroll:not([inert])').waitFor()
  await name.fill('Projeto em edição')
  await openWindow(page, 'Executor')
  await click(page, 'Janelas abertas')
  await systemBack(page)
  assert.equal(await page.locator('#window-sheet').isVisible(), false)
  assert.ok(await page.locator('#window-executor').isVisible())
  await systemBack(page)
  assert.ok(await name.isVisible())
  assert.equal(await name.inputValue(), 'Projeto em edição')
  await click(page, 'Aparência')
  await systemBack(page)
  assert.equal(await page.locator('#appearance').isVisible(), false)
  assert.ok(await name.isVisible())
  await systemBack(page)
  await systemBack(page)
  assert.equal(await name.isVisible(), false)
  assert.equal(await page.evaluate(() => history.length), count)
  await click(page, 'Janelas abertas')
  await page.locator('#window-sheet').getByText('Projetos', { exact: true }).click()
  assert.equal(await name.inputValue(), 'Projeto em edição')
})

async function openBriefing(page) {
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  if (page.viewportSize().width < 1024) await click(page, 'Abrir menu')
  await click(page, 'Artefatos')
  await click(page, 'Discovery Briefing')
  return page.locator('#window-briefing')
}

function briefingCatalog() {
  return JSON.parse(execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    echo json_encode((new App\Knowledge\Service\KnowledgeCatalog())->read(withMadHiveExtension: true), JSON_THROW_ON_ERROR);
  `], { encoding: 'utf8' }))
}

test('o Briefing filtra por decisão e cada botão consulta o cartão exato sem sair da leitura', async t => {
  const page = await workspace(t, 1440, 900)
  const document = JSON.parse(await readFile('../mh-docs/discovery/madhive.json', 'utf8'))
  const reads = []
  const response = Promise.withResolvers()
  await page.route('**/api/projects/mh/briefing', route => route.fulfill({ json: document }))
  await page.route('**/api/projects/mh/briefing/knowledge', async route => {
    reads.push(route.request().method())
    return route.fulfill(await response.promise)
  })
  const frame = await openBriefing(page)
  const reader = frame.locator('.reader')
  const dialog = frame.getByRole('dialog')
  const fields = [...Object.values(document.topics), ...Object.values(document.contexts.web).flatMap(group => Object.values(group.decisions))]
  const pending = fields.filter(field => field.status === 'pending').length
  await reader.waitFor()
  assert.equal(await reader.locator('.definition-link').count(), fields.length)
  const filter = reader.locator('.filters button').filter({ hasText: 'Pendentes' })
  assert.equal(await filter.locator('span').innerText(), String(pending))
  assert.deepEqual(reads, [])
  await click(reader, 'Ver cartão de definição · Produto · Canais')
  await dialog.getByText('Consultando cartão de definição…').waitFor()
  response.resolve({ json: briefingCatalog() })
  await dialog.getByText('operation.channels', { exact: true }).waitFor()
  await dialog.getByText('Aprofundamento e suficiência').click()
  await dialog.getByText('Resposta suficiente', { exact: true }).waitFor()
  await page.keyboard.press('Escape')
  await dialog.waitFor({ state: 'hidden' })
  assert.ok(await reader.locator('button.definition-link:focus').count())
  await filter.click()
  assert.equal(await reader.locator('.definition-link').count(), pending)
  await click(reader, 'Ver cartão de definição · Produto · Autonomia do Favo')
  await dialog.getByText('operation.authority', { exact: true }).waitFor()
  await dialog.locator('#linked-definition-source summary').click()
  await dialog.getByText('definitions/extensions/madhive/discovery-briefing.json', { exact: true }).waitFor()
  await click(dialog, 'Fechar cartão de definição')
  const search = reader.getByRole('searchbox')
  await search.fill('idiomas e escrita')
  assert.equal(await reader.locator('article').count(), 1)
  for (const [label, id] of [['Idiomas da entrega', 'language.locales'], ['Suporte a traduções', 'language.multilingual'], ['Escrita da direita para a esquerda (RTL)', 'language.rtl']]) {
    await click(reader, 'Ver cartão de definição · Web · Idiomas e escrita · ' + label)
    await dialog.getByText(id, { exact: true }).waitFor()
    await click(dialog, 'Fechar cartão de definição')
    assert.equal(await search.inputValue(), 'idiomas e escrita')
    assert.equal(await filter.getAttribute('aria-pressed'), 'true')
  }
  assert.deepEqual(reads, ['GET'])
  await reader.locator('.filters button').filter({ hasText: 'Definidas' }).click()
  await search.clear()
  assert.equal(await reader.locator('.definition-link').count(), fields.filter(field => field.status === 'confirmed').length)
})

test('uma falha no catálogo permite nova consulta e o Voltar fecha o diálogo mantendo a decisão e a busca', async t => {
  const page = await workspace(t, 390, 844, true)
  const document = {
    project: 'Teste', scope: 'Escopo', schemaVersion: '0.1', coverage: 'partial', contexts: {},
    topics: { custom: { status: 'pending', question: 'Qual é o limite?' } },
  }
  let requests = 0
  await page.route('**/api/projects/mh/briefing', route => route.fulfill({ json: document }))
  await page.route('**/api/projects/mh/briefing/knowledge', route => route.fulfill(++requests === 1
    ? { status: 503, json: {} } : { json: briefingCatalog() }))
  const frame = await openBriefing(page)
  const reader = frame.locator('.reader')
  const dialog = frame.getByRole('dialog')
  await reader.getByRole('combobox').selectOption('pending')
  await reader.getByRole('searchbox').fill('limite')
  await reader.locator('.definition-link').click()
  await dialog.getByRole('alert').waitFor()
  await click(dialog, 'Tentar novamente')
  await dialog.getByText('Sem cartão vinculado').waitFor()
  await systemBack(page)
  await dialog.waitFor({ state: 'hidden' })
  assert.equal(await reader.getByRole('searchbox').inputValue(), 'limite')
  assert.equal(await reader.getByRole('combobox').inputValue(), 'pending')
  assert.ok(await reader.getByText('Qual é o limite?').isVisible())
  assert.equal(requests, 2)
})

test('o Briefing distingue ausência, falta de acesso e documento inválido e permite reler', async t => {
  const page = await workspace(t, 768, 1024, true)
  const statuses = [404, 403, 422]
  await page.route('**/api/projects/mh/briefing', route => route.fulfill({ status: statuses.shift(), json: {} }))
  const frame = await openBriefing(page)
  const alert = frame.getByRole('alert')
  await alert.getByText(/ainda não tem/).waitFor()
  await click(alert, 'Tentar novamente')
  await alert.getByText(/acessar a pasta/).waitFor()
  await click(alert, 'Tentar novamente')
  await alert.getByText(/formato esperado/).waitFor()
})

test('a janela do Briefing conserva a busca ao minimizar e é encerrada ao trocar ou remover o projeto', async t => {
  const page = await workspace(t, 1440, 900)
  const { records } = await projectCatalog(page)
  records.set('outro', { id: 'outro', name: 'Outro', path: 'C:/x/Outro', logo: null })
  const reads = []
  await page.route('**/api/projects/*/briefing', route => {
    const id = new URL(route.request().url()).pathname.split('/')[3]
    reads.push(id)
    return route.fulfill({ json: {
      project: records.get(id).name, scope: 'Escopo', schemaVersion: '0.1', coverage: 'complete', contexts: {},
      topics: { purpose: { status: 'confirmed', value: 'Objetivo de ' + id, source: 'Entrevista' } },
    } })
  })
  await page.goto('https://madhive.test/?project=outro')
  const frame = page.locator('#window-briefing')
  const task = page.locator('#task-briefing')
  await click(page, 'Artefatos')
  await click(page, 'Discovery Briefing')
  await frame.getByText('Objetivo de outro', { exact: true }).waitFor()
  assert.equal(await frame.locator('.title-block span').textContent(), 'Artefatos · Especificações')
  assert.equal(await task.getAttribute('aria-pressed'), 'true')
  const field = frame.getByRole('searchbox')
  await field.fill('objetivo')
  await click(frame, 'Minimizar Discovery Briefing')
  assert.equal(await frame.isVisible(), false)
  await task.click()
  assert.equal(await field.inputValue(), 'objetivo')
  assert.deepEqual(reads, ['outro'])
  await click(page, 'Selecionar projeto · Outro')
  await page.locator('#project-selector .projects').getByText('MadHive', { exact: true }).click()
  await frame.waitFor({ state: 'detached' })
  assert.equal(await task.count(), 0)
  await click(page, 'Artefatos')
  await click(page, 'Discovery Briefing')
  await frame.getByText('Objetivo de mh', { exact: true }).waitFor()
  assert.equal(await field.inputValue(), '')
  assert.deepEqual(reads, ['outro', 'mh'])
  const { frame: projects } = await openProjects(page)
  await click(projects, 'Remover projeto')
  await click(page.getByRole('dialog', { name: 'Remover projeto?' }), 'Remover projeto')
  await frame.waitFor({ state: 'detached' })
  assert.equal(await task.count(), 0)
  assert.ok(await projects.isVisible())
  assert.equal(page.url(), 'https://madhive.test/')
})

test('o Voltar no Briefing recupera cartões e pesquisa e mantém o projeto escolhido', async t => {
  const page = await workspace(t, 390, 844, true)
  await page.route('**/api/projects/mh/briefing', route => route.fulfill({ json: {
    project: 'Teste', scope: 'Escopo', schemaVersion: '0.1', coverage: 'complete', contexts: {},
    topics: { purpose: { status: 'confirmed', value: 'Um exemplo' }, channels: { status: 'confirmed', value: 'Terminal' } },
  } }))
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await click(page, 'Abrir menu')
  await click(page, 'Artefatos')
  await click(page, 'Discovery Briefing')
  const outline = page.locator('.reader.compact > .outline')
  await outline.locator('> summary').click()
  await systemBack(page)
  assert.equal(await outline.evaluate(el => el.open), false)
  await outline.locator('> summary').click()
  await click(page, 'Produto · Canais')
  const active = page.locator('article.current h3')
  assert.equal(await active.innerText(), 'Canais')
  await click(page, 'Minimizar Discovery Briefing')
  await click(page, 'Janelas abertas')
  await click(page.locator('#window-sheet'), 'Discovery Briefing')
  assert.equal(await active.innerText(), 'Canais')
  await page.getByRole('searchbox').fill('exemplo')
  await systemBack(page)
  assert.equal(await active.innerText(), 'Canais')
  await systemBack(page)
  assert.equal(await active.innerText(), 'Objetivo')
  await systemBack(page)
  await page.locator('.document').waitFor({ state: 'detached' })
  assert.equal(page.url(), 'https://madhive.test/?project=mh')
  assert.ok(await page.getByLabel('Selecionar projeto · MadHive').isVisible())
})

test('retomar uma página revalida a sessão sem apagar alterações, e recarrega após logout', async t => {
  const page = await workspace(t, 390, 844, true)
  await openWindow(page, 'Projetos')
  const name = page.getByLabel('Nome do projeto', { exact: true })
  await page.locator('#window-projects .settings-scroll:not([inert])').waitFor()
  await name.fill('Preservar')
  const restore = () => page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })))
  for (const status of [204, 503, 401]) {
    await page.route('**/api/session', route => route.fulfill({ status }), { times: 1 })
    const check = page.waitForResponse('**/api/session')
    const navigation = status === 401 ? page.waitForEvent('load') : undefined
    await restore()
    const response = await check
    assert.equal(response.request().headers()['x-csrf-token'], 'test-token')
    if (navigation) await navigation
    else assert.equal(await name.inputValue(), 'Preservar')
  }
  assert.equal(await name.count(), 0)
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
    const rail = page.locator('.workspace-tools')
    const railWidth = width >= 640 ? (await rail.boundingBox()).width : 0
    assert.equal((await frame.boundingBox()).width, width - railWidth)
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

test('o painel de ferramentas acompanha 30% da tela até o primeiro ajuste manual', async t => {
  const page = await workspace(t, 1440, 900)
  const tools = page.getByRole('complementary', { name: 'Painel de ferramentas' })
  const handle = tools.getByRole('separator', { name: 'Largura do painel de ferramentas' })
  await click(tools, 'Fixar painel de ferramentas')
  assert.equal((await tools.boundingBox()).width, 432)

  await page.setViewportSize({ width: 1366, height: 900 })
  await tools.locator('[role="separator"][aria-valuenow="410"]').waitFor()
  assert.equal((await tools.boundingBox()).width, 410)
  await handle.press('ArrowLeft')
  await page.setViewportSize({ width: 1920, height: 900 })
  await tools.locator('[role="separator"][aria-valuemax="960"]').waitFor()
  assert.equal((await tools.boundingBox()).width, 430)
})

for (const viewport of [768, 1440]) {
  test(`o painel de ferramentas sobrepõe e redimensiona as janelas em ${viewport} px`, async t => {
    const page = await workspace(t, viewport, 900, viewport < 1024)
    await openWindow(page, 'Projetos')
    const stage = page.locator('.stage')
    const tools = page.getByRole('complementary', { name: 'Painel de ferramentas' })
    const chat = tools.getByRole('tab', { name: 'Chat', exact: true })
    const files = tools.getByRole('tab', { name: 'Arquivos do projeto' })
    const pin = tools.getByRole('button', { name: 'Fixar painel de ferramentas' })
    const handle = tools.getByRole('separator', { name: 'Largura do painel de ferramentas' })
    if (viewport === 1440) {
      const menuIcon = page.locator('#navigation .category svg').first()
      assert.equal((await menuIcon.boundingBox()).width, 20)
      assert.equal((await files.locator('svg').boundingBox()).width, 18)
      assert.ok((await files.boundingBox()).height < (await menuIcon.locator('..').boundingBox()).height)
    }
    const heading = page.locator('#title-projects')
    const stageWidth = async () => (await stage.boundingBox()).width
    const initialWidth = await stageWidth()
    const railWidth = (await tools.boundingBox()).width

    assert.deepEqual(await tools.getByRole('tab').evaluateAll(tabs => tabs.map(tab => tab.ariaLabel)),
      ['Chat', 'Arquivos do projeto', 'Git'])
    const divider = tools.locator('.tool-divider')
    const line = await divider.boundingBox()
    const first = await chat.boundingBox()
    assert.ok(first.y + first.height < line.y && line.y + line.height < (await files.boundingBox()).y)
    const gradient = await divider.evaluate(el => getComputedStyle(el).backgroundImage)
    assert.notEqual(gradient, 'none')
    assert.equal(gradient, await page.locator('#navigation nav section + section')
      .evaluate(el => getComputedStyle(el, '::before').backgroundImage))
    await chat.click()
    await tools.getByRole('tabpanel', { name: 'Chat' }).waitFor()
    assert.equal(Number(await handle.getAttribute('aria-valuenow')), viewport === 768 ? 240 : 432)
    await chat.press('ArrowDown')
    await tools.getByRole('tabpanel', { name: 'Arquivos do projeto' }).getByText('Selecione um projeto para navegar pelos arquivos.').waitFor()
    assert.equal(await stageWidth(), initialWidth)
    assert.equal(await files.getAttribute('aria-selected'), 'true')
    await heading.focus()
    await handle.waitFor({ state: 'hidden' })

    await files.click()
    const { x, y, width, height } = await handle.boundingBox()
    await page.mouse.move(x + width / 2, y + height / 2)
    await page.mouse.down()
    await page.mouse.move(1, y + height / 2, { steps: 6 })
    await page.mouse.up()
    assert.equal(Number(await handle.getAttribute('aria-valuenow')), Math.floor(viewport * 0.8))
    assert.equal(await stageWidth(), initialWidth)

    await pin.click()
    await heading.focus()
    await handle.waitFor()
    assert.equal(await pin.getAttribute('aria-pressed'), 'true')
    assert.equal((await tools.boundingBox()).width, viewport * 0.5)
    assert.equal(await stageWidth(), initialWidth - viewport * 0.5 + railWidth)
    await handle.press('ArrowRight')
    assert.equal((await tools.boundingBox()).width, viewport * 0.5 - 20)
    await pin.click()
    assert.equal(await stageWidth(), initialWidth)
    await handle.waitFor()
    await page.keyboard.press('Escape')
    await handle.waitFor({ state: 'hidden' })
    assert.equal(await files.evaluate(button => button === document.activeElement), true)

    await files.click()
    await page.mouse.click(2, 2)
    await handle.waitFor({ state: 'hidden' })
  })
}

async function mockProjectFiles(page, { nested = false, destination = false, firstFile = 'README.md' } = {}) {
  const calls = []
  let failNotes = !nested
  await page.route('**/api/projects/mh/files?**', route => {
    const query = new URL(route.request().url()).searchParams
    const path = query.get('path')
    const offset = Number(query.get('offset'))
    calls.push({ path, offset })
    if (path === 'docs' && failNotes) {
      failNotes = false
      return route.fulfill({ status: 403, json: { message: 'Pasta indisponível.' } })
    }
    if (path === 'docs') {
      const entries = nested ? [{ name: 'guias', type: 'directory' }] : []
      return route.fulfill({ json: { entries, nextOffset: null, totals: { directories: entries.length, files: 0 } } })
    }
    if (path === 'docs/guias' || path === 'destino') {
      return route.fulfill({ json: { entries: [], nextOffset: null, totals: { directories: 0, files: 0 } } })
    }
    const entries = offset === 0
      ? [{ name: 'docs', type: 'directory' }, { name: firstFile, type: 'file' }]
      : [{ name: 'último.txt', type: 'file' }]
    if (destination && offset === 0) entries.unshift({ name: 'destino', type: 'directory' })
    if (query.get('all') === '1') entries.push({ name: 'último.txt', type: 'file' })
    return route.fulfill({ json: {
      entries, nextOffset: offset === 0 && !query.has('all') ? entries.length : null, totals: { directories: destination ? 2 : 1, files: 2 },
    } })
  })
  return calls
}

test('Arquivos do projeto pagina e navega pelas pastas sem abrir formatos sem suporte', async t => {
  const page = await workspace(t, 1440, 900)
  const calls = await mockProjectFiles(page, { firstFile: 'dados.xyz' })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  assert.deepEqual(calls, [])
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  const panel = page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
  const document = panel.getByRole('button', { name: 'dados.xyz', exact: true })
  const folder = panel.getByRole('button', { name: 'docs', exact: true })
  await document.click()
  assert.ok(await document.locator('svg[data-icon="unknown-file"]').isVisible())
  assert.equal(await document.getAttribute('aria-pressed'), 'true')
  await document.dblclick()
  assert.equal(await panel.getByRole('button', { name: 'Abrir arquivo dados.xyz' }).count(), 0)
  assert.equal(await page.locator('#window-mad-editor').count(), 0)
  assert.deepEqual(calls, [{ path: '', offset: 0 }])
  await panel.getByRole('button', { name: 'Carregar mais' }).click()
  await panel.getByText('último.txt').waitFor()
  await folder.click()
  assert.equal(await folder.getAttribute('aria-pressed'), 'true')
  assert.equal(await document.getAttribute('aria-pressed'), 'false')
  assert.equal(await panel.locator('[aria-current="location"]').innerText(), 'MadHive')
  const arrow = panel.getByRole('button', { name: 'Abrir pasta docs' })
  assert.ok((await arrow.boundingBox()).x > (await folder.boundingBox()).x)
  await arrow.click()
  await panel.getByRole('alert').getByText('Não foi possível listar esta pasta.').waitFor()
  await panel.getByRole('button', { name: 'Tentar novamente' }).click()
  await panel.getByText('Esta pasta está vazia.').waitFor()
  assert.equal(await panel.locator('[aria-current="location"]').innerText(), 'docs')
  await systemBack(page)
  await document.waitFor()
  await folder.dblclick()
  await panel.getByText('Esta pasta está vazia.').waitFor()
  await panel.getByRole('button', { name: 'Subir um nível' }).click()
  await document.waitFor()
  assert.deepEqual(calls, [
    { path: '', offset: 0 }, { path: '', offset: 2 }, { path: 'docs', offset: 0 },
    { path: 'docs', offset: 0 }, { path: '', offset: 0 }, { path: 'docs', offset: 0 }, { path: '', offset: 0 },
  ])
  await click(page, 'Fechar projeto')
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  await panel.getByText('Selecione um projeto para navegar pelos arquivos.').waitFor()
})

test('Arquivos do projeto mostra apenas o carregamento ao entrar por duplo clique e subir um nível', async t => {
  const page = await workspace(t, 1440, 900)
  await mockProjectFiles(page, { nested: true })
  const panel = await openFileTool(page)
  const list = panel.locator('.file-list')
  const more = list.getByRole('button', { name: 'Carregar mais' })

  async function navigate(action) {
    const release = Promise.withResolvers()
    await page.route('**/api/projects/mh/files?**', async route => {
      await release.promise
      await route.fallback()
    }, { times: 1 })
    try {
      await action()
      await list.getByText('Carregando arquivos…', { exact: true }).waitFor()
      assert.equal((await list.innerText()).trim(), 'Carregando arquivos…')
      assert.equal(await list.locator('.entries, .more').count(), 0)
    } finally {
      release.resolve()
    }
  }

  await more.waitFor()
  await navigate(() => list.getByRole('button', { name: 'docs', exact: true }).dblclick())
  await list.getByRole('button', { name: 'guias', exact: true }).waitFor()
  await navigate(() => click(panel, 'Subir um nível'))
  await more.waitFor()
  await list.getByText('README.md', { exact: true }).waitFor()
})

test('Arquivos do projeto mantém o caminho em uma linha e abre a hierarquia pelo texto ou pelas reticências', async t => {
  const page = await workspace(t, 320, 844, true)
  const folder = 'Especificações e requisitos de software'
  await page.route('**/api/projects/mh/files?**', route => {
    const path = new URL(route.request().url()).searchParams.get('path')
    const name = path === '' ? 'docs' : path === 'docs' ? folder : null
    const entries = name ? [{ path, name, type: 'directory' }] : []
    return route.fulfill({ json: { entries, nextOffset: null, totals: { directories: entries.length, files: 0 } } })
  })
  const panel = await openFileTool(page)
  const nav = panel.getByRole('navigation', { name: 'Localização na estrutura do projeto' })
  const trigger = nav.getByRole('button', { name: /^Mostrar hierarquia de pastas/ })
  const hierarchy = page.getByRole('group', { name: 'Hierarquia de pastas', exact: true })
  await click(panel, 'Abrir pasta docs')
  await click(panel, 'Abrir pasta ' + folder)
  await trigger.waitFor()
  assert.ok(await trigger.evaluate(button => [button, ...button.querySelectorAll('*')].some(el => {
    const css = getComputedStyle(el)
    return css.textOverflow === 'ellipsis' && css.whiteSpace === 'nowrap' && el.scrollWidth > el.clientWidth
  })))
  const { width, height, y } = await trigger.boundingBox()
  await trigger.tap({ position: { x: 14, y: height / 2 } })
  await hierarchy.waitFor()
  assert.equal(await hierarchy.locator('[aria-current="location"]').innerText(), folder)
  await hierarchy.getByRole('button', { name: 'MadHive', exact: true }).waitFor()
  const layout = await hierarchy.evaluate(async popover => {
    await new Promise(resolve => requestAnimationFrame(resolve))
    const { left, top, right } = popover.getBoundingClientRect()
    const levels = Array.from(popover.querySelectorAll('li svg'), icon => icon.getBoundingClientRect().x)
    return { left, top, right, levels }
  })
  assert.ok(layout.top >= y + height && layout.left >= 0 && layout.right <= page.viewportSize().width)
  const [root, docs, current] = layout.levels
  assert.ok(root < docs && docs < current)
  await systemBack(page)
  await hierarchy.waitFor({ state: 'hidden' })

  await page.setViewportSize({ width: 639, height: 844 })
  await nav.getByRole('button', { name: 'docs', exact: true }).waitFor()
  assert.equal(await trigger.count(), 0)
  await page.setViewportSize({ width: 320, height: 844 })
  await trigger.tap({ position: { x: width - 10, y: height / 2 } })
  await click(hierarchy, 'docs')
  await hierarchy.waitFor({ state: 'hidden' })
  await panel.getByRole('button', { name: 'Abrir pasta ' + folder }).waitFor()
  await click(nav, 'MadHive')
  await panel.getByRole('button', { name: 'Abrir pasta docs' }).waitFor()
})

documentTests({ workspace, openFileTool, systemBack, assertFileIcon })
madEditorTests({ workspace, openFileTool, systemBack, openWindow, click })
editorChangesTests({ workspace, openFileTool, click })
gitTests({ workspace, openFileTool, click })
gitCommitTests({ workspace, click })
gitRefsTests({ workspace, click })
gitIndexTests({ workspace, click })
gitConflictsTests({ workspace, click })
gitRemoteTests({ workspace, click })
gitRecoveryTests({ workspace, click })
gitReviewTests({ workspace, openFileTool, click })
gitWorktreesTests({ workspace, click })
gitLargeFilesTests({ workspace, click })
gitTasksTests({ workspace, click })
gitPortfolioTests({ workspace, click })
gitShelvesTests({ workspace, click })
gitInvestigationTests({ workspace, click })
editIndicatorTests({ workspace, openFileTool, click })
editDocumentTests({ workspace, openFileTool, click })
fileCreationTests({ workspace, openFileTool, click, systemBack })
mediaTests({ workspace, openFileTool })
binaryTests({ workspace, openFileTool })
packageTests({ workspace, openFileTool })
documentSectionTests({ workspace, openFileTool })
markupTests({ workspace, openFileTool })
structureTests({ workspace, openFileTool })

async function openFileTool(page) {
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  if (page.viewportSize().width < 640) {
    await click(page, 'Ferramentas')
    await click(page, 'Arquivos do projeto')
    return page.getByRole('region', { name: 'Arquivos do projeto' })
  }
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  return page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
}

async function assertFileIcon(root, id) {
  const icon = root.locator('svg[data-icon="' + id + '"]')
  await icon.waitFor()
  assert.equal(await icon.getAttribute('stroke'), 'currentColor')
  const [stroke, inherited] = await icon.evaluate(svg => [getComputedStyle(svg).stroke, getComputedStyle(svg.parentElement).color])
  assert.equal(stroke, inherited, id)
}

test('Arquivos do projeto preserva o ícone nos dois temas e abre código como texto', async t => {
  const page = await workspace(t, 1440, 900)
  const files = [
    ['Workspace.vue', 'vue-component'],
    ['login.blade.php', 'blade-template'],
    ['routes.ts', 'typescript-source'],
    ['amostra.xyz', 'unknown-file'],
  ]
  const entries = files.map(([name]) => ({ name, type: 'file' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
    entries, nextOffset: null, totals: { directories: 0, files: entries.length },
  } }))
  const reads = []
  const source = '<template><strong>Somente fonte</strong></template>'
  await page.route('**/api/projects/mh/files/preview', route => {
    reads.push(route.request().postDataJSON())
    return route.fulfill({ json: { kind: 'text', text: source } })
  })
  const panel = await openFileTool(page)
  const file = panel.getByRole('button', { name: 'Workspace.vue', exact: true })
  await file.click()
  for (const name of ['Workspace.vue', 'login.blade.php', 'routes.ts']) {
    await panel.getByRole('button', { name: 'Abrir arquivo ' + name, exact: true }).waitFor()
  }
  assert.equal(await panel.getByRole('button', { name: 'Abrir arquivo amostra.xyz' }).count(), 0)
  for (const theme of ['light', 'dark']) {
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
    for (const [name, id] of files) {
      await assertFileIcon(panel.getByRole('button', { name, exact: true }), id)
    }
  }
  assert.deepEqual(reads, [])
  await file.press('Enter')
  await page.getByRole('tabpanel', { name: 'Workspace.vue', exact: true }).getByText(source, { exact: true }).waitFor()
  await assertFileIcon(page.getByRole('tab', { name: 'Workspace.vue', exact: true }), 'vue-component')
  await page.locator('#window-mad-editor .window-header .mh-mad-editor').waitFor()
  assert.equal(reads.length, 1)
  assert.equal(reads[0].name, 'Workspace.vue')
  assert.equal(reads[0].paged, true)
  assert.equal('asText' in reads[0], false)
})

test('Arquivos do projeto abre textos do inventário por duplo clique e preserva o bloqueio de nomes sensíveis', async t => {
  const page = await workspace(t, 1440, 900)
  const names = ['modelo.COMPONENT', 'arquivo.1']
  const blocked = 'privada.pem.component'
  const entries = [...names, blocked].map(name => ({ name, type: 'file' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
    entries, nextOffset: null, totals: { directories: 0, files: entries.length },
  } }))
  const reads = []
  await page.route('**/api/projects/mh/files/preview', route => {
    const request = route.request().postDataJSON()
    reads.push(request)
    return route.fulfill({ json: { kind: 'text', text: 'Conteúdo de ' + request.name } })
  })
  const panel = await openFileTool(page)
  await click(page, 'Fixar painel de ferramentas')
  const row = name => panel.getByRole('button', { name, exact: true })
  const editor = page.locator('#window-mad-editor')
  await row(blocked).dblclick()
  assert.equal(await editor.count(), 0)
  for (const name of names) {
    await row(name).dblclick()
    await editor.getByRole('tabpanel', { name, exact: true }).getByText('Conteúdo de ' + name, { exact: true }).waitFor()
  }
  assert.deepEqual(reads, names.map(name => ({ path: '', name, paged: true })))
})

test('Abrir como texto exige o menu do desconhecido e não aparece em arquivos sensíveis ou binários', async t => {
  const page = await workspace(t, 1440, 900)
  const blocked = ['.env.local.json', 'id_rsa', 'privada.pem.txt', 'privada.pem.cache']
  const entries = [...blocked, 'amostra.xyz', 'dados.zip', 'foto.png'].map(name => ({ name, type: 'file' }))
  await page.route('**/api/projects/mh/files?**', route => route.fulfill({ json: {
    entries, nextOffset: null, totals: { directories: 0, files: entries.length },
  } }))
  const reads = []
  await page.route('**/api/projects/mh/files/preview', route => {
    reads.push(route.request().postDataJSON())
    return route.fulfill({ json: { kind: 'text', text: 'Conteúdo da amostra' } })
  })
  const panel = await openFileTool(page)
  const row = name => panel.getByRole('button', { name, exact: true })
  const menu = name => panel.getByRole('group', { name: 'Ações de ' + name, exact: true })
  await row('amostra.xyz').dblclick()
  await row('amostra.xyz').press('Enter')
  assert.equal(await panel.getByRole('button', { name: /^Abrir arquivo / }).count(), 2)
  for (const name of ['dados.zip', 'foto.png']) {
    await row(name).press('Shift+F10')
    await menu(name).waitFor()
    assert.equal(await menu(name).getByText('Abrir como texto').count(), 0)
    await page.keyboard.press('Escape')
  }
  for (const name of blocked) {
    await row(name).press('Shift+F10')
    await menu(name).waitFor()
    assert.equal(await menu(name).getByRole('button', { name: /^Abrir/ }).count(), 0)
    await page.keyboard.press('Escape')
    await menu(name).waitFor({ state: 'hidden' })
  }
  assert.deepEqual(reads, [])
  await row('amostra.xyz').click({ button: 'right' })
  await click(menu('amostra.xyz'), 'Abrir como texto')
  await page.getByRole('tabpanel', { name: 'amostra.xyz', exact: true }).getByText('Conteúdo da amostra', { exact: true }).waitFor()
  assert.equal(reads.length, 1)
  assert.equal(reads[0].name, 'amostra.xyz')
  assert.equal(reads[0].path, '')
  assert.equal(reads[0].paged, true)
  assert.equal(reads[0].asText, true)
})

test('a ferramenta cria pastas e renomeia arquivos na pasta corrente sem fechar o painel solto', async t => {
  const page = await workspace(t, 1440, 900)
  let file = 'leia.md'
  let folder
  await page.route('**/api/projects/mh/files?**', route => {
    const path = new URL(route.request().url()).searchParams.get('path')
    const entries = path ? [{ name: file, type: 'file', path }] : [{ name: 'docs', type: 'directory', path }]
    if (path && folder) entries.unshift({ name: folder, type: 'directory', path })
    return route.fulfill({ json: { entries, nextOffset: null, totals: { directories: path ? Number(!!folder) : 1, files: path ? 1 : 0 } } })
  })
  await page.route('**/api/projects/mh/files/folder', route => {
    const { path, name } = route.request().postDataJSON()
    assert.equal(path, 'docs')
    if (name === file) return route.fulfill({ status: 409, json: { message: 'Este nome já existe.' } })
    folder = name
    return route.fulfill({ status: 201, json: { name } })
  })
  await page.route('**/api/projects/mh/files/rename', route => {
    assert.deepEqual(route.request().postDataJSON(), { path: 'docs', name: 'leia.md', newName: 'guia.md' })
    file = 'guia.md'
    return route.fulfill({ json: { name: file } })
  })
  const panel = await openFileTool(page)
  await click(panel, 'Abrir pasta docs')
  await panel.getByText(file, { exact: true }).waitFor()
  await click(panel, 'Criar pasta')
  const create = page.getByRole('dialog', { name: 'Criar pasta' })
  const name = create.getByRole('textbox', { name: 'Nome da pasta' })
  await name.fill(file)
  await name.press('Enter')
  await create.getByText('Este nome já existe.').waitFor()
  await name.fill('Rascunhos')
  await click(create, 'Criar pasta')
  await panel.getByRole('button', { name: 'Abrir pasta Rascunhos' }).waitFor()
  const entry = panel.getByRole('button', { name: file, exact: true })
  await entry.click()
  await entry.press('Shift+F10')
  await click(panel.getByRole('group', { name: 'Ações de leia.md' }), 'Renomear')
  const rename = page.getByRole('dialog', { name: 'Renomear' })
  const edit = rename.getByRole('textbox', { name: 'Novo nome' })
  assert.equal(await edit.evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), 'leia')
  await edit.fill('guia.md')
  await edit.press('Enter')
  const renamed = panel.getByRole('button', { name: 'guia.md', exact: true })
  await renamed.waitFor()
  assert.equal(await renamed.getAttribute('aria-pressed'), 'true')
  await click(panel, 'Renomear')
  await click(rename, 'Cancelar')
  assert.equal(await panel.isVisible(), true)
})

test('no celular o envio de arquivos mostra progresso e identifica uma colisão sem repetir o lote', async t => {
  const page = await workspace(t, 390, 844, true)
  await mockProjectFiles(page, { nested: true })
  const requests = []
  let finish
  const waiting = new Promise(resolve => { finish = resolve })
  await page.route('**/api/projects/mh/files/upload', async route => {
    const request = route.request()
    assert.match(request.headers()['content-type'], /^multipart\/form-data; boundary=/)
    assert.equal(request.headers()['x-csrf-token'], 'test-token')
    requests.push(request.postDataBuffer().toString('utf8'))
    if (requests.length === 1) return route.fulfill({ status: 201, json: { name: 'novo.txt' } })
    await waiting
    return route.fulfill({ status: 409, json: { message: 'Já existe um item com esse nome na pasta.' } })
  })
  const panel = await openFileTool(page)
  await click(panel, 'Abrir pasta docs')
  await panel.getByText('guias', { exact: true }).waitFor()
  await click(panel, 'Enviar arquivos')
  const dialog = page.getByRole('dialog', { name: 'Enviar arquivos' })
  await dialog.getByLabel('Arquivos do dispositivo').setInputFiles(['novo.txt', 'anterior.txt'].map(name =>
    ({ name, mimeType: 'text/plain', buffer: Buffer.from('conteúdo de ' + name) })))
  await click(dialog, 'Enviar arquivos')
  try {
    await dialog.getByRole('progressbar', { name: /1 de 2/ }).waitFor()
    assert.equal(await dialog.getByRole('button', { name: 'Cancelar' }).isDisabled(), true)
  } finally {
    finish()
  }
  await panel.getByText('1 de 2 itens concluídos.').waitFor()
  await panel.getByText(/docs\/anterior.txt · Já existe um item/).waitFor()
  assert.equal(requests.length, 2)
  assert.match(requests[0], /name="path"\r\n\r\ndocs/)
  assert.match(requests[0], /filename="novo.txt"/)
  assert.match(requests[1], /conteúdo de anterior.txt/)
})

test('a busca distingue homônimos, ordena, mostra detalhes e baixa arquivos individuais e ZIP', async t => {
  const page = await workspace(t, 1440, 900)
  const calls = []
  const downloads = []
  await page.route('**/api/projects/mh/files?**', route => {
    const query = new URL(route.request().url()).searchParams
    calls.push(Object.fromEntries(query))
    const entries = [{ name: 'guia.md', path: '', type: 'file', size: 0, modifiedAt: 1700000000 }]
    if (query.get('scope') === 'project') entries.push({ ...entries[0], path: 'docs', size: 1536 })
    if (query.get('sort') === 'size') entries.reverse()
    return route.fulfill({ json: { entries, nextOffset: null, totals: { directories: 0, files: entries.length } } })
  })
  await page.route('**/api/projects/mh/files/download', route => {
    downloads.push(route.request().postDataJSON())
    return route.fulfill({ contentType: 'application/octet-stream', body: Buffer.from('conteúdo recebido') })
  })
  const panel = await openFileTool(page)
  await panel.getByText('guia.md', { exact: true }).waitFor()
  await click(panel, 'Exibir detalhes')
  await panel.getByText(/0 B · /).waitFor()
  await click(panel, 'Buscar arquivos')
  const search = panel.getByRole('searchbox')
  await search.fill('guia')
  await search.press('Enter')
  await panel.getByText('“guia” · Nesta pasta').waitFor()
  assert.equal(calls.at(-1).scope, 'folder')
  await panel.getByLabel('Local da busca').selectOption('project')
  const nested = panel.getByRole('button', { name: 'docs/guia.md', exact: true })
  await nested.click()
  assert.equal(calls.at(-1).q, 'guia')
  await panel.getByLabel('Ordenar por').selectOption({ label: 'Tamanho · Maiores primeiro' })
  await panel.locator('.entries li:first-child').getByText(/1,5 KiB/).waitFor()
  assert.equal(calls.at(-1).direction, 'desc')
  assert.equal(calls.at(-1).scope, 'project')
  assert.equal(await nested.getAttribute('aria-pressed'), 'true')
  const menu = panel.getByRole('group', { name: 'Ações de guia.md' })
  await nested.press('Shift+F10')
  await click(menu, 'Detalhes')
  const info = page.getByRole('dialog', { name: 'Detalhes' })
  await info.getByText('MadHive / docs').waitFor()
  await assertFileIcon(info, 'markdown-document')
  await info.getByText('1.536 bytes', { exact: false }).waitFor()
  await click(info, 'Fechar')
  await nested.press('Shift+F10')
  const [single] = await Promise.all([page.waitForEvent('download'), click(menu, 'Baixar')])
  assert.equal(single.suggestedFilename(), 'guia.md')
  assert.equal(await readFile(await single.path(), 'utf8'), 'conteúdo recebido')
  assert.deepEqual(downloads[0], { path: 'docs', items: ['guia.md'] })
  await click(panel, 'Selecionar itens')
  await click(panel, 'Selecionar todos')
  await panel.getByText('2 selecionados', { exact: true }).waitFor()
  assert.equal(await panel.getByRole('button', { name: 'Renomear', exact: true }).isDisabled(), true)
  const [zip] = await Promise.all([page.waitForEvent('download'), click(panel, 'Baixar')])
  assert.equal(zip.suggestedFilename(), 'arquivos.zip')
  assert.deepEqual(downloads[1], { entries: [{ path: 'docs', name: 'guia.md' }, { path: '', name: 'guia.md' }] })
  await click(panel, 'Limpar busca')
  await panel.getByText('0 pastas, 1 arquivo').waitFor()
  assert.equal(await panel.locator('.entries button[aria-pressed=true]').count(), 0)
  assert.equal(await panel.isVisible(), true)
})

test('selecionar todos inclui o restante da busca e mostra o progresso dos resultados confirmados', async t => {
  const page = await workspace(t, 1440, 900)
  const entries = ['a', 'b', 'c'].map(path => ({ name: 'nota.txt', path, type: 'file' }))
  const calls = []
  await page.route('**/api/projects/mh/files?**', route => {
    const query = new URL(route.request().url()).searchParams
    calls.push(Object.fromEntries(query))
    const results = query.get('scope') === 'project' ? entries : []
    const all = query.get('all') === '1'
    return route.fulfill({ json: {
      entries: all ? results : results.slice(0, 2), totals: { directories: 0, files: results.length },
      nextOffset: !all && results.length ? 2 : null,
    } })
  })
  let batch
  await page.route('**/api/projects/mh/files', route => {
    batch = route.request().postDataJSON()
    const body = batch.entries.map((item, index) => JSON.stringify({ ...item, status: ['done', 'skipped', 'failed'][index] })).join('\n')
    return route.fulfill({ contentType: 'application/x-ndjson', body })
  })
  const panel = await openFileTool(page)
  await panel.getByText('Esta pasta está vazia.').waitFor()
  await click(panel, 'Buscar arquivos')
  await panel.getByLabel('Local da busca').selectOption('project')
  const search = panel.getByRole('searchbox')
  await search.fill('nota')
  await search.press('Enter')
  await panel.getByText('Carregar mais').waitFor()
  await click(panel, 'Selecionar itens')
  await click(panel, 'Selecionar todos')
  await panel.getByText('3 selecionados').waitFor()
  assert.equal(calls.at(-1).all, '1')
  assert.equal(calls.at(-1).q, 'nota')
  assert.equal(await panel.locator('.entries li').count(), 2)
  await click(panel, 'Excluir')
  const dialog = page.getByRole('dialog', { name: 'Excluir · 3 itens' })
  await dialog.getByText('c/nota.txt').waitFor()
  await click(dialog, 'Excluir permanentemente')
  await panel.getByText('1 de 3 itens concluídos.').waitFor()
  await panel.getByText('b/nota.txt · Ignorado').waitFor()
  await panel.getByText('c/nota.txt · Falha na operação').waitFor()
  await panel.getByText('2 selecionados').waitFor()
  assert.deepEqual(batch.entries, entries.map(({ name, path }) => ({ name, path })))
  assert.equal(batch.progress, true)
})

async function mockFileShare(page, { onlyTxt = false, errors = [] } = {}) {
  const fetched = []
  await page.addInitScript(({ onlyTxt, errors }) => {
    const media = window.matchMedia.bind(window)
    window.matchMedia = query => {
      const result = media(query)
      if (query === '(display-mode: standalone), (display-mode: window-controls-overlay)') {
        Object.defineProperty(result, 'matches', { value: sessionStorage.getItem('test-pwa') !== null })
      }
      return result
    }
    Object.defineProperty(navigator, 'canShare', {
      value: ({ files }) => sessionStorage.getItem('test-pwa') !== 'unsupported'
        && files.every(file => file instanceof File && file.type === 'text/plain' && (!onlyTxt || file.name.endsWith('.txt'))),
    })
    window.testShares = []
    Object.defineProperty(navigator, 'share', {
      value: async data => {
        window.testShares.push({
          keys: Object.keys(data), activated: navigator.userActivation.isActive,
          files: await Promise.all(data.files.map(async file => ({ name: file.name, type: file.type, text: await file.text() }))),
        })
        if (errors.length) throw new DOMException('', errors.shift())
      },
    })
  }, { onlyTxt, errors })
  await page.route('**/api/projects/mh/files/share-content', route => {
    const input = route.request().postDataJSON()
    fetched.push(input)
    return route.fulfill({ contentType: 'text/plain; charset=utf-8', body: 'Conteúdo de ' + input.name })
  })
  return fetched
}

test('a PWA compartilha arquivos pelo seletor do sistema e a aba do navegador oculta o comando', async t => {
  const page = await workspace(t, 1440, 900)
  await mockProjectFiles(page)
  const fetched = await mockFileShare(page)
  async function explorer() {
    await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
    const panel = page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
    await panel.getByRole('button', { name: 'README.md', exact: true }).waitFor()
    return panel
  }
  await page.goto('https://madhive.test/?project=mh')
  let panel = await explorer()
  const file = panel.getByRole('button', { name: 'README.md', exact: true })
  await file.press('Shift+F10')
  assert.equal(await panel.getByRole('button', { name: 'Compartilhar', exact: true }).count(), 0)
  await page.evaluate(() => sessionStorage.setItem('test-pwa', 'unsupported'))
  await page.reload()
  panel = await explorer()
  assert.equal(await panel.getByRole('button', { name: 'Compartilhar', exact: true }).count(), 0)
  await page.evaluate(() => sessionStorage.setItem('test-pwa', '1'))
  await page.reload()
  panel = await explorer()
  await click(panel, 'Carregar mais')
  await file.click()
  await panel.getByRole('button', { name: 'último.txt', exact: true }).click({ modifiers: ['Control'] })
  await click(panel.getByRole('group', { name: 'Ações de arquivos' }), 'Compartilhar')
  const share = page.getByRole('dialog', { name: 'Compartilhar' })
  const send = share.getByRole('button', { name: 'Compartilhar arquivos', exact: true })
  await send.waitFor()
  assert.deepEqual(fetched, [{ path: '', name: 'README.md' }, { path: '', name: 'último.txt' }])
  assert.deepEqual(await page.evaluate(() => window.testShares), [])
  await send.click()
  await share.waitFor({ state: 'hidden' })
  assert.deepEqual(await page.evaluate(() => window.testShares), [{
    keys: ['files'], activated: true,
    files: [
      { name: 'README.md', type: 'text/plain', text: 'Conteúdo de README.md' },
      { name: 'último.txt', type: 'text/plain', text: 'Conteúdo de último.txt' },
    ],
  }])
  await file.press('Shift+F10')
  await click(panel.getByRole('group', { name: 'Ações de README.md' }), 'Compartilhar')
  await send.waitFor()
  assert.deepEqual(fetched.at(-1), { path: '', name: 'README.md' })
  assert.equal(await share.getByText('último.txt', { exact: true }).count(), 0)
})

async function mobileFileShare(t, options) {
  const page = await workspace(t, 390, 844, true)
  const fetched = await mockFileShare(page, options)
  await page.route('**/api/projects/mh/files?**', route => {
    const folder = new URL(route.request().url()).searchParams.get('path')
    const entries = folder === 'docs'
      ? [{ name: 'conversas.md', type: 'file' }, { name: 'notas.txt', type: 'file' }]
      : [{ name: 'docs', type: 'directory' }]
    return route.fulfill({ json: { entries, nextOffset: null, totals: { directories: folder ? 0 : 1, files: folder ? 2 : 0 } } })
  })
  await page.evaluate(() => sessionStorage.setItem('test-pwa', '1'))
  await page.reload()
  const panel = await openFileTool(page)
  await click(panel, 'Abrir pasta docs')
  const file = panel.getByRole('button', { name: 'conversas.md', exact: true })
  await file.waitFor()
  await click(panel, 'Selecionar itens')
  await file.tap()
  const dialog = page.getByRole('dialog', { name: 'Compartilhar' })
  return { page, fetched, panel, dialog }
}

test('na PWA móvel, o envio da cópia TXT após a recusa do Markdown exige novo toque', async t => {
  const { page, fetched, panel, dialog } = await mobileFileShare(t, { errors: ['NotAllowedError'] })
  await click(panel, 'Compartilhar')
  await dialog.getByRole('button', { name: 'Compartilhar arquivos' }).tap()
  const copy = dialog.getByRole('button', { name: 'Compartilhar como TXT' })
  await copy.waitFor()
  assert.match(await dialog.innerText(), /conversas\.md\.txt/)
  const original = { name: 'conversas.md', type: 'text/plain', text: 'Conteúdo de conversas.md' }
  assert.deepEqual(await page.evaluate(() => window.testShares), [{ keys: ['files'], activated: true, files: [original] }])
  await copy.tap()
  await dialog.waitFor({ state: 'hidden' })
  assert.deepEqual(await page.evaluate(() => window.testShares.slice(1)), [{
    keys: ['files'], activated: true, files: [{ ...original, name: 'conversas.md.txt' }],
  }])
  assert.deepEqual(fetched, [{ path: 'docs', name: 'conversas.md' }])
})

test('se canShare recusar o lote, a PWA oferece TXT só para o Markdown e preserva os outros arquivos', async t => {
  const { page, fetched, panel, dialog } = await mobileFileShare(t, { onlyTxt: true })
  await click(panel, 'notas.txt')
  await click(panel, 'Compartilhar')
  const copy = dialog.getByRole('button', { name: 'Compartilhar como TXT' })
  await copy.waitFor()
  assert.deepEqual(await page.evaluate(() => window.testShares), [])
  await copy.tap()
  await dialog.waitFor({ state: 'hidden' })
  assert.deepEqual(await page.evaluate(() => window.testShares), [{
    keys: ['files'], activated: true, files: [
      { name: 'conversas.md.txt', type: 'text/plain', text: 'Conteúdo de conversas.md' },
      { name: 'notas.txt', type: 'text/plain', text: 'Conteúdo de notas.txt' },
    ],
  }])
  assert.deepEqual(fetched, [{ path: 'docs', name: 'conversas.md' }, { path: 'docs', name: 'notas.txt' }])
})

test('a PWA respeita o cancelamento e permite baixar o original se o sistema também recusar o TXT', async t => {
  const { page, panel, dialog } = await mobileFileShare(t, { errors: ['AbortError', 'NotAllowedError', 'NotAllowedError'] })
  await click(panel, 'Compartilhar')
  const original = dialog.getByRole('button', { name: 'Compartilhar arquivos' })
  await original.tap()
  await page.waitForFunction(() => window.testShares.length === 1)
  assert.equal(await dialog.getByRole('alert').count(), 0)
  assert.equal(await dialog.getByRole('button', { name: 'Compartilhar como TXT' }).count(), 0)
  await original.tap()
  await dialog.getByRole('button', { name: 'Compartilhar como TXT' }).tap()
  assert.match(await dialog.getByRole('alert').innerText(), /Baixar/)
  const downloads = []
  await page.route('**/api/projects/mh/files/download', route => {
    downloads.push(route.request().postDataJSON())
    return route.fulfill({ contentType: 'application/octet-stream', body: 'Conteúdo de conversas.md' })
  })
  const [download] = await Promise.all([page.waitForEvent('download'), click(dialog, 'Baixar')])
  assert.equal(download.suggestedFilename(), 'conversas.md')
  assert.deepEqual(downloads, [{ path: 'docs', items: ['conversas.md'] }])
  assert.deepEqual(await page.evaluate(() => window.testShares.map(call => call.files[0].name)),
    ['conversas.md', 'conversas.md', 'conversas.md.txt'])
})

test('Arquivos do projeto prepara anexos no Chat pela barra e pelo menu de contexto', async t => {
  const page = await workspace(t, 1440, 900)
  await mockProjectFiles(page)
  const sent = []
  await page.route('**/api/chat/conversations/*/messages', route => {
    sent.push(route.request().postDataJSON())
    return route.fulfill({ status: 202, json: { receiptId: 'recibo' } })
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  const panel = page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
  const file = panel.getByRole('button', { name: 'README.md', exact: true })
  await click(panel, 'Carregar mais')
  await file.click()
  await assertFileIcon(file, 'markdown-document')
  await panel.getByRole('button', { name: 'último.txt', exact: true }).click({ modifiers: ['Control'] })
  const toolbar = panel.getByRole('group', { name: 'Ações de arquivos' })
  const picker = page.getByRole('dialog', { name: 'Enviar para o Chat' })
  await click(toolbar, 'Enviar para o Chat')
  await picker.getByText('último.txt', { exact: true }).waitFor()
  await assertFileIcon(picker, 'text-document')
  await assertFileIcon(picker, 'markdown-document')
  await click(picker, 'Cancelar')
  await file.press('Shift+F10')
  await click(panel.getByRole('group', { name: 'Ações de README.md' }), 'Enviar para o Chat')
  await picker.getByText('README.md', { exact: true }).waitFor()
  assert.equal(await picker.getByText('último.txt', { exact: true }).count(), 0)
  await click(picker, 'Nova conversa')
  const chat = page.getByRole('tabpanel', { name: 'Chat', exact: true })
  const attachments = chat.getByRole('list', { name: 'Arquivos anexados' })
  await attachments.getByText('README.md', { exact: true }).waitFor()
  await assertFileIcon(attachments, 'markdown-document')
  assert.deepEqual(sent, [])
  await chat.getByRole('textbox', { name: 'Mensagem para Hexa' }).fill('Leia este arquivo.')
  await Promise.all([
    page.waitForResponse(response => response.url().endsWith('/messages') && response.status() === 202),
    click(chat, 'Enviar mensagem'),
  ])
  assert.deepEqual(sent[0].attachments, [{ project: 'mh', path: '', name: 'README.md' }])
})

test('limpar a seleção conserva o foco dentro do painel de ferramentas desafixado', async t => {
  const page = await workspace(t, 1440, 900)
  await mockProjectFiles(page)
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  const panel = page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
  const selectAll = panel.getByRole('button', { name: 'Selecionar todos', exact: true })
  const clear = panel.getByRole('button', { name: 'Limpar seleção', exact: true })
  const status = panel.locator('.file-status')

  await click(panel, 'Selecionar itens')
  for (const method of ['click', 'keyboard']) {
    await selectAll.click()
    await status.getByText('3 selecionados', { exact: true }).waitFor()
    if (method === 'click') await clear.click()
    else await clear.press('Enter')
    assert.equal(await panel.isVisible(), true)
    assert.equal(await clear.isDisabled(), true)
    assert.equal((await status.innerText()).trim(), '1 pasta, 2 arquivos')
    assert.equal(await selectAll.evaluate(button => button === document.activeElement), true)
  }
  await page.mouse.click(2, 2)
  await panel.waitFor({ state: 'hidden' })
})

test('a seleção múltipla envia o lote de arquivos e pede confirmação antes de excluir', async t => {
  const page = await workspace(t, 1440, 900)
  await mockProjectFiles(page, { nested: true, destination: true })
  const operations = []
  await page.route('**/api/projects/mh/files', route => {
    const input = route.request().postDataJSON()
    operations.push(input)
    if (input.operation === 'copy' && !input.conflict) {
      return route.fulfill({ status: 409, json: { conflicts: ['README.md'], results: [] } })
    }
    return route.fulfill({ json: { conflicts: [], results: input.items.map(name => ({ name, status: 'done' })) } })
  })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  const panel = page.getByRole('tabpanel', { name: 'Arquivos do projeto' })
  const folder = panel.getByRole('button', { name: 'docs', exact: true })
  const file = panel.getByRole('button', { name: 'README.md', exact: true })
  await folder.click()
  await file.click({ modifiers: ['Control'] })
  await panel.getByText('2 selecionados', { exact: true }).waitFor()
  await folder.press('Shift+F10')
  const context = panel.getByRole('group', { name: 'Ações de docs', exact: true })
  await context.waitFor()
  await page.keyboard.press('Escape')
  await context.waitFor({ state: 'hidden' })
  assert.equal(await panel.isVisible(), true)

  await click(panel, 'Copiar')
  const dialog = page.getByRole('dialog', { name: 'Copiar · 2 itens' })
  await click(dialog, 'destino')
  await click(dialog, 'Copiar para esta pasta')
  await dialog.getByText('README.md', { exact: true }).waitFor()
  await assertFileIcon(dialog, 'markdown-document')
  await click(dialog, 'Usar nomes novos')
  await panel.getByText('2 de 2 itens concluídos.').waitFor()
  assert.deepEqual(operations[1], {
    operation: 'copy', path: '', destination: 'destino', items: ['docs', 'README.md'], conflict: 'rename', progress: true,
  })

  await click(panel, 'Carregar mais')
  const last = panel.getByRole('button', { name: 'último.txt', exact: true })
  await folder.click()
  await last.click({ modifiers: ['Shift'] })
  await panel.getByText('3 selecionados', { exact: true }).waitFor()
  await click(panel, 'Excluir')
  const deletion = page.getByRole('dialog', { name: 'Excluir · 3 itens' })
  await deletion.getByText('A exclusão inclui o conteúdo das pastas selecionadas.').waitFor()
  await assertFileIcon(deletion, 'markdown-document')
  await assertFileIcon(deletion, 'text-document')
  assert.ok(await deletion.locator('.names .lucide-folder').isVisible())
  await click(deletion, 'Cancelar')
  assert.equal(operations.length, 2)
  await click(panel, 'Excluir')
  await click(deletion, 'Excluir permanentemente')
  await panel.getByText('3 de 3 itens concluídos.').waitFor()
  assert.deepEqual(operations[2].items, ['docs', 'README.md', 'último.txt'])
})

test('no celular a barra de arquivos é contínua e o toque longo seleciona ou abre o menu do item', async t => {
  const page = await workspace(t, 390, 844, true)
  await mockProjectFiles(page, { nested: true, firstFile: 'anotações' })
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await click(page, 'Ferramentas')
  await click(page, 'Arquivos do projeto')
  const panel = page.getByRole('region', { name: 'Arquivos do projeto' })
  const folder = panel.getByRole('button', { name: 'docs', exact: true })
  const file = panel.getByRole('button', { name: 'anotações', exact: true })
  const controls = panel.getByRole('group', { name: 'Controles de seleção múltipla' })
  const status = panel.locator('.file-status')
  await folder.waitFor()
  const toolbar = await panel.getByRole('group', { name: 'Ações de arquivos' }).getByRole('button').evaluateAll(buttons =>
    buttons.map(button => {
      const { x, y, width, height } = button.getBoundingClientRect()
      return { x, y, width, height, radius: getComputedStyle(button).borderRadius }
    }))
  assert.equal(toolbar.length, 5)
  for (const [index, button] of toolbar.entries()) {
    assert.equal(button.radius, '0px')
    assert.equal(button.y, toolbar[0].y)
    assert.equal(button.height, toolbar[0].height)
    if (index) assert.equal(button.x, toolbar[index - 1].x + toolbar[index - 1].width)
  }
  assert.ok((await status.boundingBox()).y >= (await file.boundingBox()).y + (await file.boundingBox()).height)
  const windowBounds = await panel.boundingBox()
  const header = await panel.locator('.window-header').boundingBox()
  const tools = panel.getByRole('group', { name: 'Ações de arquivos' })
  const toolsBounds = await tools.boundingBox()
  const statusBounds = await status.boundingBox()
  assert.equal(toolsBounds.x, windowBounds.x)
  assert.equal(toolsBounds.y, header.y + header.height)
  assert.equal(toolsBounds.width, windowBounds.width)
  assert.equal(statusBounds.x, windowBounds.x)
  assert.equal(statusBounds.width, windowBounds.width)
  assert.equal(statusBounds.y + statusBounds.height, windowBounds.y + windowBounds.height)
  assert.equal(await status.evaluate(element => getComputedStyle(element).borderTopWidth), '0px')
  await page.setViewportSize({ width: 320, height: 844 })
  assert.equal(await tools.getByText('Selecionar', { exact: true }).isVisible(), false)
  assert.equal(await tools.getByRole('button', { name: 'Selecionar itens' }).isVisible(), true)
  await page.setViewportSize({ width: 390, height: 844 })
  assert.equal(await controls.isVisible(), false)
  await folder.tap()
  assert.equal(await folder.getAttribute('aria-pressed'), 'true')
  assert.equal(await controls.isVisible(), false)

  const client = await page.context().newCDPSession(page)
  async function hold(row, until) {
    const { x, y, width, height } = await row.boundingBox()
    await client.send('Input.dispatchTouchEvent', {
      type: 'touchStart', touchPoints: [{ x: x + width / 2, y: y + height / 2 }],
    })
    await new Promise(resolve => setTimeout(resolve, 550))
    await client.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
    await until.waitFor()
  }
  await hold(folder, controls)
  for (const name of ['Selecionar todos', 'Limpar seleção']) {
    const control = controls.getByRole('button', { name })
    assert.equal(await control.evaluate(element => getComputedStyle(element).borderRadius), '0px')
    assert.equal(await control.locator('svg').count(), 1)
  }
  assert.equal(await folder.getAttribute('aria-pressed'), 'true')
  assert.equal(await panel.locator('.file-context:popover-open').count(), 0)
  await file.tap()
  await status.getByText('2 selecionados', { exact: true }).waitFor()
  assert.equal((await status.innerText()).trim(), '1 pasta, 2 arquivos | 2 selecionados')

  const folderMenu = panel.getByRole('group', { name: 'Ações de docs', exact: true })
  await hold(folder, folderMenu)
  assert.equal(await folderMenu.getByRole('button', { name: 'Abrir pasta', exact: true }).isVisible(), true)
  await click(folderMenu, 'Excluir')
  const deletion = page.getByRole('dialog', { name: 'Excluir · 1 item' })
  await deletion.getByText('docs', { exact: true }).waitFor()
  assert.equal(await deletion.getByText('anotações', { exact: true }).count(), 0)
  await click(deletion, 'Cancelar')

  const fileMenu = panel.getByRole('group', { name: 'Ações de anotações' })
  await hold(file, fileMenu)
  await fileMenu.getByRole('button', { name: 'Abrir como texto', exact: true }).waitFor()
  assert.equal(await fileMenu.getByRole('button', { name: 'Abrir pasta', exact: true }).count(), 0)
  assert.equal(await fileMenu.getByRole('button', { name: 'Compartilhar', exact: true }).count(), 0)
  await page.keyboard.press('Escape')
  await fileMenu.waitFor({ state: 'hidden' })
  await click(panel, 'Limpar seleção')
  assert.equal((await status.innerText()).trim(), '1 pasta, 2 arquivos')
  await click(panel, 'Selecionar itens')
  assert.equal(await controls.isVisible(), false)
})

test('a barra já recebe toques na abertura e na retomada com a área visível menor que a página', async t => {
  const page = await workspace(t, 390, 844, true)
  // Simula a diferença de altura enquanto as barras do navegador estão visíveis.
  await page.addInitScript(() => {
    Object.defineProperty(visualViewport, 'height', { configurable: true, value: 766 })
  })
  await page.reload()
  const bar = page.getByRole('navigation', { name: 'Navegação inferior' })
  await bar.waitFor()
  const checkBar = async height => {
    const frame = await bar.boundingBox()
    assert.equal(frame.y + frame.height, height)
    const hits = await bar.evaluate(el => [...el.querySelectorAll('button')].map(button => {
      const rect = button.getBoundingClientRect()
      return document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2)?.closest('button')?.ariaLabel
    }))
    assert.deepEqual(hits, ['Janelas abertas', 'Chat', 'MadEditor', 'Ferramentas'])
  }
  await checkBar(766)
  await page.evaluate(() => {
    Object.defineProperty(visualViewport, 'height', { configurable: true, value: 800 })
    window.dispatchEvent(new Event('pageshow'))
  })
  await checkBar(800)
  await page.evaluate(() => {
    delete visualViewport.height
    visualViewport.dispatchEvent(new Event('resize'))
  })
  await checkBar(844)
  await click(page, 'Ferramentas')
  await page.locator('#tool-sheet[open]').waitFor()
  assert.equal(await page.locator('#show-tools .lucide-wrench').count(), 1)
  assert.equal(await page.locator('#tool-sheet-title .lucide-wrench').count(), 1)
})

test('a barra inferior divide a largura em quatro alvos e abre o Chat diretamente, sem perder a janela', async t => {
  const page = await workspace(t, 390, 844, true)
  const bar = page.getByRole('navigation', { name: 'Navegação inferior' })
  const chat = bar.getByRole('button', { name: 'Chat', exact: true })
  const panel = page.getByRole('region', { name: 'Chat', exact: true })
  for (const width of [320, 639, 390]) {
    await page.setViewportSize({ width, height: 844 })
    const targets = await bar.getByRole('button').evaluateAll(buttons => buttons.map(button => {
      const { x, width } = button.getBoundingClientRect()
      const icon = button.querySelector('svg').getBoundingClientRect()
      return { name: button.ariaLabel, x, width, center: icon.x + icon.width / 2 }
    }))
    assert.deepEqual(targets.map(target => target.name), ['Janelas abertas', 'Chat', 'MadEditor', 'Ferramentas'])
    for (const [i, target] of targets.entries()) {
      assert.ok(Math.abs(target.width - width / 4) < 1)
      assert.ok(Math.abs(target.x - i * width / 4) < 1)
      assert.ok(Math.abs(target.center - (i + 0.5) * width / 4) < 1)
    }
  }
  await openWindow(page, 'Projetos')
  const name = page.getByLabel('Nome do projeto', { exact: true })
  await name.fill('Rascunho')
  await chat.tap()
  await panel.waitFor()
  assert.equal(await page.locator('dialog:modal').count(), 0)
  assert.equal(await chat.getAttribute('aria-current'), 'page')
  assert.equal(await name.isVisible(), false)
  await systemBack(page)
  assert.equal(await panel.isVisible(), true)
  assert.equal(await name.isVisible(), false)
  await click(page, 'Fechar Chat')
  await name.waitFor()
  assert.equal(await name.inputValue(), 'Rascunho')
  assert.equal(await chat.evaluate(button => button === document.activeElement), true)
  await click(page, 'Ferramentas')
  await page.locator('#tool-sheet[open]').waitFor()
  assert.equal(await page.locator('#tool-sheet').getByRole('button', { name: 'Chat' }).count(), 0)
})

test('o seletor de ferramentas abre Arquivos do projeto na área inteira da janela móvel', async t => {
  const page = await workspace(t, 390, 844, true)
  const calls = await mockProjectFiles(page, { nested: true })
  const trigger = page.getByRole('button', { name: 'Ferramentas', exact: true })
  const windows = page.locator('#show-windows')
  const sheet = page.locator('#tool-sheet')
  const files = page.getByRole('region', { name: 'Arquivos do projeto' })
  const toolHeading = files.getByRole('heading', { name: 'Arquivos do projeto' })
  assert.ok((await trigger.boundingBox()).x > (await windows.boundingBox()).x)
  assert.equal(await page.locator('.workspace-tools').count(), 0)

  await trigger.tap()
  const box = await sheet.boundingBox()
  assert.equal(box.width, 390)
  assert.equal(box.y + box.height, 844)
  assert.deepEqual(await sheet.locator('.choice').allTextContents(), ['Arquivos do projeto', 'Git'])
  await click(page, 'Arquivos do projeto')
  await sheet.waitFor({ state: 'hidden' })
  await files.getByText('Selecione um projeto para navegar pelos arquivos.').waitFor()
  assert.equal(await toolHeading.evaluate(heading => heading === document.activeElement), true)
  const frame = await files.boundingBox()
  const bar = await page.locator('.bottom-bar').boundingBox()
  const topbar = await page.locator('.topbar').boundingBox()
  assert.equal(frame.x, 0)
  assert.equal(frame.width, 390)
  assert.equal(frame.y, topbar.y + topbar.height)
  assert.equal(frame.y + frame.height, bar.y)
  await click(page, 'Fechar Arquivos do projeto')
  await files.waitFor({ state: 'hidden' })
  assert.equal(await trigger.evaluate(button => button === document.activeElement), true)

  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await openWindow(page, 'Projetos')
  const previous = page.locator('#window-projects')
  await trigger.tap()
  await click(page, 'Arquivos do projeto')
  await files.getByText('README.md', { exact: true }).waitFor()
  await previous.waitFor({ state: 'hidden' })
  const folder = files.getByRole('button', { name: 'docs', exact: true })
  await folder.tap()
  assert.equal(await folder.getAttribute('aria-pressed'), 'true')
  assert.equal(await files.locator('[aria-current="location"]').innerText(), 'MadHive')
  await folder.tap()
  await files.getByRole('button', { name: 'Abrir pasta guias' }).tap()
  await files.getByText('Esta pasta está vazia.').waitFor()
  assert.equal(await files.locator('[aria-current="location"]').innerText(), 'guias')
  await systemBack(page)
  await files.getByRole('button', { name: 'guias', exact: true }).waitFor()
  assert.equal(await files.locator('[aria-current="location"]').innerText(), 'docs')
  await systemBack(page)
  await files.getByRole('button', { name: 'README.md', exact: true }).waitFor()
  const callsAtRoot = calls.length
  await systemBack(page)
  assert.equal(await files.locator('[aria-current="location"]').innerText(), 'MadHive')
  assert.equal(calls.length, callsAtRoot)
  assert.equal(await previous.isVisible(), false)
  await click(page, 'Fechar Arquivos do projeto')
  await files.waitFor({ state: 'hidden' })
  await previous.waitFor()

  await trigger.tap()
  await page.keyboard.press('Escape')
  await sheet.waitFor({ state: 'hidden' })
  assert.equal(await trigger.evaluate(button => button === document.activeElement), true)
  await trigger.tap()
  await page.setViewportSize({ width: 640, height: 900 })
  await page.getByRole('complementary', { name: 'Painel de ferramentas' }).waitFor()
  assert.equal(await page.locator('dialog:modal').count(), 0)
})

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
