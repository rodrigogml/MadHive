import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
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

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i
const date = '2026-12-27T11:00:00Z'
const click = (page, name) => page.getByRole('button', { name, exact: true }).click()
const openChat = page => page.viewportSize().width < 640
  ? click(page, 'Chat')
  : page.getByRole('tab', { name: 'Chat', exact: true }).click()

function turn(body, answer, blocks) {
  return [
    { id: body.clientMessageId, author: 'creator', text: body.text, replyTo: body.replyTo ?? null, createdAt: date },
    { id: randomUUID(), author: 'mh-hexa-knowledge-curator', text: answer, replyTo: body.clientMessageId, createdAt: date, blocks },
  ]
}

// Cada consulta de histórico consome uma etapa da fila simulada. A última persiste ao recarregar a página.
async function workspace(t, { width = 1440, initial = [], submit } = {}) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, hasTouch: true, reducedMotion: 'reduce' })
  const histories = new Map(initial.map(thread => [thread.id, [thread]]))
  const posts = []
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  t.after(async () => {
    await page.close()
    assert.deepEqual(errors, [])
  })
  page.setDefaultTimeout(6000)
  await page.route('**/*', route => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    if (pathname === '/') return route.fulfill({ contentType: 'text/html', body: html })
    if (/^\/(build|design-system)\//.test(pathname)) return route.fulfill({ path: 'public' + pathname })
    if (pathname === '/api/projects') return route.fulfill({ json: [{ id: 'mh', name: 'MadHive' }] })
    if (pathname === '/api/chat/conversations' && request.method() === 'GET') {
      const conversations = [...histories.values()].map(([{ id, title, state }]) => ({ id, title, state, updatedAt: date }))
      return route.fulfill({ json: { conversations } })
    }
    const match = pathname.match(/^\/api\/chat\/conversations\/([^/]+)(\/messages)?$/)
    if (match && !match[2] && request.method() === 'GET') {
      const stages = histories.get(match[1])
      if (!stages) return route.fulfill({ status: 404, json: {} })
      return route.fulfill({ json: stages.length > 1 ? stages.shift() : stages[0] })
    }
    if (match?.[2] && request.method() === 'POST') {
      const id = match[1]
      const body = request.postDataJSON()
      posts.push({ id, body, token: request.headers()['x-csrf-token'] })
      const stages = submit?.(id, body, posts.length)
      if (!stages) return route.abort()
      histories.set(id, stages)
      return route.fulfill({ status: 202, json: { receiptId: randomUUID() } })
    }
    if (pathname.startsWith('/api/')) errors.push(request.method() + ' ' + pathname)
    return route.abort()
  })
  // Também exercita a criação de identificadores quando o endereço HTTP não oferece crypto.randomUUID.
  await page.goto('http://madhive.test/')
  await openChat(page)
  const input = page.getByRole('textbox', { name: 'Mensagem para Hexa' })
  const log = page.getByRole('log', { name: 'Mensagens' })
  await input.waitFor()
  return { page, input, log, posts }
}

async function review(t, { width, legacy = false, stale = false, conflict = false } = {}) {
  const card = { id: 'operation.channels', title: 'Canais', revision: 'a'.repeat(64), question: 'Quais canais serão usados?' }
  const change = { action: 'revise', kind: 'card', scope: 'corporate', target: card.id,
    proposal: legacy ? 'Diferenciar ambientes e canais.' : { question: 'Como e onde as pessoas usarão o produto?' },
    evidence: [card.id], rationale: 'Evitar ambiguidades.', impact: 'Mantém o destino.' }
  const proposal = { revision: card.revision, changes: [change] }
  const messages = turn({ clientMessageId: randomUUID(), text: 'Revise esta pergunta.' }, 'Sugiro este ajuste.')
  messages[1].proposal = proposal
  const thread = { id: randomUUID(), title: 'Canais', state: 'completed', messages }
  const session = await workspace(t, { width, initial: [thread] })
  const { page, log } = session
  const decisions = []
  const comparison = { comparisonId: 'd'.repeat(64), current: !stale, card, proposal, decision: null,
    consumers: [{ work: 'discovery-briefing', title: 'Discovery Briefing', path: '/topics/channels' }] }
  const proposalUrl = '**/api/chat/conversations/' + thread.id + '/proposals/' + messages[1].id
  await page.route(proposalUrl, route => {
    const request = route.request()
    if (request.method() === 'POST') {
      decisions.push({ body: request.postDataJSON(), csrf: request.headers()['x-csrf-token'] })
      if (conflict) {
        comparison.current = false
        return route.fulfill({ status: 409, json: { message: 'A definição foi alterada.' } })
      }
      comparison.decision = { state: request.postDataJSON().decision, at: date }
      messages[1].decision = comparison.decision
    }
    return route.fulfill({ json: comparison })
  })
  const dialog = page.getByRole('dialog')
  await click(log, 'Comparar')
  await dialog.getByText(card.question, { exact: true }).waitFor()
  return { ...session, dialog, comparison, decisions, proposalUrl }
}

async function approvedReview(t, { width, failure } = {}) {
  const session = await review(t, { width })
  const { page, dialog, comparison, proposalUrl } = session
  const publications = []
  await page.evaluate(() => {
    window.publishedCards = []
    window.addEventListener('madhive:card-published', event => window.publishedCards.push(event.detail))
  })
  await page.route(proposalUrl + '/publish', route => {
    const request = route.request()
    publications.push({ method: request.method(), body: request.postDataJSON(), csrf: request.headers()['x-csrf-token'] })
    comparison.current = false
    if (failure === 'conflict') {
      return route.fulfill({ status: 409, json: { message: 'A definição mudou antes da publicação.' } })
    }
    if (failure === 'interrupted' && publications.length === 1) {
      comparison.decision.pending = true
      return route.fulfill({ status: 503, json: { message: 'Publicação interrompida.' } })
    }
    delete comparison.decision.pending
    comparison.decision.publication = { at: '2026-12-27T11:05:00Z', revision: 'e'.repeat(64) }
    if (failure === 'lost-response') return route.abort()
    return route.fulfill({ json: comparison })
  })
  assert.equal(await dialog.getByRole('button', { name: 'Publicar' }).count(), 0)
  await click(dialog, 'Aprovar')
  await click(dialog, 'Confirmar aprovação')
  await dialog.getByText('Aprovada · publicação pendente').waitFor()
  assert.equal(publications.length, 0)
  return { ...session, publications, events: () => page.evaluate(() => window.publishedCards) }
}

for (const [device, width] of [['celular', 390], ['tablet', 768], ['desktop', 1440]]) {
  test('comparação da pergunta e aprovação explícita com histórico no ' + device, async t => {
    const { page, dialog, log, posts, decisions, comparison } = await review(t, { width })
    assert.doesNotMatch(await log.textContent(), /\[object Object\]/)
    await dialog.getByText('Como e onde as pessoas usarão o produto?', { exact: true }).waitFor()
    await dialog.getByText('/topics/channels', { exact: true }).waitFor()
    await dialog.getByText('Justificativa e impacto').click()
    await dialog.getByText('Evitar ambiguidades.', { exact: true }).waitFor()
    assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth && el.querySelector('.body').scrollWidth <= el.querySelector('.body').clientWidth))
    await click(dialog, 'Aprovar')
    await dialog.getByText(/A aprovação registra esta redação/).waitFor()
    await page.keyboard.press('Escape')
    await dialog.getByText('Pergunta original').waitFor()
    assert.equal(decisions.length, 0)
    await click(dialog, 'Aprovar')
    await click(dialog, 'Confirmar aprovação')
    await dialog.getByText('Aprovada · publicação pendente').waitFor()
    assert.deepEqual(decisions, [{ body: { comparisonId: comparison.comparisonId, decision: 'approved' }, csrf: 'test-token' }])
    assert.equal(posts.length, 0)
    await click(dialog, 'Fechar')
    await log.getByText('Aprovada. Publicação pendente.').waitFor()
    await page.reload()
    await openChat(page)
    await click(log, 'Comparar')
    await dialog.getByText('Aprovada · publicação pendente').waitFor()
    assert.equal(await dialog.getByRole('button', { name: /Aprovar|Recusar|Solicitar ajustes/ }).count(), 0)
  })
}

test('texto livre só permite recusar ou preparar ajustes sem perder o rascunho ou enviar automaticamente', async t => {
  const { page, dialog, input, log, posts, decisions } = await review(t, { legacy: true, width: 390 })
  await dialog.getByText('Recomendação da Hexa').waitFor()
  assert.equal(await dialog.getByRole('button', { name: 'Aprovar' }).count(), 0)
  await page.keyboard.press('Escape')
  await input.fill('Prefiro dois exemplos.')
  for (let i = 0; i < 2; i++) {
    await click(log, 'Comparar')
    await click(dialog, 'Solicitar ajustes')
    await page.getByRole('form').getByRole('group', { name: 'Cartão anexado' }).waitFor()
  }
  const draft = await input.inputValue()
  assert.match(draft, /Prefiro dois exemplos\./)
  assert.equal(draft.split('Diferenciar ambientes e canais.').length, 2)
  assert.equal(posts.length, 0)
  assert.equal(decisions.length, 0)
  await click(log, 'Comparar')
  await click(dialog, 'Recusar')
  await click(dialog, 'Confirmar recusa')
  await dialog.getByText('Recusada', { exact: true }).waitFor()
  assert.equal(await dialog.getByRole('button', { name: 'Publicar' }).count(), 0)
  assert.equal(decisions[0].body.decision, 'declined')
  assert.equal(await input.inputValue(), draft)
  await click(dialog, 'Fechar')
  await log.getByText('Recusada.', { exact: true }).waitFor()
})

test('publicação explícita mostra as duas perguntas, permite voltar e envia somente o identificador da comparação', async t => {
  const { page, dialog, log, posts, comparison, decisions, publications, events } = await approvedReview(t, { width: 390 })
  const question = comparison.proposal.changes[0].proposal.question
  await click(dialog, 'Publicar')
  await dialog.getByText(/catálogo corporativo/).waitFor()
  await dialog.getByText(comparison.card.question, { exact: true }).waitFor()
  await dialog.getByText(question, { exact: true }).waitFor()
  assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth))
  await click(dialog, 'Voltar')
  await click(dialog, 'Publicar')
  await page.keyboard.press('Escape')
  await dialog.getByText('Pergunta original').waitFor()
  assert.equal(publications.length, 0)
  assert.deepEqual(await events(), [])

  await click(dialog, 'Publicar')
  await click(dialog, 'Confirmar publicação')
  await dialog.getByText('Publicada', { exact: true }).waitFor()
  assert.deepEqual(publications, [{ method: 'POST', body: { comparisonId: comparison.comparisonId }, csrf: 'test-token' }])
  assert.deepEqual(await events(), [{ id: comparison.card.id, question, revision: comparison.decision.publication.revision }])
  assert.equal(decisions.length, 1)
  assert.equal(posts.length, 0)
  assert.equal(await dialog.getByRole('button', { name: 'Publicar' }).count(), 0)
  assert.doesNotMatch(await dialog.textContent(), /vínculos mudaram|publicação pendente/)
  await click(dialog, 'Fechar')
  await log.getByText('Publicada.', { exact: true }).waitFor()
  await click(log, 'Comparar')
  await dialog.getByText('Publicada', { exact: true }).waitFor()
  assert.equal((await events()).length, 1)
  await page.reload()
  await openChat(page)
  await log.getByText('Publicada.', { exact: true }).waitFor()
})

test('a publicação reconsulta o catálogo ao receber conflito e impede uma segunda tentativa desatualizada', async t => {
  const { dialog, publications, events } = await approvedReview(t, { failure: 'conflict' })
  await click(dialog, 'Publicar')
  await click(dialog, 'Confirmar publicação')
  await dialog.getByRole('alert').getByText('A definição mudou antes da publicação.').waitFor()
  await dialog.getByText(/O cartão ou seus vínculos mudaram/).waitFor()
  assert.equal(await dialog.getByRole('button', { name: /Publicar|Retomar publicação/ }).count(), 0)
  assert.equal(publications.length, 1)
  assert.deepEqual(await events(), [])
})

test('a confirmação interrompida pode ser retomada sem confundir a troca da pergunta com uma revisão obsoleta', async t => {
  const { dialog, log, publications, events } = await approvedReview(t, { width: 768, failure: 'interrupted' })
  await click(dialog, 'Publicar')
  await click(dialog, 'Confirmar publicação')
  await dialog.getByText(/A confirmação da publicação foi interrompida/).waitFor()
  assert.doesNotMatch(await dialog.textContent(), /vínculos mudaram/)
  assert.deepEqual(await events(), [])
  await click(dialog, 'Fechar aviso')
  await click(dialog, 'Fechar')
  await log.getByText('Aprovada. Confirmação da publicação pendente.').waitFor()
  await click(log, 'Comparar')
  await click(dialog, 'Retomar publicação')
  assert.equal(publications.length, 1)
  await click(dialog, 'Confirmar publicação')
  await dialog.getByText('Publicada', { exact: true }).waitFor()
  assert.deepEqual(publications[1], publications[0])
  assert.equal((await events()).length, 1)
  assert.doesNotMatch(await dialog.textContent(), /interrompida|vínculos mudaram/)
})

test('a perda da resposta após a publicação recupera o resultado sem repetir o POST', async t => {
  const { dialog, publications, events } = await approvedReview(t, { failure: 'lost-response' })
  await click(dialog, 'Publicar')
  await click(dialog, 'Confirmar publicação')
  await dialog.getByText('Publicada', { exact: true }).waitFor()
  assert.equal(await dialog.getByRole('alert').count(), 0)
  assert.equal(publications.length, 1)
  assert.equal((await events()).length, 1)
})

test('catálogo alterado antes ou durante a aprovação mantém a comparação histórica e impede aprovação', async t => {
  for (const stale of [true, false]) {
    const { dialog, decisions, posts } = await review(t, { stale, conflict: true })
    if (!stale) {
      await click(dialog, 'Aprovar')
      await click(dialog, 'Confirmar aprovação')
      await dialog.getByRole('alert').getByText('A definição foi alterada.').waitFor()
    }
    await dialog.getByText(/O cartão ou seus vínculos mudaram/).waitFor()
    assert.equal(await dialog.getByRole('button', { name: /Aprovar|Solicitar ajustes/ }).count(), 0)
    assert.equal(decisions.length, stale ? 0 : 1)
    assert.equal(posts.length, 0)
  }
})

test('o histórico conserva o tipo de cada anexo pelo nome mesmo sem projeto aberto', async t => {
  const messages = turn({ clientMessageId: randomUUID(), text: 'Veja os anexos.' }, 'Recebidos.')
  messages[0].attachments = [{ name: 'README.md' }, { name: 'dados.zip' }]
  const { log } = await workspace(t, { initial: [{ id: randomUUID(), title: 'Anexos', state: 'completed', messages }] })
  const files = log.getByRole('list', { name: 'Arquivos enviados' })
  await files.getByText('README.md', { exact: true }).waitFor()
  assert.deepEqual(await files.locator('svg').evaluateAll(icons => icons.map(icon => icon.dataset.icon)),
    ['markdown-document', 'archive-file'])
})

test('a primeira mensagem cria a conversa sem projeto e a pergunta da Hexa pode ser retomada após recarregar', async t => {
  const title = 'Quando separar um cartão?'
  const question = 'Quais aspectos devo analisar?'
  const answer = 'Há duas decisões independentes.'
  const messages = []
  const { page, input, log, posts } = await workspace(t, {
    width: 390,
    submit(id, body, count) {
      if (count === 1) {
        messages.push(...turn(body, question, [
          { type: 'text', text: 'Podemos revisar por partes.' },
          { type: 'question', question, multiple: true, free_text: true, options: [
            { id: 'scope', label: 'Escopo' }, { id: 'links', label: 'Vínculos' },
          ] },
        ]))
        return [
          { id, title, state: 'queued', messages: messages.slice(0, 1) },
          { id, title, state: 'running', messages: messages.slice(0, 1) },
          { id, title, state: 'needs_creator', messages },
        ]
      }
      return [{ id, title, state: 'completed', messages: [...messages, ...turn(body, answer)] }]
    },
  })
  await log.getByText('Curadora de Conhecimento').waitFor()
  await input.fill(title)
  assert.equal(posts.length, 0)
  await click(page, 'Enviar mensagem')
  await log.getByRole('status').waitFor()
  assert.equal(await log.getByRole('status').locator('.loading-line svg').count(), 1)
  await log.getByText('Podemos revisar por partes.', { exact: true }).waitFor()
  assert.equal(posts.length, 1)
  const { id, body, token } = posts[0]
  assert.match(id, uuid)
  assert.match(body.clientMessageId, uuid)
  assert.equal(token, 'test-token')
  assert.equal(body.text, title)
  assert.equal(body.replyTo ?? null, null)
  assert.equal(body.projectId, undefined)

  await page.reload()
  await openChat(page)
  await log.getByText(question, { exact: true }).waitFor()
  await input.fill('Considere o terminal.')
  await click(page, 'Escopo')
  await click(page, 'Vínculos')
  assert.equal(await page.getByRole('button', { name: 'Escopo' }).getAttribute('aria-pressed'), 'true')
  assert.equal(await input.inputValue(), 'Escopo\nVínculos\nConsidere o terminal.')
  assert.equal(posts.length, 1)
  await click(page, 'Enviar mensagem')
  await log.getByText(answer, { exact: true }).waitFor()
  assert.equal(posts.length, 2)
  assert.equal(posts[1].id, id)
  assert.equal(posts[1].body.replyTo, messages[1].id)
  assert.equal(posts[1].body.text, 'Escopo\nVínculos\nConsidere o terminal.')
  assert.notEqual(posts[1].body.clientMessageId, body.clientMessageId)
  assert.equal(await input.inputValue(), '')
  assert.equal(await log.getByRole('button', { name: 'Escopo' }).count(), 0)
})

test('o rascunho pertence à conversa e sobrevive à troca de ferramenta, projeto e formato de tela', async t => {
  const first = { id: randomUUID(), title: 'Cartões', state: 'completed',
    messages: turn({ clientMessageId: randomUUID(), text: 'Como começar?' }, 'Escolha um assunto.') }
  const second = { id: randomUUID(), title: 'Repertórios', state: 'completed',
    messages: turn({ clientMessageId: randomUUID(), text: 'Como reutilizar?' }, 'Consulte os vínculos.') }
  const { page, input, log, posts } = await workspace(t, { initial: [first, second] })
  await log.getByText('Escolha um assunto.').waitFor()
  await input.fill('Revisar idiomas')
  await click(page, 'Lista de conversas')
  await click(page, second.title)
  await log.getByText('Consulte os vínculos.').waitFor()
  assert.equal(await input.inputValue(), '')
  await input.fill('Conferir a árvore')
  await page.getByRole('tab', { name: 'Arquivos do projeto' }).click()
  await openChat(page)
  assert.equal(await input.inputValue(), 'Conferir a árvore')
  await click(page, 'Selecionar projeto')
  await page.locator('#project-selector .projects button').click()
  await openChat(page)
  assert.equal(await input.inputValue(), 'Conferir a árvore')
  await page.setViewportSize({ width: 320, height: 680 })
  await openChat(page)
  await log.getByText('Consulte os vínculos.').waitFor()
  assert.equal(await input.inputValue(), 'Conferir a árvore')
  await click(page, 'Lista de conversas')
  await click(page, first.title)
  await log.getByText('Escolha um assunto.').waitFor()
  assert.equal(await input.inputValue(), 'Revisar idiomas')
  await click(page, 'Nova conversa')
  assert.equal(await input.inputValue(), '')
  assert.equal(await log.getByText('Escolha um assunto.').count(), 0)
  assert.equal(posts.length, 0)
})

test('uma falha de rede mantém o texto e a repetição explícita usa os mesmos identificadores', async t => {
  const { page, input, posts, log } = await workspace(t, {
    submit(id, body, count) {
      if (count === 1) return
      return [{ id, title: body.text, state: 'completed', messages: turn(body, 'Consulta concluída.') }]
    },
  })
  await input.fill('Quais são os critérios?')
  await click(page, 'Enviar mensagem')
  await page.getByRole('alert').waitFor()
  assert.equal(await input.inputValue(), 'Quais são os critérios?')
  assert.equal(posts.length, 1)
  await click(page, 'Fechar aviso')
  await click(page, 'Enviar mensagem')
  await log.getByText('Consulta concluída.').waitFor()
  assert.equal(posts.length, 2)
  assert.deepEqual(posts[1], posts[0])
})

test('o envio vazio é explicado e uma consulta interrompida não é repetida automaticamente', async t => {
  const messages = turn({ clientMessageId: randomUUID(), text: 'Revisar critérios' }, 'Execução interrompida.')
  messages[1].author = 'system'
  const { page, input, posts, log } = await workspace(t, {
    width: 768,
    initial: [{ id: randomUUID(), title: 'Consulta interrompida', state: 'uncertain', messages }],
  })
  await log.getByText('Execução interrompida.').waitFor()
  await input.fill('Tentar novamente')
  await click(page, 'Enviar mensagem')
  await page.getByRole('alert').filter({ hasText: /outra conversa/i }).waitFor()
  assert.equal(await input.inputValue(), 'Tentar novamente')
  await click(page, 'Nova conversa')
  await input.fill('  ')
  await click(page, 'Enviar mensagem')
  await page.getByRole('alert').filter({ hasText: /escreva uma mensagem/i }).waitFor()
  assert.equal(posts.length, 0)
})
