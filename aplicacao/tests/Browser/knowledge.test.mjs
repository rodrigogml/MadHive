import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { after, before, test } from 'node:test'
import { chromium } from 'playwright'

let browser
let html
let catalog
let navigation

before(async () => {
  // Exercita o mesmo catálogo que a rota produz, inclusive cartões sem posição na árvore.
  catalog = JSON.parse(execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    echo json_encode((new App\Knowledge\Service\CardReview(new App\Knowledge\Service\KnowledgeCatalog()))->catalog(), JSON_THROW_ON_ERROR);
  `], { encoding: 'utf8' }))
  navigation = JSON.parse(execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    echo json_encode((new App\Knowledge\Service\NavigationCatalog())->read(), JSON_THROW_ON_ERROR);
  `], { encoding: 'utf8' }))
  const manifest = JSON.parse(await readFile('public/build/manifest.json', 'utf8'))
  const entry = manifest['resources/js/app.ts']
  html = `<!doctype html><html lang="pt-BR"><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/design-system/tokens.css">
    <link rel="stylesheet" href="/design-system/themes.css">
    <script src="/design-system/appearance.js"></script>
    ${entry.css.map(file => `<link rel="stylesheet" href="/build/${file}">`).join('')}
    <script type="module" src="/build/${entry.file}"></script><div id="app"></div></html>`
  browser = await chromium.launch()
})
after(() => browser?.close())

const click = (root, name) => root.getByRole('button', { name, exact: true }).click()
const item = (frame, name) => frame.getByRole('treeitem', { name, exact: true })
const sheet = (frame, name) => frame.locator('article').getByRole('heading', { level: 2, name, exact: true })
const search = frame => frame.getByRole('searchbox', { name: 'Buscar cartões' })

async function workspace(t, { width = 1440, height = 900, failProjects = false, respond, icons = false, current = false, tree = navigation } = {}) {
  const page = await browser.newPage({ viewport: { width, height }, hasTouch: width < 1024, reducedMotion: 'reduce' })
  const calls = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  t.after(async () => {
    await page.close()
    assert.deepEqual(errors, [])
    assert.deepEqual(calls.filter(call => !['GET /api/projects', 'GET /api/knowledge', 'GET /api/knowledge/navigation'].includes(call)), [])
  })
  page.setDefaultTimeout(5000)
  await page.route('**/*', route => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    if (pathname === '/') return route.fulfill({ contentType: 'text/html', body: html })
    if (/^\/(build|design-system)\//.test(pathname)) return route.fulfill({ path: 'public' + pathname })
    if (pathname.startsWith('/api/')) calls.push(request.method() + ' ' + pathname)
    if (pathname === '/api/projects') return route.fulfill(failProjects
      ? { status: 503, json: {} }
      : { json: [{ id: 'mh', name: 'MadHive' }] })
    if (pathname === '/api/knowledge/navigation') return route.fulfill({ json: tree })
    if (pathname === '/api/knowledge') return respond ? respond(route) : route.fulfill({ json: catalog })
    return route.abort()
  })
  await page.goto('https://madhive.test/')
  if (width < 1024) await click(page, 'Abrir menu')
  const menu = page.locator('#group-system > .category')
  assert.equal(await menu.first().getAttribute('aria-label'), 'Conhecimento')
  assert.equal(await menu.last().getAttribute('aria-label'), 'Configurações')
  await click(page, 'Conhecimento')
  const submenu = page.locator('#category-knowledge')
  assert.deepEqual(await submenu.locator('h3').allTextContents(), ['Especificação de software', 'Padrões de interface'])
  assert.equal(await page.locator('.settings-window').count(), 0)
  assert.ok(!calls.includes('GET /api/knowledge'))
  const title = icons ? 'Iconografia' : 'Cartões de definição'
  await click(submenu, title)
  const frame = page.locator(icons ? '#window-iconography' : '#window-knowledge')
  await frame.getByRole('heading', { name: title, exact: true }).waitFor()
  assert.equal(await frame.locator('.title-block span').textContent(),
    'Conhecimento · ' + (icons ? 'Padrões de interface' : 'Especificação de software'))
  await submenu.waitFor({ state: 'hidden' })
  if (!icons && !current) await click(frame, 'Consultar estrutura anterior')
  return { page, frame, calls }
}

async function matrixExample(t, width, height) {
  const card = JSON.parse(await readFile('../docs/repertorios/exemplos/calculadora.matriz.json', 'utf8'))
  const root = { id: 'interaction', title: 'Interfaces e Canais', children: [{ card: { id: card.id } }] }
  const tree = { dimensions: [root], cards: [card], warnings: [] }
  const { page, frame } = await workspace(t, { current: true, tree, width, height })
  await item(frame, card.title).click()
  await frame.getByText('Resposta · Matriz').waitFor()
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  await examples.locator('table').first().waitFor()
  return { page, frame, examples }
}

const cardTabs = ['Cartão', 'Exemplos de avaliação', 'Origem']
const cardTab = (frame, name) => frame.getByRole('tab', { name, exact: true })

async function selectCardTab(frame, name) {
  const tab = cardTab(frame, name)
  await tab.click()
  const panel = frame.getByRole('tabpanel')
  await panel.waitFor()
  assert.equal(await tab.getAttribute('aria-selected'), 'true')
  assert.equal(await panel.getAttribute('id'), await tab.getAttribute('aria-controls'))
  return panel
}

async function expandSource(panel, title) {
  const block = panel.locator('details').filter({ hasText: title })
  await block.locator('summary').click()
  const json = block.locator('pre')
  await json.waitFor()
  return JSON.parse(await json.textContent())
}

for (const [device, width, height] of [['celular', 390, 844], ['tablet', 768, 1024], ['desktop', 1440, 900]]) {
  test('matriz preserva coordenadas ao trocar os eixos no ' + device, async t => {
    const { frame, examples } = await matrixExample(t, width, height)
    const first = examples.locator('li').first()
    const second = examples.locator('li').nth(1)
    const cells = (root, row) => root.locator('tbody tr').nth(row).locator('td').allTextContents()
    assert.deepEqual(await cells(first, 0), ['Sim', 'Sim', 'Não'])
    assert.deepEqual(await cells(second, 0), ['Sim', 'Sim', 'Indefinido'])
    await first.getByRole('combobox', { name: 'Canal', exact: true }).selectOption('2')
    assert.deepEqual(await cells(first, 1), ['Não', 'Não', 'Sim'])
    await first.getByRole('combobox', { name: 'Linhas' }).selectOption('0')
    assert.deepEqual(await cells(first, 1), ['Não', 'Sim', 'Não'])
    await first.getByRole('combobox', { name: 'Colunas' }).selectOption('0')
    assert.deepEqual(await cells(first, 0), ['Sim', 'Não', 'Não'])
    await selectCardTab(frame, 'Cartão')
    await selectCardTab(frame, 'Exemplos de avaliação')
    assert.equal(await first.getByRole('combobox', { name: 'Colunas' }).inputValue(), '0')
    assert.deepEqual(await cells(first, 0), ['Sim', 'Não', 'Não'])
    assert.deepEqual(await cells(second, 0), ['Sim', 'Sim', 'Indefinido'])
    assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  })

  test('três abas separam a ficha, os exemplos e as duas fontes expansíveis no ' + device, async t => {
    const { frame } = await workspace(t, { width, height, current: true })
    const card = navigation.cards.find(card => card.id === 'vision.project-purpose')
    await item(frame, card.title).click()
    await sheet(frame, card.title).waitFor()
    assert.equal(await frame.getByRole('tablist').getByRole('tab').count(), cardTabs.length)
    const strip = await frame.getByRole('tablist').evaluate(el => ({
      overflow: el.scrollWidth > el.clientWidth,
      rows: new Set(Array.from(el.children, tab => tab.offsetTop)).size,
    }))
    assert.equal(strip.rows, 1)
    if (width >= 768) assert.equal(strip.overflow, false)
    for (const [index, name] of cardTabs.entries()) {
      assert.equal(await frame.getByRole('tab').nth(index).getAttribute('id'), await cardTab(frame, name).getAttribute('id'))
    }
    assert.equal(await cardTab(frame, 'Cartão').getAttribute('aria-selected'), 'true')
    assert.equal(await frame.getByRole('tabpanel').getAttribute('id'), 'knowledge-card')
    assert.ok(await frame.locator('#knowledge-examples').isHidden())
    const examples = await selectCardTab(frame, 'Exemplos de avaliação')
    assert.equal(await examples.getAttribute('id'), 'knowledge-examples')
    assert.ok(await frame.locator('#knowledge-card').isHidden())
    const rows = examples.locator('li')
    await rows.first().waitFor()
    assert.equal(await rows.count(), 6)
    assert.equal(await examples.getByText('Suficiente', { exact: true }).count(), 4)
    assert.equal(await examples.getByText('Insuficiente', { exact: true }).count(), 2)
    for (const [index, example] of card.sufficiency.examples.entries()) {
      const row = rows.nth(index)
      assert.equal(await row.locator('blockquote').textContent(), '“' + example.answer + '”')
      assert.equal(await row.locator('p').textContent(), example.reason)
    }
    assert.ok(await examples.evaluate(el => el.scrollWidth <= el.clientWidth))
    const source = await selectCardTab(frame, 'Origem')
    assert.ok(await frame.locator('#knowledge-examples').isHidden())
    assert.ok(await cardTab(frame, 'Origem').evaluate(el => {
      const bar = el.parentElement
      return el.offsetLeft >= bar.scrollLeft - 1 && el.offsetLeft + el.offsetWidth <= bar.scrollLeft + bar.clientWidth + 1
    }))
    const blocks = source.locator('details')
    const states = () => blocks.evaluateAll(items => items.map(item => item.open))
    assert.deepEqual(await states(), [false, false])
    assert.equal(await source.locator('pre:visible').count(), 0)
    const original = JSON.parse(await readFile('../definitions/cards/vision.project-purpose.json', 'utf8'))
    const root = JSON.parse(await readFile('../definitions/navigation/vision-purpose.json', 'utf8'))
    assert.deepEqual(await expandSource(source, 'Arquivo do cartão'), original)
    assert.deepEqual(await states(), [true, false])
    assert.deepEqual(await expandSource(source, 'Referência na árvore'), root.children.find(node => node.card?.id === card.id))
    assert.deepEqual(await states(), [true, true])
    assert.equal(await source.locator('pre:visible').count(), 2)
    assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
    await blocks.first().locator('summary').click()
    assert.deepEqual(await states(), [false, true])
    await blocks.last().locator('summary').click()
    assert.deepEqual(await states(), [false, false])
    await selectCardTab(frame, 'Exemplos de avaliação')
    assert.ok(await rows.first().isVisible())
  })

  test('Revisar abre o Chat com rascunho removível e preserva a ficha no ' + device, async t => {
    const { page, frame } = await workspace(t, { width, height, current: true })
    const calls = []
    await page.route('**/api/chat/conversations**', route => {
      calls.push(route.request().method())
      return route.fulfill({ json: { conversations: [] } })
    })
    await item(frame, 'Visão e Propósito').waitFor()
    assert.equal(await frame.getByRole('button', { name: 'Revisar' }).count(), 0)
    await item(frame, 'Função ou propósito do projeto').click()
    const source = await selectCardTab(frame, 'Origem')
    const json = await expandSource(source, 'Arquivo do cartão')
    assert.ok(!('reviewRevision' in json) && !('sourceAnswer' in json))
    await selectCardTab(frame, 'Cartão')
    const dialog = page.getByRole('dialog', { name: 'Revisar com a Hexa' })
    await click(frame, 'Revisar')
    await click(dialog, 'Cancelar')
    await dialog.waitFor({ state: 'hidden' })
    await click(frame, 'Revisar')
    await click(dialog, 'Nova conversa')
    const input = page.getByRole('textbox', { name: 'Mensagem para Hexa' })
    await input.waitFor()
    await page.waitForFunction(() => document.activeElement?.getAttribute('aria-label') === 'Mensagem para Hexa')
    const form = page.getByRole('form', { name: 'Conversa corporativa' })
    const attachment = form.getByRole('group', { name: 'Cartão anexado' })
    assert.match(await attachment.innerText(), /Função ou propósito do projeto/)
    await input.fill('Diferencie canais e ambientes')
    await click(form, 'Remover referência')
    assert.equal(await attachment.count(), 0)
    assert.equal(await input.inputValue(), 'Diferencie canais e ambientes')
    if (width === 390) await click(page, 'Fechar Chat')
    else await page.keyboard.press('Escape')
    await sheet(frame, 'Função ou propósito do projeto').waitFor()
    await click(frame, 'Revisar')
    await click(dialog, 'Diferencie canais e ambientes')
    await attachment.waitFor()
    assert.equal(await input.inputValue(), 'Diferencie canais e ambientes')
    assert.ok(await form.evaluate(el => el.scrollWidth <= el.clientWidth))
    assert.ok(calls.every(method => method === 'GET'))
  })
}

test('setas, Home e End mudam o foco, a seleção e o painel da ficha', async t => {
  const { frame, page } = await workspace(t, { current: true })
  await item(frame, 'Função ou propósito do projeto').click()
  await cardTab(frame, 'Cartão').focus()
  for (const [key, name] of [['ArrowRight', 'Exemplos de avaliação'], ['End', 'Origem'],
    ['ArrowLeft', 'Exemplos de avaliação'], ['Home', 'Cartão']]) {
    await page.keyboard.press(key)
    const tab = cardTab(frame, name)
    const panel = frame.getByRole('tabpanel')
    assert.ok(await tab.evaluate(el => document.activeElement === el))
    assert.equal(await tab.getAttribute('aria-selected'), 'true')
    assert.equal(await panel.getAttribute('aria-labelledby'), await tab.getAttribute('id'))
    assert.equal(await frame.getByRole('tab', { selected: true }).count(), 1)
  }
})

test('rolar a faixa de abas não muda o conteúdo e o teclado revela os extremos no celular', async t => {
  const { frame, page } = await workspace(t, { current: true, width: 320, height: 720 })
  await item(frame, 'Função ou propósito do projeto').click()
  const bar = frame.getByRole('tablist')
  await bar.evaluate(el => { el.scrollLeft = el.scrollWidth })
  assert.ok(await bar.evaluate(el => el.scrollLeft > 0))
  assert.equal(await frame.getByRole('tabpanel').getAttribute('id'), 'knowledge-card')
  await selectCardTab(frame, 'Origem')
  await page.keyboard.press('Home')
  assert.equal(await bar.evaluate(el => el.scrollLeft), 0)
  await page.keyboard.press('ArrowLeft')
  assert.equal(await frame.getByRole('tabpanel').getAttribute('id'), 'knowledge-source')
  assert.ok(await bar.evaluate(el => el.scrollLeft + el.clientWidth >= el.scrollWidth - 1))
})

test('as abas ficam acessíveis ao percorrer JSON longo em telas estreitas com escala confortável', async t => {
  const { page, frame } = await workspace(t, { current: true, width: 320, height: 720 })
  await page.evaluate(() => window.madHiveAppearance.save({
    theme: 'light', fontScale: 'comfortable', componentScale: 'comfortable', spacingScale: 'comfortable',
  }))
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, 'Cobertura das interfaces').click()
  const source = await selectCardTab(frame, 'Origem')
  await expandSource(source, 'Arquivo do cartão')
  const article = frame.locator('article')
  await article.evaluate(el => { el.scrollTop = el.scrollHeight })
  assert.ok(await article.evaluate(el => el.scrollTop > 0 && el.scrollWidth <= el.clientWidth))
  const bar = frame.getByRole('tablist')
  assert.ok(await bar.evaluate(el => el.scrollWidth > el.clientWidth && el.scrollLeft > 0))
  const offset = (await bar.boundingBox()).y - (await article.boundingBox()).y
  assert.ok(Math.abs(offset) < 1, 'a barra deve ficar junto ao topo da área de leitura')
  await selectCardTab(frame, 'Cartão')
  assert.equal(await article.evaluate(el => el.scrollTop), 0)
})

test('abrir outro cartão pela árvore começa na ficha e voltar restaura a aba anterior', async t => {
  const { frame } = await workspace(t, { current: true })
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, 'Canais e plataformas de interação').click()
  await selectCardTab(frame, 'Origem')
  await item(frame, 'Atores por interface').click()
  await sheet(frame, 'Atores por interface').waitFor()
  assert.equal(await frame.getByRole('tabpanel').getAttribute('id'), 'knowledge-card')
  await click(frame, 'Voltar à ficha anterior')
  await sheet(frame, 'Canais e plataformas de interação').waitFor()
  assert.equal(await frame.getByRole('tabpanel').getAttribute('id'), 'knowledge-source')
  assert.equal(await cardTab(frame, 'Origem').getAttribute('aria-selected'), 'true')
})

test('cancelar a abertura de uma conversa lenta mantém a ficha e não anexa o cartão', async t => {
  const { page, frame } = await workspace(t, { width: 390, height: 844, current: true })
  const thread = { id: 'slow', title: 'Pergunta anterior', state: 'completed' }
  let respond
  const delay = new Promise(resolve => { respond = resolve })
  await page.route('**/api/chat/conversations**', async route => {
    if (!route.request().url().endsWith('/slow')) return route.fulfill({ json: { conversations: [thread] } })
    await delay
    await route.fulfill({ json: { ...thread, messages: [] } })
  })
  await item(frame, 'Função ou propósito do projeto').click()
  await click(frame, 'Revisar')
  const dialog = page.getByRole('dialog', { name: 'Revisar com a Hexa' })
  await click(dialog, thread.title)
  await dialog.getByText('Abrindo conversa…').waitFor()
  await click(dialog, 'Cancelar')
  respond()
  await sheet(frame, 'Função ou propósito do projeto').waitFor()
  await click(frame, 'Revisar')
  await dialog.getByRole('button', { name: thread.title }).waitFor()
  assert.equal(await dialog.getByText('Rascunho', { exact: true }).count(), 0)
  assert.equal(await page.getByRole('textbox', { name: 'Mensagem para Hexa' }).count(), 0)
  await click(dialog, 'Cancelar')
  await click(page, 'Chat')
  await page.getByRole('textbox', { name: 'Mensagem para Hexa' }).waitFor()
  assert.equal(await page.getByRole('group', { name: 'Cartão anexado' }).count(), 0)
})

test('o envio explícito leva apenas a referência à conversa existente e mostra a proposta no histórico', async t => {
  const { page, frame } = await workspace(t, { current: true })
  const card = navigation.cards.find(card => card.id === 'vision.project-purpose')
  const reference = { id: card.id, revision: card.reviewRevision }
  const pending = { id: 'pending', title: 'Pergunta pendente', state: 'needs_creator' }
  const target = { id: 'completed', title: 'Canais do produto', state: 'completed' }
  const submitted = []
  const text = 'Como melhorar a pergunta?'
  const proposal = { revision: reference.revision, changes: [{ target: reference.id, action: 'revise',
    kind: 'card', scope: 'corporate', proposal: 'Distinguir canal de ambiente.', rationale: 'Evitar ambiguidades.',
    evidence: [reference.id], impact: 'Altera apenas a pergunta.' }] }
  const createdAt = new Date().toISOString()
  await page.route('**/api/chat/conversations**', route => {
    const request = route.request()
    if (request.method() === 'POST') {
      submitted.push(request.postDataJSON())
      assert.match(request.url(), /\/completed\/messages$/)
      if (submitted.length === 1) return route.fulfill({ status: 409, json: { code: 'reference_changed', message: 'O cartão mudou.' } })
      return route.fulfill({ status: 202, json: { receiptId: '1' } })
    }
    if (request.url().endsWith('/pending')) return route.fulfill({ json: { ...pending, messages: [] } })
    if (request.url().endsWith('/completed')) return route.fulfill({ json: { ...target, messages: submitted.length < 2 ? [] : [
      { id: '1', author: 'creator', createdAt, text, reference: { ...reference, title: card.title } },
      { id: '2', author: 'mh-hexa-knowledge-curator', createdAt, text: 'Sugiro uma revisão.', proposal },
    ] } })
    return route.fulfill({ json: { conversations: [pending, target] } })
  })
  await item(frame, 'Função ou propósito do projeto').click()
  await click(frame, 'Revisar')
  const dialog = page.getByRole('dialog', { name: 'Revisar com a Hexa' })
  await click(dialog, pending.title)
  await dialog.getByRole('alert').getByText(/aguarda uma resposta/).waitFor()
  await click(dialog, 'Fechar aviso')
  await click(dialog, target.title)
  const input = page.getByRole('textbox', { name: 'Mensagem para Hexa' })
  await input.fill(text)
  assert.equal(submitted.length, 0)
  await click(page, 'Enviar mensagem')
  await page.getByText('O cartão mudou.').waitFor()
  assert.equal(await input.inputValue(), text)
  await click(page, 'Enviar mensagem')
  const log = page.getByRole('log', { name: 'Mensagens' })
  await log.getByRole('group', { name: 'Cartão anexado' }).waitFor()
  assert.equal(submitted.length, 2)
  assert.deepEqual(submitted[0].reference, reference)
  assert.deepEqual(submitted[1], submitted[0])
  assert.equal(submitted[0].text, text)
  assert.equal(await page.getByRole('button', { name: 'Remover referência' }).count(), 0)
  const suggestion = log.getByRole('region', { name: 'Proposta de revisão' })
  await suggestion.getByText('Distinguir canal de ambiente.').waitFor()
  await suggestion.getByText('Justificativa e impacto').click()
  await suggestion.getByText('Evitar ambiguidades.').waitFor()
  assert.match(await suggestion.innerText(), /Altera apenas a pergunta/)
})


test('matriz com quatro eixos preserva o zero e mantém o JSON de exemplos irregulares', async t => {
  const card = JSON.parse(await readFile('../docs/repertorios/exemplos/calculadora.matriz.json', 'utf8'))
  const dimensions = ['Ano', 'Produto', 'Loja', 'Modelo'].map((title, i) =>
    ({ id: 'axis' + i, title, values: i < 2 ? ['A', 'B'] : ['X'] }))
  card.answer = { type: 'matrix', dimensions: dimensions.map(({ id, title }) => ({ id, title, type: 'string' })),
    cell: { type: 'integer' } }
  const answer = { type: 'matrix', dimensions, cells: [[[[0]], [[1]]], [[[2]], [[3]]]] }
  card.sufficiency.examples[0].answer = answer
  card.sufficiency.examples[1].answer = { ...answer, cells: [[]] }
  const root = { id: 'test', title: 'Teste', children: [{ card: { id: card.id } }] }
  const { frame } = await workspace(t, { current: true, tree: { dimensions: [root], cards: [card], warnings: [] } })
  await item(frame, card.title).click()
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const cell = examples.getByRole('cell')
  assert.equal(await cell.innerText(), '0')
  await examples.getByRole('combobox', { name: 'Ano' }).selectOption('1')
  await examples.getByRole('combobox', { name: 'Produto' }).selectOption('1')
  assert.equal(await cell.innerText(), '3')
  assert.deepEqual(JSON.parse(await examples.locator('pre').textContent()), card.sufficiency.examples[1].answer)
})

test('exemplos preservam respostas estruturadas e a aba explica a ausência de exemplos', async t => {
  const tree = structuredClone(navigation)
  const card = tree.cards.find(card => card.id === 'vision.project-purpose')
  const plain = { ...card, id: 'plain', title: 'Sem exemplos', sufficiency: { ...card.sufficiency } }
  delete plain.sufficiency.examples
  tree.cards.push(plain)
  tree.dimensions.find(root => root.id === 'vision-purpose').children.push({ card: { id: plain.id } })
  const answers = [{ users: ['pessoal'], online: false }, [], null, false, 0]
  card.sufficiency.examples = answers.map(answer => ({ answer, evaluation: 'insufficient', reason: 'Falta a função.' }))
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  assert.deepEqual((await examples.locator('pre').allTextContents()).map(text => JSON.parse(text)), answers)
  await item(frame, plain.title).click()
  await sheet(frame, plain.title).waitFor()
  const empty = await selectCardTab(frame, 'Exemplos de avaliação')
  await empty.getByText('Este cartão ainda não tem exemplos de avaliação.', { exact: true }).waitFor()
  assert.equal(await empty.locator('li, pre').count(), 0)
})

test('Proposta de valor do produto apresenta os benefícios e remete ao propósito no Briefing', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const name = 'Proposta de valor do produto'
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Função ou propósito do projeto'])
  assert.match(await frame.locator('#knowledge-instructions').innerText(), /Dispense uma nova pergunta/)
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  assert.equal(await examples.getByText('Suficiente', { exact: true }).count(), 6)
  assert.equal(await examples.getByText('Insuficiente', { exact: true }).count(), 3)
  assert.equal(await examples.locator('blockquote').count(), 9)
  assert.ok(await examples.evaluate(el => el.scrollWidth <= el.clientWidth))
  const source = await selectCardTab(frame, 'Origem')
  const ref = await expandSource(source, 'Referência na árvore')
  assert.equal(ref.card.id, 'vision.value-proposition')
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, 'Função ou propósito do projeto')
  await sheet(frame, 'Função ou propósito do projeto').waitFor()
})

test('Princípios fundamentais distingue a fase, os graus de obrigatoriedade e a ausência confirmada', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const name = 'Princípios fundamentais do produto'
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Função ou propósito do projeto', 'Proposta de valor do produto', 'Escopo funcional do produto'])
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const rules = examples.getByRole('table')
  assert.deepEqual(await rules.first().locator('th').allTextContents(),
    ['Princípio', 'Definição', 'Obrigatoriedade', 'Abrangência', 'Justificativa', 'Exceções'])
  assert.match(await rules.filter({ hasText: 'Preservação do valor contratado' }).innerText(), /Obrigatório.*Renegociações/s)
  assert.match(await rules.filter({ hasText: 'Continuidade do contexto' }).innerText(), /Recomendado/)
  const none = examples.locator('.examples > li').filter({ hasText: 'ausência de princípios' })
  assert.equal(await none.locator('dd').first().innerText(), 'Não')
  assert.equal(await none.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, 'Proposta de valor do produto')
  await sheet(frame, 'Proposta de valor do produto').waitFor()
})

test('a árvore abre em Visão e Propósito e mostra papéis e atividades em Usuários e Responsáveis', async t => {
  const { frame } = await workspace(t, { current: true })
  await sheet(frame, 'Visão e Propósito').waitFor()
  await item(frame, 'Usuários e Responsáveis').click()
  await item(frame, 'Atores principais').click()
  await sheet(frame, 'Atores principais').waitFor()
  await frame.getByText('Condicional', { exact: true }).waitFor()
  const rules = frame.locator('#knowledge-conditions')
  assert.match(await rules.innerText(), /interação direta com pessoas ou sistemas externos/)
  await rules.getByText('Obrigatório quando aplicável', { exact: true }).waitFor()
  assert.equal(await frame.getByRole('region', { name: 'Dependências diretas' }).count(), 0)
  const guidance = frame.locator('#knowledge-instructions')
  assert.match(await guidance.innerText(), /confirmada a ausência de interação externa/)
  await guidance.getByRole('button', { name: 'Canais e plataformas de interação' }).waitFor()
  await frame.getByText('Resposta · Tabela', { exact: true }).waitFor()
  await selectCardTab(frame, 'Exemplos de avaliação')
  const clinic = frame.locator('#knowledge-examples table').filter({ hasText: 'Paciente' }).first()
  assert.deepEqual(await clinic.locator('th > span').allTextContents(), ['Papel', 'Atividades'])
  const doctor = clinic.getByRole('row').filter({ hasText: 'Médico' })
  assert.ok((await doctor.locator('li').allTextContents()).includes('Consultar sua agenda'))
  await click(frame, 'Consultar estrutura anterior')
  await item(frame, 'Canais').waitFor()
  await search(frame).fill('users.primary-actors')
  await frame.getByText('Nenhum resultado para esta busca.').waitFor()
})

test('Funcionamento essencial preserva a identificação de cada interface e os limites da atividade', async t => {
  const { frame } = await workspace(t, { width: 390, height: 844, current: true })
  const name = 'Funcionamento essencial com recursos de interação indisponíveis'
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Interfaces e diferenciação funcional', 'Escopo funcional do produto', 'Restrições técnicas', 'Acessibilidade do produto'])
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const stock = examples.getByRole('table').filter({ hasText: 'Coletor de estoque' })
  assert.deepEqual(await stock.locator('th').allTextContents(),
    ['Canal', 'Interface', 'Condição de uso', 'Resultado mínimo', 'Limitações admitidas', 'Justificativa'])
  assert.equal(await stock.locator('td').first().innerText(), 'Aplicação móvel')
  assert.match(await stock.innerText(), /Câmera indisponível.*registrar a contagem/s)
  const shipping = examples.getByRole('table').filter({ hasText: 'Expedição' })
  assert.match(await shipping.innerText(), /Preservar a conferência.*permanecer bloqueada/s)
  const biometric = examples.locator('.examples > li').filter({ hasText: 'biometria' })
  await biometric.getByText('Insuficiente', { exact: true }).waitFor()
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, 'Interfaces e diferenciação funcional')
  await sheet(frame, 'Interfaces e diferenciação funcional').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
})

test('Identidade visual explica o envio posterior e distingue a marca dos arquivos recebidos', async t => {
  const { frame } = await workspace(t, { width: 390, height: 844, current: true })
  const name = 'Identidade visual da marca'
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const instructions = await frame.locator('#knowledge-instructions').innerText()
  assert.match(instructions, /enviar os arquivos depois/)
  assert.match(instructions, /criação ou adaptação da identidade visual/)
  assert.match(instructions, /solicitados novamente/)
  assert.match(instructions, /validação visual do produto/)
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const later = examples.locator('.examples > li').filter({ hasText: 'O marketing enviará' })
  assert.equal(await later.locator('dd').first().innerText(), 'Sim')
  const rows = later.getByRole('table').locator('tbody tr')
  assert.deepEqual(await rows.locator('td:first-child').allTextContents(), ['Logotipo', 'Manual de identidade visual'])
  assert.deepEqual(await rows.locator('td:last-child').allTextContents(), ['—', '—'])
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Interação adaptativa apresenta os métodos por contexto e mantém a enumeração compartilhada na origem', async t => {
  const { frame } = await workspace(t, { width: 390, height: 844, current: true })
  const name = 'Interação adaptativa por interface'
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Interfaces e diferenciação funcional', 'Cobertura das interfaces', 'Escopo funcional do produto'])
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const sales = examples.getByRole('table').filter({ hasText: 'Janela ampla' })
  const rows = sales.locator('tbody tr')
  assert.equal(await rows.count(), 2)
  assert.deepEqual(await rows.first().locator('td li').allTextContents(), ['Teclado', 'Mouse ou touchpad'])
  assert.deepEqual(await rows.last().locator('td li').allTextContents(), ['Toque', 'Teclado'])
  assert.match(await rows.last().locator('td').last().innerText(), /preservar a etapa e os valores/)
  const kiosk = examples.getByRole('table').filter({ hasText: 'Totem de retirada' })
  assert.deepEqual(await kiosk.locator('td li').allTextContents(), ['Leitor de códigos', 'Toque'])
  assert.equal(await kiosk.locator('td').last().innerText(), '—')
  const panels = examples.getByRole('table').filter({ hasText: 'Painel de atendimento' }).locator('tbody tr')
  assert.equal(await panels.count(), 2)
  assert.match(await panels.first().innerText(), /Interface web.*Painel de chamadas/s)
  assert.deepEqual(await panels.first().locator('td li').allTextContents(), ['Sem entrada do usuário'])
  assert.deepEqual(await panels.last().locator('td li').allTextContents(), ['Teclado', 'Mouse ou touchpad'])
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const source = await selectCardTab(frame, 'Origem')
  const card = await expandSource(source, 'Arquivo do cartão')
  assert.equal(card.answer.items.properties.inputs.items.openEnum, 'interaction.input-methods')
})

test('Consistência entre interfaces agrupa dois painéis web e uma API sob uma única regra', async t => {
  const { frame } = await workspace(t, { width: 390, height: 844, current: true })
  const name = 'Consistência de conceitos e regras entre interfaces'
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Interfaces e diferenciação funcional', 'Escopo funcional do produto', 'Princípios fundamentais do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const payment = panel.locator('.examples > li').filter({ hasText: 'Pagamento pendente' })
  const rules = payment.getByRole('region', { name: 'Conceitos e regras compartilhados' })
  assert.equal(await rules.locator(':scope > table > tbody > tr').count(), 1)
  const interfaces = rules.getByRole('region', { name: 'Interfaces envolvidas' })
  assert.deepEqual(await interfaces.locator('th').allTextContents(),
    ['Canal', 'Interface', 'Representação ou comportamento específico'])
  assert.deepEqual(await interfaces.locator('td:first-child').allTextContents(), ['Interface web', 'Interface web', 'API'])
  assert.deepEqual(await interfaces.locator('td:nth-child(2)').allTextContents(),
    ['Portal do cliente', 'Painel financeiro', 'API de pedidos'])
  assert.match(await interfaces.innerText(), /Em análise.*Aguardando confirmação/s)
  const stock = panel.locator('.examples > li').filter({ hasText: 'Saldo disponível' })
  assert.equal(await stock.locator('table table td .missing').count(), 3)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const source = await selectCardTab(frame, 'Origem')
  const card = await expandSource(source, 'Arquivo do cartão')
  assert.equal(card.answer.items.properties.interfaces.items.properties.channel.openEnum, 'interaction.channels')
})

test('Interfaces e diferenciação funcional distingue a disponibilidade por dispositivo dentro do mesmo canal no celular', async t => {
  const { frame } = await workspace(t, { width: 390, height: 844, current: true })
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, 'Interfaces e diferenciação funcional').click()
  const instructions = frame.locator('#knowledge-instructions')
  await instructions.getByText('reutilize a mesma identificação', { exact: true }).waitFor()
  assert.ok(await instructions.locator('em').getByText('Portal principal').isVisible())
  assert.match(await instructions.innerText(), /exceções de disponibilidade/)
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  await panel.locator('summary').click()
  assert.deepEqual(await panel.locator('dt').allTextContents(), ['Canal', 'Interface', 'Descrição funcional'])
  assert.equal(await panel.locator('dd').nth(1).innerText(), 'Nome que identifica a interface dentro do canal.')
  const tables = panel.getByRole('table')
  const original = JSON.parse(await readFile('../definitions/cards/interaction.channel-interfaces.json', 'utf8'))
  assert.equal(await tables.count(), original.sufficiency.examples.length)
  assert.deepEqual(await tables.first().locator('th').allTextContents(), ['Canal', 'Interface', 'Descrição funcional'])
  const rows = tables.nth(1).locator('tbody tr')
  assert.deepEqual(await rows.locator('td:first-child').allTextContents(),
    ['Interface web', 'Interface web', 'Aplicação móvel', 'Aplicação móvel'])
  assert.deepEqual(await rows.locator('td:nth-child(2)').allTextContents(),
    ['Portal do cliente', 'Painel administrativo', 'Aplicativo do cliente', 'Aplicativo do entregador'])
  const web = tables.filter({ hasText: 'Disponível exclusivamente em computadores e tablets' })
  assert.deepEqual(await web.locator('tbody tr td:first-child').allTextContents(), ['Interface web', 'Interface web'])
  assert.match(await web.getByRole('row').filter({ hasText: 'Portal do cliente' }).innerText(), /computadores, tablets e smartphones/)
  assert.match(await web.getByRole('row').filter({ hasText: 'Painel administrativo' }).innerText(), /exclusivamente em computadores e tablets/)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const source = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(source, 'Arquivo do cartão'), original)
})

test('Escopo e Prioridades abre após os canais e distingue previsão futura de entrega confirmada', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Escopo e Prioridades').waitFor()
  const roots = frame.locator('[role="treeitem"][aria-level="1"]')
  assert.deepEqual((await roots.allTextContents()).slice(0, 4), [
    'Visão e Propósito', 'Usuários e Responsáveis', 'Interfaces e Canais', 'Escopo e Prioridades',
  ])
  await item(frame, 'Escopo e Prioridades').locator('.twisty').click()
  await item(frame, 'Escopo funcional do produto').click()
  await sheet(frame, 'Escopo funcional do produto').waitFor()
  await frame.getByText('Obrigatório', { exact: true }).waitFor()
  const references = frame.locator('#knowledge-instructions button')
  assert.deepEqual(await references.allTextContents(), [
    'Função ou propósito do projeto', 'Atores principais', 'Interfaces e diferenciação funcional',
  ])
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const finance = examples.getByRole('table').filter({ hasText: 'Gestão multiempresa' })
  assert.deepEqual(await finance.locator('th').allTextContents(), ['Funcionalidade', 'Classificação', 'Descrição e abrangência'])
  assert.ok(await finance.locator('th:nth-child(-n+2) > span').evaluateAll(labels =>
    labels.every(label => label.getClientRects().length === 1)))
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const category = name => finance.getByRole('row').filter({ hasText: name }).locator('td').nth(1).innerText()
  assert.equal(await category('Fluxo de caixa'), 'Essencial')
  assert.equal(await category('Conciliação bancária'), 'Desejável')
  assert.equal(await category('Emissão de NF-e'), 'Entrega posterior confirmada')
  assert.equal(await category('Gestão multiempresa'), 'Previsão futura')
  assert.equal(await category('Folha de pagamento'), 'Fora do escopo')
  const source = await selectCardTab(frame, 'Origem')
  const original = JSON.parse(await readFile('../definitions/cards/scope.functional-scope.json', 'utf8'))
  assert.deepEqual(await expandSource(source, 'Arquivo do cartão'), original)
})

test('prioridades mantêm a ordem das escolhas e permitem consultar o contexto do escopo', async t => {
  const { frame } = await workspace(t, { current: true })
  await item(frame, 'Escopo e Prioridades').locator('.twisty').click()
  await item(frame, 'Prioridades em caso de conflito').click()
  await sheet(frame, 'Prioridades em caso de conflito').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Função ou propósito do projeto', 'Atores principais', 'Escopo funcional do produto'])
  await click(dependencies, 'Atores principais')
  await sheet(frame, 'Atores principais').waitFor()
  assert.equal(await dependencies.count(), 0)
  await click(frame, 'Voltar à ficha anterior')
  await sheet(frame, 'Prioridades em caso de conflito').waitFor()
  const instructions = frame.locator('#knowledge-instructions')
  assert.deepEqual(await instructions.locator('button').allTextContents(),
    ['Função ou propósito do projeto', 'Atores principais', 'Escopo funcional do produto'])
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const game = examples.getByRole('table').filter({ hasText: 'Diversão e engajamento' })
  assert.deepEqual(await game.locator('tbody td:first-child').allTextContents(),
    ['Diversão e engajamento', 'Desempenho', 'Aparência e identidade visual'])
  const source = await selectCardTab(frame, 'Origem')
  const original = await expandSource(source, 'Arquivo do cartão')
  assert.equal(original.answer.items.properties.priority.openEnum, 'product.priorities')
  await selectCardTab(frame, 'Cartão')
  await click(instructions, 'Escopo funcional do produto')
  await sheet(frame, 'Escopo funcional do produto').waitFor()
})

test('Restrições apresenta custos de operação, as três dependências e a ausência confirmada de limites', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Restrições').waitFor()
  const roots = frame.locator('[role="treeitem"][aria-level="1"]')
  assert.equal(await roots.nth(4).textContent(), 'Restrições')
  await item(frame, 'Restrições').locator('.twisty').click()
  await item(frame, 'Custos de operação e distribuição').click()
  await sheet(frame, 'Custos de operação e distribuição').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Função ou propósito do projeto', 'Canais e plataformas de interação', 'Escopo funcional do produto'])
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const confirmed = examples.locator('.examples > li').filter({ hasText: 'Infraestrutura' })
  assert.equal(await confirmed.locator('dd').first().innerText(), 'Sim')
  assert.deepEqual(await confirmed.locator('th').allTextContents(), ['Abrangência', 'Restrição', 'Exceções'])
  assert.ok((await confirmed.getByRole('table').innerText()).includes('licenças permanentes'))
  const exempt = examples.locator('.examples > li').filter({ hasText: 'O cliente confirmou' })
  assert.equal(await exempt.locator('dd').first().innerText(), 'Não')
  assert.equal(await exempt.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Restrições técnicas usa Constituição enquanto a fase padrão da dimensão continua sendo Briefing', async t => {
  assert.equal(navigation.dimensions.find(root => root.id === 'constraints').stage, 'briefing')
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Restrições').locator('.twisty').click()
  await item(frame, 'Restrições técnicas').click()
  await sheet(frame, 'Restrições técnicas').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const source = await selectCardTab(frame, 'Origem')
  const reference = await expandSource(source, 'Referência na árvore')
  assert.equal(reference.card.id, 'constraints.technical')
  assert.equal(reference.card.stage, 'constitution')
  assert.ok(!Object.hasOwn(await expandSource(source, 'Arquivo do cartão'), 'stage'))
})

test('Recursos tecnológicos mostra a tabela como apoio a uma única instrução do Briefing', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Restrições').locator('.twisty').click()
  await item(frame, 'Restrições técnicas').click()
  await click(frame.getByRole('region', { name: 'Dependências diretas' }), 'Recursos tecnológicos do sistema')
  await sheet(frame, 'Recursos tecnológicos do sistema').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const guidance = frame.locator('#knowledge-instructions')
  const opening = guidance.locator('li').first()
  assert.match(await opening.innerText(), /^Investigue os seguintes aspectos/)
  const table = opening.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Aspecto', 'Exemplos de recursos tecnológicos'])
  assert.match(await table.getByRole('row').filter({ hasText: 'Interfaces' }).innerText(), /Vaadin.*JSP.*TypeScript/)
  assert.match(await table.innerText(), /Docker/)
  assert.match(await guidance.innerText(), /deixar todas ou parte dessas escolhas para o Planejamento/)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const stack = examples.getByRole('table').filter({ hasText: 'PHP com Laravel' })
  assert.deepEqual(await stack.locator('th').allTextContents(), ['Recurso', 'Finalidade'])
  const delegated = examples.locator('.examples > li').filter({ hasText: 'O restante vocês escolhem' })
  assert.equal(await delegated.locator('dd').first().innerText(), 'Não')
  assert.equal(await delegated.getByRole('table').count(), 0)
  const source = await selectCardTab(frame, 'Origem')
  const reference = await expandSource(source, 'Referência na árvore')
  assert.ok(reference.card.instructions[0].includes('| Aspecto |'))
  assert.deepEqual(reference.card.dependsOn, ['interaction.channels', 'scope.functional-scope'])
  await selectCardTab(frame, 'Cartão')
  await click(guidance, 'Restrições técnicas')
  await sheet(frame, 'Restrições técnicas').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const restrictions = await selectCardTab(frame, 'Exemplos de avaliação')
  const hosting = restrictions.getByRole('row').filter({ hasText: 'Hospedagem do sistema' })
  assert.equal(await hosting.locator('td').nth(1).innerText(), 'Proibida')
})

test('limites entre partes do produto mostram exemplos de independência e remetem aos princípios', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const name = 'Responsabilidades e limites entre partes do produto'
  await item(frame, 'Contexto Técnico').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Escopo funcional do produto', 'Restrições técnicas', 'Princípios fundamentais do produto'])
  const guidance = frame.locator('#knowledge-instructions')
  const independence = guidance.getByRole('row').filter({ hasText: 'Independência de interfaces' })
  assert.match(await independence.innerText(), /sem a interface gráfica/)
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const payments = examples.getByRole('table').filter({ hasText: 'Pagamentos manuais' })
  assert.deepEqual(await payments.locator('th').allTextContents(),
    ['Parte responsável', 'Responsabilidade', 'Limite a preservar', 'Justificativa', 'Exceções'])
  const delegated = examples.locator('.examples > li').filter({ hasText: 'organização interna das funcionalidades' })
  assert.equal(await delegated.locator('dd').first().innerText(), 'Não')
  assert.equal(await delegated.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, 'Princípios fundamentais do produto')
  await sheet(frame, 'Princípios fundamentais do produto').waitFor()
})

test('tabelas nas instruções mantêm referências navegáveis e tratam marcação indevida como texto', async t => {
  const tree = structuredClone(navigation)
  const node = tree.dimensions.find(root => root.id === 'vision-purpose').children[0]
  const table = '| **Consulte** | Uso |\n| --- | --- |\n| {{card:users.primary-actors}} | <img src=x> [Teste](javascript:alert(1)) |'
  node.card.instructions = [table, 'A | B']
  node.card.conditions = { applicableWhen: [table] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, 'Função ou propósito do projeto').click()
  const guidance = frame.locator('#knowledge-instructions')
  const rendered = guidance.getByRole('table')
  assert.equal(await rendered.locator('th strong').innerText(), 'Consulte')
  assert.match(await rendered.innerText(), /<img src=x>/)
  assert.equal(await rendered.locator('img, a').count(), 0)
  assert.equal(await guidance.locator('li').last().innerText(), 'A | B')
  assert.equal(await frame.locator('#knowledge-conditions table').count(), 0)
  await click(rendered, 'Atores principais')
  await sheet(frame, 'Atores principais').waitFor()
})

test('Restrições técnicas permite consultar as integrações do Briefing em Contexto Técnico', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Contexto Técnico').waitFor()
  const roots = frame.locator('[role="treeitem"][aria-level="1"]')
  assert.equal(await roots.nth(5).textContent(), 'Contexto Técnico')
  await item(frame, 'Restrições').locator('.twisty').click()
  await item(frame, 'Restrições técnicas').click()
  await click(frame.getByRole('region', { name: 'Dependências diretas' }), 'Integrações do sistema')
  await sheet(frame, 'Integrações do sistema').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const examples = await selectCardTab(frame, 'Exemplos de avaliação')
  const balance = examples.locator('.examples > li').filter({ hasText: 'Balança do balcão' })
  assert.equal(await balance.locator('dd').first().innerText(), 'Sim')
  assert.ok((await balance.getByRole('table').innerText()).includes('peso do produto'))
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Dados e informações distingue o pré-requisito de escopo das referências de apoio', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').waitFor()
  const roots = frame.locator('[role="treeitem"][aria-level="1"]')
  assert.equal(await roots.nth(6).textContent(), 'Qualidade e Padrões')
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Dados e informações do sistema').click()
  await sheet(frame, 'Dados e informações do sistema').waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const guidance = frame.locator('#knowledge-instructions')
  assert.deepEqual(await guidance.locator('button').allTextContents(),
    ['Escopo funcional do produto', 'Atores principais', 'Integrações do sistema'])
  assert.match(await guidance.getByRole('table').innerText(), /Informações compartilhadas/)
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const simulation = panel.getByRole('table').filter({ hasText: 'Resultado da simulação' })
  assert.deepEqual(await simulation.locator('th').allTextContents(), ['Categoria', 'Conteúdo', 'Finalidade'])
  assert.match(await simulation.innerText(), /sem manter histórico/)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(guidance, 'Integrações do sistema')
  await sheet(frame, 'Integrações do sistema').waitFor()
})

test('Sensibilidade e privacidade distingue cuidados na mesma categoria e remete ao levantamento dos dados', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Sensibilidade e privacidade dos dados').click()
  await sheet(frame, 'Sensibilidade e privacidade dos dados').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Dados e informações do sistema'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const contacts = panel.getByRole('table').filter({ hasText: 'Celular pessoal do gerente' })
  assert.deepEqual(await contacts.locator('th').allTextContents(), ['Categoria', 'Abrangência', 'Cuidado', 'Uso e divulgação'])
  assert.deepEqual(await contacts.locator('tbody tr td:nth-child(3)').allTextContents(), ['Sem ressalva específica', 'Privacidade'])
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, 'Dados e informações do sistema')
  await sheet(frame, 'Dados e informações do sistema').waitFor()
})

test('Controle de acesso diferencia os usos de um mesmo portal e permite conferir o cartão de privacidade', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Controle de acesso e autenticação').click()
  await sheet(frame, 'Controle de acesso e autenticação').waitFor()
  const conditions = frame.locator('#knowledge-conditions')
  assert.equal(await conditions.locator('.rule').first().locator('p').count(), 3)
  assert.match(await conditions.innerText(), /previsão futura possuir regras de acesso e autenticação já definidas/)
  await conditions.getByText('Obrigatório quando aplicável', { exact: true }).waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Escopo funcional do produto', 'Integrações do sistema'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const portal = panel.getByRole('table').filter({ hasText: 'Consultar produtos e preços publicados.' })
  assert.deepEqual(await portal.locator('th').allTextContents(), ['Ator', 'Contexto', 'Acesso e limites', 'Exige autenticação?'])
  assert.deepEqual(await portal.locator('tbody tr td:first-child').allTextContents(), ['Visitante', 'Comprador'])
  assert.deepEqual(await portal.locator('tbody tr td:last-child').allTextContents(), ['Não', 'Sim'])
  const comparisons = panel.locator('.examples > li').filter({ hasText: 'Web · Portal de resultados' })
  assert.deepEqual((await comparisons.locator('.result').allInnerTexts()).map(text => text.trim()), ['Suficiente', 'Insuficiente'])
  const conditional = panel.locator('.examples > li').filter({ hasText: 'Se a API for oferecida' })
  assert.equal(await conditional.locator('tbody tr td:last-child').innerText(), 'Sim')
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(frame.locator('#knowledge-instructions'), 'Sensibilidade e privacidade dos dados')
  await sheet(frame, 'Sensibilidade e privacidade dos dados').waitFor()
})

test('Auditoria apresenta as operações a reconstituir e distingue a dispensa confirmada no celular', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Auditoria e rastreabilidade das operações').click()
  await sheet(frame, 'Auditoria e rastreabilidade das operações').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const sale = examples.filter({ hasText: 'Desconto excepcional' })
  assert.equal(await sale.locator('dd').first().innerText(), 'Sim')
  const table = sale.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Operação', 'Finalidade', 'O que comprovar'])
  assert.deepEqual(await table.locator('tbody tr td:first-child').allTextContents(), ['Alteração de preço', 'Desconto excepcional'])
  const board = examples.filter({ hasText: 'mural de avisos' })
  assert.equal(await board.locator('dd').first().innerText(), 'Não')
  assert.equal(await board.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Conformidade distingue as origens das exigências e as avaliações de duas respostas negativas', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Exigências de conformidade do produto').click()
  await sheet(frame, 'Exigências de conformidade do produto').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const bank = examples.filter({ hasText: 'Manual do banco' })
  assert.equal(await bank.locator('dd').first().innerText(), 'Sim')
  const table = bank.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Origem', 'Abrangência', 'Exigência'])
  assert.deepEqual(await table.locator('tbody tr td:first-child').allTextContents(), ['Manual do banco', 'Política da rede'])
  const confirmed = examples.filter({ hasText: 'calculadora de uso pessoal' })
  const pending = examples.filter({ hasText: 'precisa conferir com o banco' })
  for (const example of [confirmed, pending]) {
    assert.equal(await example.locator('dd').first().innerText(), 'Não')
    assert.equal(await example.getByRole('table').count(), 0)
  }
  assert.equal(await confirmed.getByText('Suficiente', { exact: true }).count(), 1)
  assert.equal(await pending.getByText('Insuficiente', { exact: true }).count(), 1)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Observabilidade distingue consulta sem aviso, alerta e dispensa de acompanhamento no celular', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Observabilidade e acompanhamento da operação').click()
  await sheet(frame, 'Observabilidade e acompanhamento da operação').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const prices = examples.filter({ hasText: 'Filiais sem atualização' })
  assert.equal(await prices.locator('dd').first().innerText(), 'Sim')
  const table = prices.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Situação', 'Quem acompanha', 'Acompanhamento esperado'])
  assert.deepEqual(await table.locator('tbody tr td:nth-child(2)').allTextContents(), ['Gerente da loja', 'Suporte da rede'])
  const personal = examples.filter({ hasText: 'organização de fotos em segundo plano' })
  assert.equal(await personal.locator('dd').first().innerText(), 'Não')
  assert.equal(await personal.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(frame.locator('#knowledge-instructions'), 'Auditoria e rastreabilidade das operações')
  await sheet(frame, 'Auditoria e rastreabilidade das operações').waitFor()
})

test('Política de autorização apresenta as duas decisões e suas abrangências na Constituição', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const name = 'Política padrão de autorização'
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Controle de acesso e autenticação', 'Exigências de conformidade do produto'])
  const examples = (await selectCardTab(frame, 'Exemplos de avaliação')).locator('.examples > li')
  const mixed = examples.filter({ hasText: 'Demais operações sujeitas a controle de acesso' })
  assert.deepEqual(await mixed.locator('th').allTextContents(), ['Abrangência', 'Na ausência de regra aplicável'])
  assert.deepEqual(await mixed.locator('tbody td:last-child').allTextContents(), ['Permitir', 'Negar'])
  await mixed.getByText('Suficiente', { exact: true }).waitFor()
  const failure = examples.filter({ hasText: 'serviço de autorização estiver indisponível' })
  await failure.getByText('Insuficiente', { exact: true }).waitFor()
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Garantias de segurança distinguem a permissão de editar da validade da aprovação', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const name = 'Garantias de segurança do produto'
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  const access = 'Controle de acesso e autenticação'
  assert.deepEqual(await dependencies.locator('button').allTextContents(), [
    'Escopo funcional do produto', 'Sensibilidade e privacidade dos dados', access, 'Exigências de conformidade do produto'
  ])
  const examples = (await selectCardTab(frame, 'Exemplos de avaliação')).locator('.examples > li')
  const payment = examples.filter({ hasText: 'Pagamentos aprovados' })
  assert.deepEqual(await payment.locator('th').allTextContents(),
    ['Abrangência', 'Efeito a impedir', 'Garantia exigida', 'Referência de segurança', 'Exceções justificadas'])
  assert.match(await payment.getByRole('table').innerText(), /invalida a aprovação anterior.*observação interna/s)
  const permission = examples.filter({ hasText: 'Apenas o gerente pode editar' })
  await permission.getByText('Insuficiente', { exact: true }).waitFor()
  const none = examples.filter({ hasText: 'Calculadora local sem histórico' })
  assert.equal(await none.locator('dd').first().innerText(), 'Não')
  assert.equal(await none.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, access)
  await sheet(frame, access).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
})

test('Diagnóstico distingue evidências de um simples aviso e remete à observabilidade do Briefing', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const name = 'Garantias de diagnóstico das operações críticas'
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, name).click()
  await sheet(frame, name).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Constituição')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  const monitoring = 'Observabilidade e acompanhamento da operação'
  assert.deepEqual(await dependencies.locator('button').allTextContents(),
    ['Escopo funcional do produto', 'Sensibilidade e privacidade dos dados', monitoring])
  const examples = (await selectCardTab(frame, 'Exemplos de avaliação')).locator('.examples > li')
  const payments = examples.filter({ hasText: 'Cobranças por cartão' })
  assert.deepEqual(await payments.locator('th').allTextContents(),
    ['Operação ou conjunto de operações', 'Evidências mínimas', 'Relação entre evidências', 'Justificativa', 'Limites e exceções'])
  assert.match(await payments.getByRole('table').innerText(), /ainda sem resposta.*resposta tardia/s)
  const notification = examples.filter({ hasText: 'Importação noturna' })
  await notification.getByText('Insuficiente', { exact: true }).waitFor()
  const none = examples.filter({ hasText: 'padrões gerais de diagnóstico' })
  assert.equal(await none.locator('dd').first().innerText(), 'Não')
  assert.equal(await none.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, monitoring)
  await sheet(frame, monitoring).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
})

test('Desempenho mostra a carga de cada cenário e diferencia dispensa de estimativa pendente', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Desempenho e capacidade de operação').click()
  await sheet(frame, 'Desempenho e capacidade de operação').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const prices = examples.filter({ hasText: 'Consulta de preço no caixa' })
  assert.equal(await prices.locator('dd').first().innerText(), 'Sim')
  const table = prices.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Operação', 'Carga de referência', 'Resultado esperado'])
  const loads = table.locator('tbody tr td:nth-child(2)')
  assert.match(await loads.first().innerText(), /oito caixas/)
  assert.match(await loads.last().innerText(), /50 mil preços/)
  const confirmed = examples.filter({ hasText: 'organiza fotos em lotes ocasionais' })
  const pending = examples.filter({ hasText: 'não soube estimar o volume de remessas' })
  for (const example of [confirmed, pending]) {
    assert.equal(await example.locator('dd').first().innerText(), 'Não')
    assert.equal(await example.getByRole('table').count(), 0)
  }
  assert.equal(await confirmed.getByText('Suficiente', { exact: true }).count(), 1)
  assert.equal(await pending.getByText('Insuficiente', { exact: true }).count(), 1)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Acessibilidade distingue necessidades no mesmo portal e inclui documentos gerados sem tela própria', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Acessibilidade do produto').click()
  await sheet(frame, 'Acessibilidade do produto').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const portal = examples.filter({ hasText: 'alternativa ao uso do mouse' })
  assert.equal(await portal.locator('dd').first().innerText(), 'Sim')
  const table = portal.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Contexto', 'Barreira ou exigência', 'Resultado esperado'])
  assert.deepEqual(await table.locator('tbody tr td:first-child').allTextContents(),
    ['Web · Portal de inscrições', 'Web · Portal de inscrições'])
  const statement = examples.filter({ hasText: 'Extrato mensal em PDF' })
  assert.match(await statement.getByRole('table').innerText(), /leitor de tela/)
  const personal = examples.filter({ hasText: 'calculadora pessoal' })
  assert.equal(await personal.locator('dd').first().innerText(), 'Não')
  assert.equal(await personal.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Internacionalização apresenta idiomas por contexto e mantém a última coluna acessível no celular', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Internacionalização do produto').click()
  await sheet(frame, 'Internacionalização do produto').waitFor()
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const tables = panel.getByRole('table')
  const receipt = tables.filter({ hasText: 'Comprovante do comprador' })
  assert.deepEqual(await receipt.locator('th').allTextContents(), ['Contexto', 'Idiomas', 'Direção', 'Formatos regionais', 'Preparação'])
  assert.deepEqual(await receipt.locator('tbody tr').last().locator('li').allTextContents(), ['Português do Brasil', 'Inglês'])
  assert.equal(await tables.filter({ hasText: 'Atendimento exclusivamente por voz' }).locator('td').nth(2).innerText(), 'Não se aplica')
  assert.equal(await tables.filter({ hasText: 'Mostrador com números' }).locator('td').nth(1).innerText(), 'Sem idioma')
  assert.match(await tables.filter({ hasText: 'Painel LTR' }).locator('td').nth(2).innerText(), /RTL/)
  await receipt.locator('th').last().scrollIntoViewIfNeeded()
  assert.ok(await receipt.locator('th').last().evaluate(el => el.getBoundingClientRect().right <= el.closest('article').getBoundingClientRect().right + 1))
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Documentação do produto distingue material por público, integração sem tela e dispensa confirmada', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Qualidade e Padrões').locator('.twisty').click()
  await item(frame, 'Documentação do produto').click()
  await sheet(frame, 'Documentação do produto').waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const store = examples.filter({ hasText: 'Operador de caixa' })
  assert.equal(await store.locator('dd').first().innerText(), 'Sim')
  const table = store.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Público', 'Atividade', 'Material e condições de consulta'])
  assert.deepEqual(await table.locator('tbody tr td:first-child').allTextContents(), ['Operador de caixa', 'Responsável pela filial'])
  assert.match(await table.getByRole('row').filter({ hasText: 'Responsável pela filial' }).innerText(), /sem internet/)
  const integration = examples.filter({ hasText: 'Desenvolvedores dos parceiros' })
  assert.match(await integration.getByRole('table').innerText(), /Enviar pedidos pela API/)
  const personal = examples.filter({ hasText: 'calculadora pessoal' })
  assert.equal(await personal.locator('dd').first().innerText(), 'Não')
  assert.equal(await personal.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Visão de Futuro apresenta cenários de crescimento e distingue estabilidade de dados opcionais ausentes', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Visão de Futuro').waitFor()
  const roots = frame.locator('[role="treeitem"][aria-level="1"]')
  assert.equal(await roots.nth(7).textContent(), 'Visão de Futuro')
  await item(frame, 'Visão de Futuro').locator('.twisty').click()
  const title = 'Crescimento previsto de uso e operação'
  await item(frame, title).click()
  await sheet(frame, title).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const stores = examples.filter({ hasText: 'Lojas atendidas' })
  assert.equal(await stores.locator('dd').first().innerText(), 'Sim')
  const table = stores.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Indicador', 'Referência', 'Previsão', 'Horizonte ou condição', 'Risco conhecido'])
  assert.match(await table.locator('td').last().innerText(), /adesão parcial/)
  const users = examples.filter({ hasText: 'Usuários cadastrados' }).getByRole('table')
  assert.deepEqual(await users.locator('tbody tr td:nth-child(4)').allTextContents(), ['Em seis meses.', 'Em doze meses.'])
  const school = examples.filter({ hasText: 'Uma escola piloto' })
  assert.equal(await school.getByRole('table').locator('td').last().innerText(), '—')
  const stable = examples.filter({ hasText: 'A rede confirmou' })
  assert.equal(await stable.locator('dd').first().innerText(), 'Não')
  assert.equal(await stable.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('Evolução da oferta mostra modalidades por público e não pressupõe cobrança pelo sistema', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  await item(frame, 'Visão de Futuro').locator('.twisty').click()
  const title = 'Evolução do modelo de oferta do produto'
  await item(frame, title).click()
  await sheet(frame, title).waitFor()
  assert.equal(await frame.locator('article .meta .stage-title').innerText(), 'Fase · Briefing')
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.deepEqual(await dependencies.locator('button').allTextContents(), ['Escopo funcional do produto'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('.examples > li')
  const clinic = examples.filter({ hasText: 'Se o piloto for aprovado' })
  assert.equal(await clinic.locator('dd').first().innerText(), 'Sim')
  const table = clinic.getByRole('table')
  assert.deepEqual(await table.locator('th').allTextContents(), ['Público', 'Oferta de referência', 'Oferta prevista', 'Horizonte ou condição', 'Risco conhecido'])
  assert.match(await table.locator('td').nth(2).innerText(), /cobrança ficará fora do sistema/)
  const calculator = examples.filter({ hasText: 'Usuários ocasionais' }).getByRole('table')
  assert.deepEqual(await calculator.locator('tbody tr td:first-child').allTextContents(), ['Usuários ocasionais', 'Profissionais'])
  const stable = examples.filter({ hasText: 'O cliente confirmou que continuará' })
  assert.equal(await stable.locator('dd').first().innerText(), 'Não')
  assert.equal(await stable.getByRole('table').count(), 0)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('a fase acompanha a posição do cartão sem acrescentar os valores herdados à Origem', async t => {
  const card = navigation.cards.find(card => card.id === 'vision.project-purpose')
  const inherited = { card: { id: card.id } }
  const subgroup = { id: 'modules', title: 'Módulos', children: [inherited] }
  const group = { id: 'product', title: 'Produto', stage: 'specification',
    children: [{ card: { id: card.id, stage: 'planning' } }, { group: subgroup }] }
  const root = { id: 'root', title: 'Raiz', stage: 'briefing', children: [inherited, { group }] }
  const tree = { dimensions: [root], cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  const article = frame.locator('article')
  const stage = article.locator('.meta .stage-title')
  await sheet(frame, 'Raiz').waitFor()
  assert.equal(await stage.innerText(), 'Fase padrão · Briefing')
  await item(frame, 'Produto').click()
  await sheet(frame, 'Produto').waitFor()
  assert.equal(await stage.innerText(), 'Fase padrão · Especificação')
  await frame.getByRole('tabpanel').getByRole('button', { name: 'Módulos' }).click()
  await sheet(frame, 'Módulos').waitFor()
  assert.equal(await stage.innerText(), 'Fase padrão · Especificação')
  await frame.getByRole('tabpanel').getByRole('button', { name: card.title }).click()
  await sheet(frame, card.title).waitFor()
  assert.equal(await stage.innerText(), 'Fase · Especificação')
  const source = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), inherited)
  await selectCardTab(frame, 'Cartão')
  await click(article, 'Raiz › Produto')
  await article.getByText('Fase · Planejamento', { exact: true }).waitFor()
  await click(article, 'Raiz')
  await article.getByText('Fase · Briefing', { exact: true }).waitFor()
})

test('dependências pertencem à posição do cartão, preservam IDs sem destino e não se confundem com referências', async t => {
  const card = navigation.cards.find(card => card.id === 'scope.decision-priorities')
  const actor = navigation.cards.find(card => card.id === 'users.primary-actors')
  const direct = { card: { id: card.id, instructions: ['Considere {{card:users.primary-actors}}.'] } }
  const nested = { card: { id: card.id, dependsOn: [actor.id, 'missing.card'] } }
  const group = { id: 'group', title: 'Grupo', children: [nested] }
  const root = { id: 'root', title: 'Raiz', children: [direct, { card: { id: actor.id } }, { group }] }
  const tree = { dimensions: [root], cards: [card, actor], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree, width: 320, height: 740 })
  await item(frame, card.title).click()
  await sheet(frame, card.title).waitFor()
  const dependencies = frame.getByRole('region', { name: 'Dependências diretas' })
  assert.equal(await dependencies.count(), 0)
  assert.equal(await frame.locator('#knowledge-instructions button').innerText(), actor.title)
  await click(frame.locator('article'), 'Raiz › Grupo')
  await dependencies.waitFor()
  assert.deepEqual(await dependencies.locator('button').allTextContents(), [actor.title])
  assert.equal(await dependencies.locator('code').innerText(), 'missing.card')
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  const source = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), nested)
  await selectCardTab(frame, 'Cartão')
  await click(dependencies, actor.title)
  await sheet(frame, actor.title).waitFor()
  await click(frame, 'Voltar à ficha anterior')
  await dependencies.waitFor()
  await click(frame, 'Voltar à ficha anterior')
  await frame.locator('#knowledge-instructions').waitFor()
  assert.equal(await dependencies.count(), 0)
})

test('formatação preserva busca, referências e JSON, com links externos isolados da ficha', async t => {
  const tree = structuredClone(navigation)
  const card = tree.cards.find(card => card.id === 'vision.project-purpose')
  const node = tree.dimensions.find(d => d.id === 'vision-purpose').children.find(child => child.card?.id === card.id)
  card.intent = 'Descobrir **função** e *origem* de ***cada projeto***. [Manual](https://docs.example.test/fiscal)'
  card.sufficiency.sufficient = 'Identifique o produto.\n\n- Um **portal**\n- Uma API\n\n1. Público\n2. Problema'
  card.sufficiency.insufficient = '> Nada\n\n# Título\n\n<script>throw new Error()</script>\n\n~~risco~~ ![imagem](https://docs.example.test/imagem)'
  node.card.conditions = { applicableWhen: ['Consultar **{{card:users.primary-actors}}**.'] }
  node.card.instructions = [
    'Abra {{group:users}}. Use `{{card:users.primary-actors}}` ou \\{{card:users.primary-actors}} como texto.',
    '[Inválido](javascript:alert(1)) [Local](/teste) [Outro](data:text/plain,x) <img src=x onerror=alert(1)>',
  ]
  const { page, frame } = await workspace(t, { current: true, tree })
  const preview = frame.locator('article .child').filter({ hasText: card.title })
  assert.match(await preview.innerText(), /Descobrir função e origem de cada projeto. Manual/)
  assert.equal(await preview.locator('a').count(), 0)
  await search(frame).fill('funcao e origem')
  await click(frame.locator('.knowledge-nav'), card.title)
  const panel = frame.locator('#knowledge-card')
  assert.equal(await panel.locator('.intent em strong').innerText(), 'cada projeto')
  assert.deepEqual(await panel.locator('.criteria ul li').allTextContents(), ['Um portal', 'Uma API'])
  assert.deepEqual(await panel.locator('.criteria ol li').allTextContents(), ['Público', 'Problema'])
  assert.equal(await panel.locator('script, img, h1, blockquote, del').count(), 0)
  assert.match(await panel.innerText(), /<script>throw new Error\(\)<\/script>/)
  const instructions = panel.locator('#knowledge-instructions')
  assert.deepEqual(await instructions.locator('button').allTextContents(), ['Usuários e Responsáveis'])
  assert.equal(await instructions.locator('code').innerText(), '{{card:users.primary-actors}}')
  assert.match(await instructions.innerText(), /ou \{\{card:users.primary-actors\}\} como texto/)
  const link = panel.getByRole('link')
  assert.equal(await link.count(), 1)
  assert.equal(await link.getAttribute('target'), '_blank')
  assert.equal(await link.getAttribute('rel'), 'noopener noreferrer external')
  await page.context().route('https://docs.example.test/**', route => route.fulfill({ contentType: 'text/html', body: '<h1>Manual</h1>' }))
  const [external] = await Promise.all([page.waitForEvent('popup'), link.click()])
  await external.getByText('Manual').waitFor({ timeout: 5000 })
  assert.deepEqual(await external.evaluate(() => [!!window.opener, document.referrer]), [false, ''])
  await external.close()
  assert.equal(page.url(), 'https://madhive.test/')
  assert.ok(await sheet(frame, card.title).isVisible())
  assert.equal(await cardTab(frame, 'Cartão').getAttribute('aria-selected'), 'true')
  const source = await selectCardTab(frame, 'Origem')
  assert.equal((await expandSource(source, 'Arquivo do cartão')).intent, card.intent)
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), node)
  await selectCardTab(frame, 'Cartão')
  await click(panel.locator('#knowledge-conditions strong'), 'Atores principais')
  await sheet(frame, 'Atores principais').waitFor()
})

test('exemplos distinguem títulos literais, descrições, campos sem título e valores parciais', async t => {
  const tree = structuredClone(navigation)
  const card = tree.cards.find(card => card.id === 'vision.project-purpose')
  card.answer = { type: 'array', items: { type: 'object', properties: {
    enabled: { type: 'boolean', title: '**Ativo**', description: 'Indica **acesso**.' },
    total: { type: 'integer' }, details: { type: 'object', properties: { name: { type: 'string', title: 'Nome' } } },
  } } }
  card.sufficiency.examples = [{ evaluation: 'insufficient', reason: 'Falta o **total**.\n\n- Pendente.',
    answer: [{ enabled: false, total: 0, details: { name: 'Item' } }, { enabled: true, extra: 'Outros' }] }]
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  await panel.locator('summary').click()
  assert.equal(await panel.locator('dd strong').innerText(), 'acesso')
  assert.deepEqual(await panel.locator('th').allTextContents(), ['**Ativo**', 'total', 'details', 'extra'])
  assert.deepEqual(await panel.locator('tr').nth(1).locator('td').allTextContents(), ['Não', '0', 'NomeItem', '—'])
  assert.deepEqual(await panel.locator('tr').nth(2).locator('td').allTextContents(), ['Sim', '—', '—', 'Outros'])
  assert.deepEqual(await panel.locator('.reason p').allTextContents(), ['Falta o total.', '- Pendente.'])
})

test('canais usa os títulos dos eixos e mantém as referências originais no JSON do cartão', async t => {
  const { frame } = await workspace(t, { current: true })
  const original = JSON.parse(await readFile('../definitions/cards/interaction.channels.json', 'utf8'))
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, original.title).click()
  await sheet(frame, original.title).waitFor()
  await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = frame.locator('#knowledge-examples li')
  assert.equal(await examples.count(), original.sufficiency.examples.length)
  const first = examples.first()
  const channel = first.getByRole('combobox', { name: 'Canal', exact: true })
  assert.equal(await channel.locator('option:checked').textContent(), 'Aplicação desktop')
  await first.getByRole('combobox', { name: 'Linhas' }).selectOption('0')
  assert.deepEqual(await first.locator('tbody th').allTextContents(),
    ['Aplicação desktop', 'Interface textual interativa', 'Aplicação móvel'])
  assert.equal(await examples.getByRole('columnheader', { name: 'Termux no Android' }).count(), 1)
  assert.equal(await examples.locator('pre').count(), 0)
  const source = await selectCardTab(frame, 'Origem')
  const json = await expandSource(source, 'Arquivo do cartão')
  assert.equal(json.answer.dimensions[0].openEnum, 'interaction.channels')
  assert.deepEqual(json, original)
})

test('uma enumeração no cartão mostra o título conhecido e o texto livre', async t => {
  const card = structuredClone(navigation.cards.find(card => card.id === 'vision.project-purpose'))
  card.answer = { type: 'string', openEnum: { web: 'Interface web' } }
  card.sufficiency.examples = ['web', { other: 'Painel tátil' }].map(answer => ({
    answer, evaluation: 'sufficient', reason: 'Canal identificado.',
  }))
  const tree = { dimensions: navigation.dimensions.filter(d => d.id === 'vision-purpose'), cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  await frame.getByText('Resposta · Enumeração extensível').waitFor()
  await selectCardTab(frame, 'Exemplos de avaliação')
  assert.deepEqual(await frame.locator('#knowledge-examples blockquote').allTextContents(), ['“Interface web”', '“Painel tátil”'])
})

test('uma enumeração fechada local exibe o título e preserva exemplos fora do formato', async t => {
  const card = structuredClone(navigation.cards.find(card => card.id === 'vision.project-purpose'))
  card.answer = { type: 'string', enum: { next: 'Próxima entrega', future: 'Entrega futura' } }
  card.sufficiency.examples = [
    { answer: 'next', evaluation: 'sufficient', reason: 'Cobertura definida.' },
    { answer: { other: 'Talvez' }, evaluation: 'insufficient', reason: 'Alternativa inválida.' },
  ]
  const tree = { dimensions: navigation.dimensions.filter(d => d.id === 'vision-purpose'), cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  await frame.getByText('Resposta · Enumeração', { exact: true }).waitFor()
  await selectCardTab(frame, 'Exemplos de avaliação')
  assert.equal(await frame.locator('#knowledge-examples blockquote').textContent(), '“Próxima entrega”')
  assert.deepEqual(JSON.parse(await frame.locator('#knowledge-examples pre').textContent()), { other: 'Talvez' })
})

test('o portal e o painel web mantêm atores, cobertura e conectividade próprios no mesmo navegador', async t => {
  const { frame } = await workspace(t, { current: true })
  const interfaces = ['Web · Portal do cliente', 'Web · Painel administrativo']
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, 'Atores por interface').click()
  await click(frame.getByRole('region', { name: 'Dependências diretas' }), 'Interfaces e diferenciação funcional')
  await sheet(frame, 'Interfaces e diferenciação funcional').waitFor()
  assert.deepEqual(await frame.getByRole('region', { name: 'Dependências diretas' }).locator('button').allTextContents(),
    ['Atores principais', 'Canais e plataformas de interação'])
  await click(frame, 'Voltar à ficha anterior')
  const actors = await selectCardTab(frame, 'Exemplos de avaliação')
  const roles = actors.locator('table').filter({ hasText: interfaces[1] }).first()
  assert.deepEqual(await roles.locator('thead th').allTextContents(), ['Papel / Interface', ...interfaces])
  assert.deepEqual(await roles.locator('tbody th').allTextContents(), ['Cliente', 'Administrador'])
  assert.deepEqual(await roles.locator('td').allTextContents(), ['Sim', 'Não', 'Não', 'Sim'])

  for (const [title, portal, admin] of [
    ['Cobertura das interfaces', 'Próxima entrega', ['Entrega futura', 'Entrega futura', 'Fora do escopo']],
    ['Conectividade das interfaces', 'Intermitente', ['Online', 'Online', 'Não aplicável']],
  ]) {
    await item(frame, title).click()
    const examples = await selectCardTab(frame, 'Exemplos de avaliação')
    const matrix = examples.locator('.matrix').filter({ hasText: interfaces[1] }).filter({ hasText: 'Smartphone' })
    const selector = matrix.getByRole('combobox', { name: 'Interface', exact: true })
    assert.deepEqual(await selector.locator('option').allTextContents(), interfaces)
    assert.deepEqual(await matrix.locator('td').allTextContents(), [portal, portal, portal])
    await selector.selectOption({ label: interfaces[1] })
    assert.deepEqual(await matrix.locator('td').allTextContents(), admin)
    await matrix.getByRole('combobox', { name: 'Linhas' }).selectOption({ label: 'Interface' })
    await matrix.getByRole('combobox', { name: 'Colunas' }).selectOption({ label: 'Dispositivo' })
    assert.deepEqual(await matrix.locator('tbody th').allTextContents(), interfaces)
    assert.deepEqual(await matrix.locator('tbody tr').nth(1).locator('td').allTextContents(), admin)
  }
})

test('Cobertura das interfaces preserva as coordenadas e distingue entregas, exclusão e pendência', async t => {
  const { frame } = await workspace(t, { current: true })
  const original = JSON.parse(await readFile('../definitions/cards/interaction.channel-coverage.json', 'utf8'))
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, original.title).click()
  await sheet(frame, original.title).waitFor()
  await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = frame.locator('#knowledge-examples li')
  const first = examples.first()
  assert.equal(await examples.count(), original.sufficiency.examples.length)
  assert.deepEqual(await first.locator('td').allTextContents(), ['Próxima entrega', 'Próxima entrega', 'Entrega futura'])
  await first.getByRole('combobox', { name: 'Linhas' }).selectOption('0')
  assert.deepEqual(await first.locator('tbody tr').nth(1).locator('td').allTextContents(),
    ['Fora do escopo', 'Próxima entrega', 'Fora do escopo'])
  assert.equal(await examples.locator('td.pending').first().textContent(), 'Indefinido')
  assert.equal(await examples.locator('pre').count(), 0)
  const source = await selectCardTab(frame, 'Origem')
  const json = await expandSource(source, 'Arquivo do cartão')
  assert.equal(json.answer.cell.enum, 'delivery.coverage')
  assert.deepEqual(json, original)
  await selectCardTab(frame, 'Cartão')
  await click(frame.locator('#knowledge-instructions'), 'Atores por interface')
  await sheet(frame, 'Atores por interface').waitFor()
})

test('Conectividade das interfaces distingue rede local, intermitência, descarte e pendência', async t => {
  const { frame } = await workspace(t, { current: true })
  await item(frame, 'Interfaces e Canais').locator('.twisty').click()
  await item(frame, 'Conectividade das interfaces').click()
  const rules = frame.locator('#knowledge-conditions')
  assert.deepEqual(await rules.locator('h4').allTextContents(), ['Aplicável quando', 'Obrigatório quando'])
  const panel = await selectCardTab(frame, 'Exemplos de avaliação')
  const examples = panel.locator('li')
  const definition = navigation.cards.find(card => card.id === 'interaction.channel-connectivity')
  assert.equal(await examples.locator('table').count(), definition.sufficiency.examples.length)
  await examples.first().getByRole('combobox', { name: 'Linhas' }).selectOption('0')
  assert.deepEqual(await examples.first().locator('td').allTextContents(), ['Offline', 'Offline', 'Não aplicável', 'Offline'])
  await examples.nth(1).getByRole('combobox', { name: 'Interface', exact: true }).selectOption('1')
  assert.deepEqual(await examples.nth(1).locator('tbody tr').nth(1).locator('td').allTextContents(),
    ['Não aplicável', 'Intermitente', 'Intermitente', 'Não aplicável'])
  assert.equal(await examples.nth(2).locator('td').textContent(), 'Online')
  assert.equal(await examples.nth(3).locator('td.pending').textContent(), 'Indefinido')
  assert.deepEqual(await examples.nth(4).locator('td').allTextContents(), ['Intermitente', 'Indefinido'])
  await selectCardTab(frame, 'Cartão')
  await click(rules, 'Cobertura das interfaces')
  await sheet(frame, 'Cobertura das interfaces').waitFor()
})

test('a célula de enumeração distingue uma opção conhecida, texto livre e pendência', async t => {
  const card = structuredClone(navigation.cards.find(card => card.id === 'vision.project-purpose'))
  const dimensions = [
    { id: 'actor', title: 'Papel', values: ['Autor'] },
    { id: 'task', title: 'Atividade', values: ['Redigir', 'Ler', 'Publicar'] },
  ]
  card.answer = { type: 'matrix', dimensions: dimensions.map(({ id, title }) => ({ id, title, type: 'string' })),
    cell: { type: 'string', openEnum: { web: 'Interface web' } } }
  card.sufficiency.examples = [{
    answer: { type: 'matrix', dimensions, cells: [['web', { other: 'Painel tátil' }, null]] },
    evaluation: 'insufficient', reason: 'Falta definir como publicar.',
  }]
  const tree = { dimensions: navigation.dimensions.filter(d => d.id === 'vision-purpose'), cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  await sheet(frame, card.title).waitFor()
  await selectCardTab(frame, 'Exemplos de avaliação')
  assert.deepEqual(await frame.locator('#knowledge-examples td').allTextContents(),
    ['Interface web', 'Painel tátil', 'Indefinido'])
})

test('Atores por interface traz instruções de preenchimento e abre as duas fontes da matriz', async t => {
  const { frame } = await workspace(t, { current: true, width: 390, height: 844 })
  const root = navigation.dimensions.find(d => d.id === 'interfaces-channels')
  const reference = root.children.find(node => node.card?.id === 'interaction.channel-actors').card
  const title = 'Atores por interface'
  await item(frame, root.title).locator('.twisty').click()
  await item(frame, title).click()
  await sheet(frame, title).waitFor()
  const instructions = frame.locator('#knowledge-instructions')
  assert.equal(await instructions.locator('li').count(), reference.instructions.length)
  assert.equal(await frame.locator('#knowledge-conditions li').count(), 0)
  const origin = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(origin, 'Referência na árvore'), { card: reference })
  await selectCardTab(frame, 'Exemplos de avaliação')
  assert.equal(await frame.locator('#knowledge-examples td.pending').first().textContent(), 'Indefinido')
  await selectCardTab(frame, 'Cartão')
  for (const source of ['Atores principais', 'Canais e plataformas de interação']) {
    await click(instructions, source)
    await sheet(frame, source).waitFor()
    if (source === 'Atores principais') {
      assert.match(await instructions.innerText(), /interações automatizadas/)
      assert.deepEqual(await instructions.locator('button').allTextContents(), ['Canais e plataformas de interação'])
    } else {
      assert.equal(await instructions.count(), 0)
    }
    await click(frame, 'Voltar à ficha anterior')
    await sheet(frame, title).waitFor()
  }
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('instruções se acumulam em ordem apenas no caminho selecionado, sem exigir condições', async t => {
  const card = navigation.cards.find(card => card.id === 'users.primary-actors')
  const leaf = { card: { id: card.id, instructions: ['Registre o papel.', 'Relacione as atividades.'] } }
  const group = { id: 'operators', title: 'Operadores', instructions: ['Considere {{group:other}}.'], children: [leaf] }
  const root = { id: 'root', title: 'Raiz', instructions: ['Use os nomes do projeto.'], children: [leaf, { group }] }
  const other = { id: 'other', title: 'Operação', children: [] }
  const tree = { dimensions: [root, other], cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  await sheet(frame, card.title).waitFor()
  const instructions = frame.locator('#knowledge-instructions')
  const rows = instructions.locator('li')
  assert.deepEqual(await rows.allTextContents(), ['Use os nomes do projeto.', ...leaf.card.instructions])
  await click(frame.locator('article'), 'Raiz › Operadores')
  assert.deepEqual(await rows.allTextContents(), ['Use os nomes do projeto.', 'Considere Operação.', ...leaf.card.instructions])
  assert.deepEqual(await instructions.locator('small').allTextContents(), ['Em Raiz', 'Em Operadores', 'Neste item'])
  assert.equal(await frame.locator('#knowledge-conditions').count(), 0)
  await click(instructions, 'Operação')
  await sheet(frame, 'Operação').waitFor()
  assert.equal(await instructions.count(), 0)
})

test('o mega menu Base de Conhecimento recebe o clique sobre as abas fixas no desktop', async t => {
  const { page, frame } = await workspace(t, { current: true })
  await item(frame, 'Interfaces e Canais').click()
  await sheet(frame, 'Interfaces e Canais').waitFor()
  await expandSource(await selectCardTab(frame, 'Origem'), 'Arquivo da dimensão')
  await frame.locator('article').evaluate(el => { el.scrollTop = el.scrollHeight })
  const tab = cardTab(frame, 'Origem')
  const point = await tab.evaluate(el => {
    const rect = el.getBoundingClientRect()
    return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 }
  })
  const receivesClick = (el, { x, y }) => el.contains(document.elementFromPoint(x, y))
  assert.ok(await tab.evaluate(receivesClick, point))
  await click(page, 'Conhecimento')
  const menu = page.locator('#category-knowledge')
  await menu.waitFor()
  assert.ok(await menu.evaluate(receivesClick, point))
  const tools = await page.locator('.tool-rail').boundingBox()
  assert.ok(await menu.evaluate(receivesClick, { x: tools.x + tools.width / 2, y: point.y }))
  await page.keyboard.press('Escape')
  await menu.waitFor({ state: 'hidden' })
  assert.ok(await tab.evaluate(receivesClick, point))
})

test('dimensão e grupos aninhados abrem em Cartões e mostram a própria estrutura em Origem', async t => {
  const card = navigation.cards.find(card => card.id === 'users.primary-actors')
  const roles = { id: 'roles', title: 'Papéis', children: [{ card: { id: card.id } }] }
  const people = { id: 'people', title: 'Pessoas', children: [{ group: roles }] }
  const root = { id: 'users', title: 'Usuários', children: [{ group: people }] }
  const tree = { dimensions: [root], cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  for (const [branch, child] of [[root, people], [people, roles], [roles, card]]) {
    await sheet(frame, branch.title).waitFor()
    assert.equal(await frame.getByRole('tab').count(), 2)
    assert.equal(await cardTab(frame, 'Cartões').getAttribute('aria-selected'), 'true')
    const link = frame.getByRole('tabpanel').getByRole('button', { name: child.title })
    assert.ok(await link.isVisible())
    const source = await selectCardTab(frame, 'Origem')
    assert.equal(await source.locator('details').count(), 1)
    assert.equal(await source.locator('details').evaluate(el => el.open), false)
    const path = 'definitions/navigation/users.json'
    assert.equal(await source.locator('summary code').textContent(), path)
    assert.deepEqual(await expandSource(source, path), branch)
    await selectCardTab(frame, 'Cartões')
    await link.click()
  }
  await sheet(frame, card.title).waitFor()
  assert.equal(await cardTab(frame, 'Cartão').getAttribute('aria-selected'), 'true')
})

test('a ficha exibe identificadores, fases e caminhos de origem sem versões', async t => {
  const root = navigation.dimensions.find(root => root.id === 'vision-purpose')
  const card = navigation.cards.find(card => card.id === 'vision.project-purpose')
  const { frame } = await workspace(t, { current: true })
  await item(frame, root.title).click()
  await sheet(frame, root.title).waitFor()
  const metadata = frame.locator('article .meta > *')
  assert.deepEqual(await metadata.allTextContents(), [root.id, 'Fase padrão · Briefing'])
  assert.equal(Object.hasOwn(root, 'version'), false)
  await item(frame, card.title).click()
  await sheet(frame, card.title).waitFor()
  assert.deepEqual(await metadata.allTextContents(), [card.id, 'Fase · Briefing'])
  const source = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await source.locator('summary code').allTextContents(), [
    'definitions/cards/vision.project-purpose.json', 'definitions/navigation/vision-purpose.json',
  ])
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), root.children.find(node => node.card?.id === card.id))
  const original = await expandSource(source, 'Arquivo do cartão')
  assert.equal(Object.hasOwn(original, 'version'), false)
  assert.deepEqual(original, JSON.parse(await readFile('../definitions/cards/vision.project-purpose.json', 'utf8')))
})

test('Origem exibe só a referência do caminho selecionado, sem pais ou irmãos do cartão', async t => {
  const card = navigation.cards.find(card => card.id === 'vision.project-purpose')
  const sibling = navigation.cards.find(card => card.id === 'users.primary-actors')
  const direct = { card: { id: card.id, conditions: { requiredWhen: true }, instructions: ['Descreva o produto.'] } }
  const nested = { card: { id: card.id, conditions: { preferredWhen: true }, instructions: ['Descreva o módulo.'] } }
  const group = { id: 'modules', title: 'Módulos', instructions: ['Considere o conjunto de módulos.'],
    children: [nested, { card: { id: sibling.id } }] }
  const root = { id: 'root', title: 'Raiz', conditions: { applicableWhen: true }, children: [direct, { group }] }
  const tree = { dimensions: [root], cards: [card, sibling], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  const source = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), direct)
  await source.locator('summary').filter({ hasText: 'Referência na árvore' }).click()
  await selectCardTab(frame, 'Cartão')
  await click(frame.locator('article'), 'Raiz › Módulos')
  await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), nested)
})

test('a busca reúne posições do mesmo cartão e cada caminho conserva a obrigatoriedade', async t => {
  const card = navigation.cards.find(card => card.id === 'vision.project-purpose')
  const leaf = { card: { id: card.id } }
  const group = { id: 'nested', title: 'Grupo', conditions: { requiredWhen: true }, children: [leaf] }
  const tree = { dimensions: [{ id: 'root', title: 'Raiz', children: [leaf, { group }] }],
    cards: [card], warnings: [] }
  const { frame } = await workspace(t, { current: true, tree })
  await item(frame, card.title).click()
  await sheet(frame, card.title).waitFor()
  assert.equal(await frame.locator('article').getByText('Obrigatório').count(), 0)
  await click(frame.locator('article'), 'Raiz › Grupo')
  await frame.locator('article').getByText('Obrigatório').waitFor()
  await search(frame).fill(card.id)
  await frame.locator('aside').getByText(card.title, { exact: true }).waitFor()
})

test('a ficha conserva as alternativas e permite consultar cartões e grupos do caminho', async t => {
  const tree = structuredClone(navigation)
  const root = tree.dimensions.find(d => d.id === 'users')
  const [actor] = root.children
  root.conditions = { applicableWhen: ['O produto descrito em {{card:vision.project-purpose}} envolver pessoas.', 'Houver sistemas externos.'] }
  actor.card.conditions = { requiredWhen: ['O grupo {{group:interfaces-channels}} indicar um canal de atendimento.'] }
  const group = { id: 'roles', title: 'Papéis', conditions: { preferredWhen: ['Houver vários papéis.'] }, children: [actor] }
  root.children = [{ group }]
  const { frame } = await workspace(t, { current: true, tree, width: 390, height: 844 })
  await item(frame, root.title).locator('.twisty').click()
  await item(frame, group.title).locator('.twisty').click()
  await item(frame, 'Atores principais').click()
  await frame.locator('article .tags').getByText('Condicional').waitFor()
  const rules = frame.locator('#knowledge-conditions')
  assert.deepEqual(await rules.locator('h4').allTextContents(), ['Aplicável quando', 'Preferencial quando', 'Obrigatório quando'])
  assert.match(await rules.innerText(), /ou Houver sistemas externos/)
  const source = await selectCardTab(frame, 'Origem')
  assert.deepEqual(await expandSource(source, 'Referência na árvore'), actor)
  await selectCardTab(frame, 'Cartão')
  await click(rules, 'Função ou propósito do projeto')
  await sheet(frame, 'Função ou propósito do projeto').waitFor()
  await click(frame, 'Voltar à ficha anterior')
  await click(rules, 'Interfaces e Canais')
  await sheet(frame, 'Interfaces e Canais').waitFor()
  await click(frame, 'Voltar à ficha anterior')
  await sheet(frame, 'Atores principais').waitFor()
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('uma referência ausente ou ambígua fica legível e não abre um destino arbitrário', async t => {
  const tree = structuredClone(navigation)
  const root = tree.dimensions.find(d => d.id === 'vision-purpose')
  const rule = 'Ver {{card:missing}} e {{group:repeated}}.'
  root.conditions = { preferredWhen: [rule] }
  for (const title of ['Um', 'Dois']) root.children.push({ group: { id: 'repeated', title, children: [] } })
  const { frame } = await workspace(t, { current: true, tree })
  const rules = frame.locator('#knowledge-conditions')
  await rules.getByText(rule).waitFor()
  assert.equal(await rules.locator('button').count(), 0)
})

test('as condições booleanas preservam a prioridade e os ramos fora de escopo na consulta', async t => {
  const tree = structuredClone(navigation)
  const root = tree.dimensions.find(d => d.id === 'vision-purpose')
  const [leaf] = root.children
  root.children = [
    { group: { id: 'outside', title: 'Outro contexto', conditions: { applicableWhen: false }, children: [leaf] } },
    { group: { id: 'preferred', title: 'Para detalhar', conditions: { preferredWhen: true }, children: [leaf] } },
  ]
  const { frame } = await workspace(t, { current: true, tree })
  await sheet(frame, root.title).waitFor()
  assert.deepEqual(await frame.locator('article .child strong').allTextContents(), ['Não aplicável', 'Preferencial'])
  await item(frame, 'Outro contexto').click()
  assert.equal(await frame.locator('article .child strong').textContent(), 'Não aplicável')
  await item(frame, 'Para detalhar').click()
  assert.equal(await frame.locator('article .child strong').textContent(), 'Obrigatório')
})

test('a árvore atual abre primeiro e a anterior permite somente consulta', async t => {
  const { frame, calls } = await workspace(t, { current: true })
  await item(frame, 'Função ou propósito do projeto').click()
  assert.ok(!calls.includes('GET /api/knowledge'))
  await frame.getByText('Obrigatório', { exact: true }).waitFor()
  await frame.getByText('Resposta · Texto').waitFor()
  await click(frame, 'Consultar estrutura anterior')
  await item(frame, 'Canais').click()
  assert.equal(await frame.getByRole('button', { name: 'Revisar' }).count(), 0)
  await click(frame, 'Voltar à estrutura atual')
  await sheet(frame, 'Visão e Propósito').waitFor()
})

test('Cartões de definição usa o ícone da janela nos cartões da árvore, lista e busca e distingue dimensões e grupos', async t => {
  const { page, frame } = await workspace(t)
  const dimension = item(frame, 'Interação humana')
  await dimension.waitFor()
  assert.ok(await dimension.locator('svg.lucide-folder-tree').isVisible())
  assert.ok(await frame.locator('.window-header svg.mh-definition-card').isVisible())
  const task = page.getByRole('button', { name: 'Ativar Cartões de definição' })
  assert.ok(await task.locator('svg.mh-definition-card').isVisible())
  assert.ok(await item(frame, 'Canais').locator('svg.mh-definition-card').isVisible())
  const group = item(frame, 'Acesso humano')
  assert.ok(await group.locator('svg.lucide-folder').isVisible())
  await group.click()
  await group.locator('svg.lucide-folder-open').waitFor()
  await item(frame, 'Uso individual ou por várias pessoas').locator('svg.mh-definition-card').waitFor()

  await click(frame, 'Todos os cartões')
  const results = frame.getByRole('group', { name: 'Resultados', exact: true })
  await results.getByRole('button', { name: 'Canais', exact: true }).locator('svg.mh-definition-card').waitFor()
  await search(frame).fill('tui.ascii-mark')
  await results.getByText('1 resultado', { exact: true }).waitFor()
  await results.getByRole('button', { name: 'Marca em ASCII', exact: true }).locator('svg.mh-definition-card').waitFor()

  await click(page, 'Conhecimento')
  const entry = page.getByRole('button', { name: 'Cartões de definição', exact: true })
  assert.ok(await entry.locator('svg.mh-definition-card').isVisible())
})

test('Iconografia é independente do projeto e todos os ícones têm representação e ficha', async t => {
  const { page, frame, calls } = await workspace(t, { icons: true, failProjects: true })
  const all = JSON.parse(await readFile('../definitions/iconography/icons.json', 'utf8'))
  const data = all.filter(icon => icon.scope === 'general')
  assert.equal(await frame.locator('.tiles button').count(), data.length)
  assert.equal(await frame.locator('.tiles button svg').count(), data.length)
  const sheet = frame.locator('article')
  assert.equal(await sheet.locator('h2').innerText(), 'Excluir')
  assert.match(await sheet.innerText(), /Remover imagem/)
  assert.equal(await sheet.locator('.preview.danger svg').count(), 1)
  await click(frame, 'Procurar pasta')
  assert.match(await sheet.innerText(), /SVG · MadHive/)
  assert.equal(await sheet.locator('code').first().textContent(), 'browse-folder')
  await click(frame, 'Alternar janelas')
  assert.equal(await sheet.locator('.preview svg').innerHTML(), await frame.locator('button[aria-pressed="true"] svg').innerHTML())
  await page.keyboard.press('Control+k')
  const input = frame.getByRole('searchbox')
  assert.ok(await input.evaluate(el => document.activeElement === el))
  await input.fill('TRASH2')
  assert.equal(await sheet.locator('h2').innerText(), 'Excluir')
  await frame.getByRole('combobox').selectOption({ label: 'Navegação' })
  await frame.getByText('Nenhum ícone encontrado.').waitFor()
  assert.equal(await sheet.count(), 0)
  await click(frame, 'Limpar filtros')
  assert.equal(await frame.locator('.tiles button').count(), data.length)
  await click(frame, 'Módulos do MadHive')
  assert.equal(await frame.locator('.tiles button').count(), all.length - data.length)
  assert.equal(await frame.locator('.tiles button svg').count(), all.length - data.length)
  assert.equal(calls.filter(call => call.endsWith('/api/knowledge')).length, 0)
})

test('Uso geral exibe os 64 tipos de arquivo e distingue extensões na galeria e na ficha', async t => {
  const { page, frame } = await workspace(t, { icons: true })
  await frame.getByRole('combobox', { name: 'Função do ícone' }).selectOption({ label: 'Tipos de arquivo' })
  const tiles = frame.locator('.tiles button')
  assert.equal(await tiles.count(), 64)
  assert.equal(await tiles.locator('svg').evaluateAll(icons => icons.filter(icon => icon.getBBox().width > 0).length), 64)
  for (const theme of ['light', 'dark']) {
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
    const ownColors = await frame.locator('svg[data-icon]').evaluateAll(icons => icons
      .filter(svg => getComputedStyle(svg).stroke !== getComputedStyle(svg.parentElement).color)
      .map(svg => svg.dataset.icon))
    assert.deepEqual(ownColors, [], theme)
  }

  const sheet = frame.locator('article')
  for (const [extension, id, symbol, source] of [
    ['.ts', 'typescript-source', 'TsMark', 'MadHive'],
    ['.blade.php', 'blade-template', 'Feather', 'Lucide'],
    ['.vue', 'vue-component', 'VueMark', 'MadHive'],
  ]) {
    await frame.getByRole('searchbox').fill(extension)
    assert.equal(await tiles.count(), 1, extension)
    await tiles.click()
    assert.equal(await sheet.locator('.identity code').innerText(), id)
    await sheet.locator('.patterns').getByText(extension, { exact: true }).waitFor()
    await sheet.locator('.source').getByText(symbol, { exact: true }).waitFor()
    await sheet.getByText('SVG · ' + source, { exact: true }).waitFor()
    assert.equal(await sheet.locator('.preview svg').innerHTML(), await tiles.locator('svg').innerHTML())
  }
})

test('Web e Ícones e controles usam desenhos distintos na galeria e nas fichas', async t => {
  const { page, frame } = await workspace(t, { icons: true })
  for (const [name, selector] of [['Web', '.mh-web-globe'], ['Ícones e controles', '.mh-control-scale']]) {
    const tile = frame.getByRole('button', { name, exact: true })
    await tile.click()
    assert.ok(await tile.locator(selector).isVisible())
    assert.ok(await frame.locator('.preview ' + selector).isVisible())
  }
  await click(page.getByRole('banner'), 'Aparência')
  assert.ok(await page.locator('#appearance legend .mh-control-scale').isVisible())
})

test('Terminal e Executor têm fichas distintas, com filtros por função ou módulo', async t => {
  const { frame } = await workspace(t, { icons: true })
  const list = frame.locator('.tiles button')
  const title = frame.locator('article h2')
  const field = frame.getByRole('searchbox')
  const select = frame.getByRole('combobox')
  await select.selectOption({ label: 'Janelas e painéis' })
  assert.equal(await frame.getByRole('button', { name: 'Executor' }).count(), 0)
  await select.selectOption({ label: 'Todas as funções' })
  await field.fill('terminal')
  assert.equal(await title.innerText(), 'Terminal')
  await click(frame, 'Módulos do MadHive')
  assert.equal(await field.inputValue(), 'terminal')
  assert.equal(await title.innerText(), 'Executor')
  assert.doesNotMatch(await frame.locator('article').innerText(), /Terminal Linux/)
  await field.fill('')
  await select.selectOption({ label: 'Cartões de definição' })
  assert.ok((await list.allTextContents()).includes('Pergunta sugerida'))
  assert.ok(!(await list.allTextContents()).includes('Executor'))
  await select.selectOption({ label: 'Executor' })
  assert.deepEqual(await list.allTextContents(), ['Executor'])
  await click(frame, 'Uso geral')
  await field.fill('executor')
  await click(frame, 'Ver em Módulos do MadHive (1)')
  assert.equal(await title.innerText(), 'Executor')
})

test('as duas janelas de Conhecimento alternam pela barra de tarefas e mantêm as próprias buscas', async t => {
  const { page, frame } = await workspace(t, { width: 768, height: 1024 })
  await search(frame).fill('terminal')
  await click(page, 'Abrir menu')
  await click(page, 'Conhecimento')
  await click(page, 'Iconografia')
  const gallery = page.locator('#window-iconography')
  await gallery.getByRole('searchbox').fill('refresh')
  await click(page, 'Ativar Cartões de definição')
  assert.equal(await search(frame).inputValue(), 'terminal')
  await click(page, 'Ativar Iconografia')
  assert.equal(await gallery.getByRole('searchbox').inputValue(), 'refresh')
  await click(page, 'Abrir menu')
  await click(page, 'Conhecimento')
  await click(page, 'Iconografia')
  assert.equal(await page.locator('.settings-window').count(), 2)
  await click(page, 'Fechar Iconografia')
  await frame.waitFor()
  assert.equal(await search(frame).inputValue(), 'terminal')
})

test('no celular, Voltar da ficha recupera a galeria, a pesquisa e o foco', async t => {
  const { page, frame } = await workspace(t, { width: 390, height: 844, icons: true })
  const input = frame.getByRole('searchbox')
  await input.fill('acoes')
  const tile = frame.getByRole('button', { name: 'Excluir', exact: true })
  await tile.tap()
  await frame.getByRole('button', { name: 'Voltar aos ícones' }).waitFor()
  assert.equal(await input.isVisible(), false)
  await page.goBack()
  await page.waitForFunction(() => history.state?.mhBack === 'workspace')
  await tile.waitFor()
  assert.ok(await tile.evaluate(el => el === document.activeElement))
  assert.equal(await input.inputValue(), 'acoes')
  await page.goBack()
  await page.waitForFunction(() => history.state?.mhBack === 'workspace')
  assert.equal(await input.inputValue(), '')
  await click(frame, 'Procurar pasta')
  await click(frame, 'Voltar aos ícones')
  await input.waitFor()
})

test('o catálogo de ícones mantém pesquisa, filtros e fichas dentro da janela nas escalas maiores', async t => {
  const { page, frame } = await workspace(t, { icons: true })
  await click(frame, 'Módulos do MadHive')
  await page.evaluate(() => window.madHiveAppearance.save({
    theme: 'dark', fontScale: 'comfortable', componentScale: 'comfortable', spacingScale: 'comfortable',
  }))
  for (const width of [3840, 1024, 768, 680, 390, 320]) {
    await page.setViewportSize({ width, height: 844 })
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    const checkWidths = () => frame.locator('.window-header, .title-block, .controls, .gallery, .tiles button, article').evaluateAll(
      nodes => nodes.filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.className))
    if (await frame.getByRole('button', { name: 'Voltar aos ícones', exact: true }).isVisible()) {
      // Mudar a orientação com uma ficha selecionada preserva a leitura.
      assert.equal(await frame.locator('article h2').innerText(), 'Pergunta sugerida')
      await click(frame, 'Voltar aos ícones')
    }
    assert.deepEqual(await checkWidths(), [], 'catálogo em ' + width)
    await click(frame, 'Pergunta sugerida')
    assert.deepEqual(await checkWidths(), [], 'ficha em ' + width)
    if (width < 680) await click(frame, 'Voltar aos ícones')
  }
})

test('Conhecimento abre apesar da indisponibilidade de Projetos e permite repetir a consulta após falha', async t => {
  const first = Promise.withResolvers()
  let retry = false
  const { frame } = await workspace(t, {
    failProjects: true,
    respond: async route => {
      if (retry) return route.fulfill({ json: catalog })
      retry = true
      await first.promise
      return route.fulfill({ status: 422, json: { message: 'Índice indisponível.' } })
    },
  })
  const loader = frame.locator('.content-loading')
  const box = await loader.boundingBox()
  const line = await loader.locator('.loading-line').boundingBox()
  assert.ok(Math.abs(box.x + box.width / 2 - line.x - line.width / 2) < 1)
  assert.ok(Math.abs(box.y + box.height / 2 - line.y - line.height / 2) < 1)
  first.resolve()
  await click(frame, 'Tentar novamente')
  await item(frame, 'Interação humana').waitFor()
  assert.equal(await loader.isVisible(), false)
})

test('o terminal exibe a pergunta da definição e mantém disponíveis ambos os ramos de navegação', async t => {
  const { frame } = await workspace(t)
  for (const title of ['Operação direta', 'Terminal', 'Modo de uso do terminal']) {
    await frame.getByRole('tree').getByText(title, { exact: true }).click()
  }
  await sheet(frame, 'Modo de uso do terminal').waitFor()
  const card = catalog.modules.flatMap(module => module.cards).find(card => card.id === 'terminal.modes')
  const article = await frame.locator('article').innerText()
  assert.ok(article.includes(card.question))
  for (const choice of card.choices) assert.ok(article.includes(choice.label))
  for (const branch of ['Menus interativos (TUI)', 'Comandos e argumentos (CLI)']) {
    assert.ok(await item(frame, branch).isVisible())
  }
  const title = await frame.getByRole('heading', { name: 'Alternativas' }).boundingBox()
  const options = await frame.locator('.choice-list').boundingBox()
  assert.ok(title.y + title.height <= options.y)
  assert.equal(title.x, options.x)
  assert.equal(await frame.locator('article input, article textarea, article select').count(), 0)
})

test('a trilha de Marca em ASCII volta ao cartão de origem sem perder condições ou rolagem', async t => {
  const { page, frame } = await workspace(t, { width: 1024, height: 625 })
  await item(frame, 'Interação humana').waitFor()
  await page.keyboard.press('Control+k')
  assert.ok(await search(frame).evaluate(node => node === document.activeElement))
  await search(frame).fill('tui.ascii-mark')
  await click(frame.locator('.knowledge-nav'), 'Marca em ASCII')
  const article = frame.locator('article')
  await article.getByText('Condições e vínculos', { exact: true }).click()
  assert.match(await article.innerText(), /pessoa|operação direta/)
  assert.match(await article.innerText(), /Menus e comandos/)
  const top = await article.evaluate(el => { el.scrollTop = el.scrollHeight; return el.scrollTop })
  assert.ok(top > 0)
  await click(article, 'Modo de uso do terminal')
  await sheet(frame, 'Modo de uso do terminal').waitFor()
  await click(frame, 'Voltar à ficha anterior')
  await sheet(frame, 'Marca em ASCII').waitFor()
  assert.ok(await article.locator('#knowledge-rules').evaluate(el => el.open))
  assert.equal(await article.evaluate(el => el.scrollTop), top)
})

test('o catálogo distingue a definição, a superfície e as sugestões do trabalho', async t => {
  const { frame } = await workspace(t)
  await click(frame, 'Todos os cartões')
  await click(frame.locator('.knowledge-nav'), 'Correção após erro')
  const article = frame.locator('article')
  for (const title of ['Desktop', 'Comandos e argumentos (CLI)', 'Menus interativos (TUI)']) {
    await click(article, title)
    assert.equal(await article.getByRole('button', { name: title, exact: true }).getAttribute('aria-pressed'), 'true')
    await sheet(frame, 'Correção após erro').waitFor()
  }
  await search(frame).fill('language.rtl')
  await click(frame.locator('.knowledge-nav'), 'Direção de escrita')
  await article.getByText('Condições e vínculos').click()
  assert.match(await article.innerText(), /Traduções futuras no desktop/)
  assert.match(await article.innerText(), /humanText\/decisions\/rtl/)
  await article.getByText('Origem', { exact: true }).click()
  assert.match(await article.innerText(), /definitions\/cards\/human-text.json/)
})

test('as setas abrem e recolhem grupos e Enter seleciona uma folha pelo teclado', async t => {
  const { page, frame } = await workspace(t)
  const access = item(frame, 'Acesso humano')
  await access.focus()
  await page.keyboard.press('ArrowRight')
  assert.equal(await access.getAttribute('aria-expanded'), 'true')
  await page.keyboard.press('ArrowLeft')
  assert.equal(await access.getAttribute('aria-expanded'), 'false')
  await page.keyboard.press('ArrowRight')
  await page.keyboard.press('ArrowDown')
  await page.keyboard.press('Enter')
  await sheet(frame, 'Uso individual ou por várias pessoas').waitFor()
})

test('a pesquisa encontra perguntas, títulos sem acentos e cartões fora da árvore pelo ID', async t => {
  const { frame } = await workspace(t)
  const navigation = frame.locator('aside.knowledge-nav')
  const query = search(frame)
  for (const term of ['DIRECAO DE ESCRITA', 'direita para a esquerda']) {
    await query.fill(term)
    await navigation.getByText('Direção de escrita', { exact: true }).waitFor()
  }
  await query.fill('operation.constraints')
  await navigation.getByText('Restrições', { exact: true }).click()
  await sheet(frame, 'Restrições').waitFor()
  await item(frame, 'Restrições').waitFor()
  await frame.locator('.path').getByText('Produto e escopo', { exact: true }).waitFor()
  await item(frame, 'Tecnologia e arquitetura').click()
  await item(frame, 'Integrações').click()
  await item(frame, 'Autenticação técnica').click()
  await sheet(frame, 'Autenticação técnica').waitFor()
  await frame.locator('article').getByText('Condições e vínculos', { exact: true }).click()
  assert.match(await frame.locator('article').innerText(), /Há comunicação entre sistemas/)
  await query.fill('appearance.initial-theme')
  await navigation.getByText('Tema inicial', { exact: true }).click()
  await sheet(frame, 'Tema inicial').waitFor()
  assert.ok((await frame.innerText()).includes('Sem posição na árvore'))
  await query.fill('')
  await click(frame, 'Todos os cartões')
  for (const { title } of catalog.modules.flatMap(module => module.cards)) {
    assert.equal(await navigation.getByText(title, { exact: true }).count(), 1, title)
  }
})

test('a escala confortável mantém a árvore e a ficha acessíveis de 320 px a 4K', async t => {
  const { page, frame } = await workspace(t)
  await item(frame, 'Interação humana').waitFor()
  await page.evaluate(() => window.madHiveAppearance.save({
    theme: 'light', fontScale: 'comfortable', componentScale: 'comfortable', spacingScale: 'comfortable',
  }))
  for (const width of [3840, 1024, 768, 680, 390, 320]) {
    await page.setViewportSize({ width, height: 844 })
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    for (const section of ['.window-header', '.knowledge-nav', '.modes', '.entries', 'article']) {
      assert.ok(await frame.locator(section).evaluate(el => el.scrollWidth <= el.clientWidth), section + ' em ' + width)
    }
  }
})

test('minimizar e trocar de projeto conserva a busca na mesma janela e dispensa nova consulta', async t => {
  const { page, frame, calls } = await workspace(t)
  await search(frame).fill('ui.recovery')
  const matches = frame.locator('aside.knowledge-nav').getByText('Correção após erro', { exact: true })
  await matches.waitFor()
  await click(frame, 'Minimizar Cartões de definição')
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector').getByText('MadHive', { exact: true }).click()
  await page.locator('#task-knowledge').click()
  await click(page, 'Conhecimento')
  await click(page.locator('#category-knowledge'), 'Cartões de definição')
  assert.equal(await frame.count(), 1)
  assert.equal(await search(frame).inputValue(), 'ui.recovery')
  await matches.click()
  await sheet(frame, 'Correção após erro').waitFor()
  assert.equal(calls.filter(call => call === 'GET /api/knowledge').length, 1)
})

test('publicação relê o catálogo e preserva a busca e o caminho da ficha ao voltar', async t => {
  const data = structuredClone(catalog)
  const card = data.modules.flatMap(module => module.cards).find(card => card.id === 'operation.channels')
  const { page, frame, calls } = await workspace(t, { respond: route => route.fulfill({ json: data }) })
  await click(frame, 'Todos os cartões')
  await search(frame).fill(card.id)
  await click(frame.locator('.knowledge-nav'), 'Canais')
  const question = frame.locator('article .question p')
  assert.equal(await question.textContent(), card.question)
  await frame.locator('#knowledge-rules summary').click()
  await click(frame.locator('.path'), 'Interação humana')
  await sheet(frame, 'Interação humana').waitFor()
  card.question = 'Qual canal você usará para acessar o produto?'
  card.reviewRevision = 'e'.repeat(64)
  await page.evaluate(() => window.dispatchEvent(new CustomEvent('madhive:card-published')))
  await frame.locator('article').getByText(card.question, { exact: true }).waitFor()
  await frame.getByLabel('Voltar à ficha anterior').click()
  await sheet(frame, 'Canais').waitFor()
  assert.equal(await question.textContent(), card.question)
  assert.equal(await search(frame).inputValue(), card.id)
  assert.ok(await frame.locator('#knowledge-rules').evaluate(el => el.open))
  assert.equal(calls.filter(call => call === 'GET /api/knowledge').length, 2)
})

test('Canais identifica versões e explica como o especialista usa o cartão', async t => {
  const { frame } = await workspace(t, { width: 390, height: 844 })
  await item(frame, 'Canais').tap()
  const rules = frame.locator('#knowledge-rules')
  await rules.locator('summary').click()
  const text = await rules.innerText()
  for (const label of ['Repertório v0.2', 'Flora · Entrevistadora de Requisitos', 'Módulo · Operação e limites v0.2',
    'Prioridade na conversa · Alta', 'Cobertura · Obrigatória', 'Fontes aceitas', 'Esquema v0.1', '/topics/channels']) {
    assert.ok(text.includes(label), label)
  }
  await frame.locator('#knowledge-source summary').click()
  assert.match(await frame.locator('#knowledge-source').innerText(), /Índice corporativo · v\d/)
  assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
})

test('o pedido nativo de fechamento trata uma camada por vez sem perder a ficha', async t => {
  const { page, frame } = await workspace(t, { width: 390, height: 844 })
  assert.ok(await page.evaluate(() => 'CloseWatcher' in window))
  await item(frame, 'Canais').tap()
  await sheet(frame, 'Canais').waitFor()
  await click(page, 'Abrir menu')
  await page.keyboard.press('Escape')
  await page.locator('#navigation').waitFor({ state: 'hidden' })
  await sheet(frame, 'Canais').waitFor()
  await page.keyboard.press('Escape')
  await item(frame, 'Canais').waitFor()
  await page.keyboard.press('Escape')
  await frame.waitFor({ state: 'hidden' })
  assert.equal(await frame.count(), 1)
  await page.keyboard.press('Escape')
  assert.equal(page.url(), 'https://madhive.test/')
})

test('Voltar no celular percorre os vínculos, recupera a árvore e minimiza sem fechar', async t => {
  const { page, frame, calls } = await workspace(t, { width: 390, height: 844 })
  const back = async () => {
    await page.goBack()
    await page.waitForFunction(() => history.state?.mhBack === 'workspace')
  }
  await item(frame, 'Canais').tap()
  await click(frame.locator('.path'), 'Interação humana')
  await frame.getByLabel('Voltar à ficha anterior').waitFor()
  await back()
  await sheet(frame, 'Canais').waitFor()
  await back()
  await item(frame, 'Canais').waitFor()
  await search(frame).fill('tui.ascii-mark')
  await click(frame.locator('.knowledge-nav'), 'Marca em ASCII')
  await frame.locator('#knowledge-rules summary').click()
  await click(frame.locator('article'), 'Modo de uso do terminal')
  await sheet(frame, 'Modo de uso do terminal').waitFor()
  await back()
  await sheet(frame, 'Marca em ASCII').waitFor()
  assert.ok(await frame.locator('#knowledge-rules').evaluate(el => el.open))
  await back()
  assert.equal(await search(frame).inputValue(), 'tui.ascii-mark')
  await back()
  assert.equal(await search(frame).inputValue(), '')
  await back()
  await frame.waitFor({ state: 'hidden' })
  await click(page, 'Janelas abertas')
  await page.locator('#window-sheet .choice').click()
  await item(frame, 'Canais').waitFor()
  assert.equal(calls.filter(item => item === 'GET /api/knowledge').length, 1)
})

test('no celular a ficha abre na mesma janela e Voltar à árvore recupera a navegação', async t => {
  const { page, frame } = await workspace(t, { width: 390, height: 844 })
  const tree = frame.getByRole('tree')
  await tree.getByText('Canais', { exact: true }).tap()
  await sheet(frame, 'Canais').waitFor()
  assert.equal(await tree.isVisible(), false)
  for (const theme of ['light', 'dark']) {
    await page.evaluate(theme => window.madHiveAppearance.save({ theme }), theme)
    assert.ok(await frame.evaluate(el => el.scrollWidth <= el.clientWidth))
    assert.ok(await frame.locator('article').evaluate(el => el.scrollWidth <= el.clientWidth))
  }
  await click(frame, 'Voltar à árvore')
  await item(frame, 'Canais').waitFor()
  await search(frame).fill('terminal.modes')
  await click(frame.locator('.knowledge-nav'), 'Modo de uso do terminal')
  await click(frame, 'Voltar à árvore')
  assert.equal(await search(frame).inputValue(), 'terminal.modes')
  assert.equal(await frame.count(), 1)
})
